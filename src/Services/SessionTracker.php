<?php

namespace Lir\Kit\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lir\Kit\Features;
use Lir\Kit\Models\LoginHistory;
use Lir\Kit\Models\UserSession;
use Lir\Kit\Support\ClientInfo;
use Throwable;

/**
 * Where each person is signed in, ending sessions when a new one takes over, and the history of sign-ins.
 *
 * A signed-in session carries a random token; the table keeps its hash. Ending a session only marks the row, and the
 * middleware signs that browser out on its next request. This works with every session driver.
 *
 * Nothing here may stop anyone from signing in: before the migration has run, every write is skipped.
 */
class SessionTracker
{
    /** Session key of the token. It survives the id being regenerated at sign-in. */
    public const TOKEN = 'lir_session_token';

    public function __construct(private SessionPolicy $policy) {}

    /**
     * Records this browser as signed in, and ends the person's other sessions when they are held to one.
     */
    public function start(Authenticatable $user, Session $session): void
    {
        $this->quietly(function () use ($user, $session) {
            $token = Str::random(64);
            $session->put(self::TOKEN, $token);
            $agent = request()->userAgent();

            UserSession::query()->create([
                'user_id' => (string) $user->getAuthIdentifier(),
                'token_hash' => hash('sha256', $token),
                'ip' => request()->ip(),
                'user_agent' => $agent === null ? null : mb_substr($agent, 0, 255),
                'device' => ClientInfo::device($agent),
                'location' => ClientInfo::location(request()->ip()),
                'last_activity_at' => now(),
            ]);

            if ($this->policy->enforcedFor($user)) {
                $this->endOthers($user, hash('sha256', $token));
            }
        });
    }

    public function current(Session $session): ?UserSession
    {
        $token = $session->get(self::TOKEN);

        return is_string($token) ? UserSession::query()->where('token_hash', hash('sha256', $token))->first() : null;
    }

    /**
     * Marks the session as still in use, at most once a minute.
     */
    public function touch(UserSession $row): void
    {
        if ($row->last_activity_at === null || $row->last_activity_at->lt(now()->subMinute())) {
            $row->forceFill(['last_activity_at' => now(), 'ip' => request()->ip()])->save();
        }
    }

    /**
     * Sessions used within the session lifetime and not ended.
     *
     * @return Collection<int, UserSession>
     */
    public function active(Authenticatable|string|int $user): Collection
    {
        return $this->activeQuery($this->idOf($user))->orderByDesc('last_activity_at')->get();
    }

    /**
     * The other live session to ask about before signing in; null when the person may have several or has none.
     *
     * @return array{ip: ?string, device: string, location: ?string, last_activity: ?string}|null
     */
    public function conflictFor(Authenticatable $user): ?array
    {
        if (! $this->policy->enforcedFor($user)) {
            return null;
        }

        try {
            $current = app()->bound('session.store') ? request()->hasSession() ? request()->session()->get(self::TOKEN) : null : null;
            $other = $this->activeQuery((string) $user->getAuthIdentifier())
                ->when(is_string($current), fn (Builder $q) => $q->where('token_hash', '!=', hash('sha256', $current)))
                ->orderByDesc('last_activity_at')->first();
        } catch (Throwable) {
            return null;
        }

        return $other === null ? null : [
            'ip' => $other->ip,
            'device' => (string) $other->device,
            'location' => $other->location,
            'last_activity' => $other->last_activity_at?->toIso8601String(),
        ];
    }

    private function endOthers(Authenticatable $user, string $keepHash): void
    {
        $others = $this->activeQuery((string) $user->getAuthIdentifier())->where('token_hash', '!=', $keepHash)->get();

        if ($others->isEmpty()) {
            return;
        }

        UserSession::query()->whereKey($others->modelKeys())->update(['ended_at' => now(), 'ended_reason' => 'replaced']);

        foreach ($others as $other) {
            // The history shows the device that was signed out, and from where it was replaced.
            $this->record('diakhiri', $user, null, __('Sesi diakhiri karena akun ini masuk dari perangkat lain (:ip).', ['ip' => (string) request()->ip()]), $other);
        }
    }

    /**
     * Signs a person out everywhere, after their password was reset: the kit's own rows (the middleware signs those
     * browsers out) and, with the database session driver, the stored sessions.
     */
    public function endAll(int|string $userId): void
    {
        if (Features::enabled(Features::SESSIONS)) {
            $this->quietly(fn () => UserSession::query()->where('user_id', (string) $userId)->whereNull('ended_at')
                ->update(['ended_at' => now(), 'ended_reason' => 'password']));
        }

        if (config('session.driver') === 'database') {
            $this->quietly(fn () => DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
                ->where('user_id', $userId)->delete());
        }
    }

    public function end(UserSession $row, string $reason): void
    {
        if ($row->ended_at === null) {
            $row->forceFill(['ended_at' => now(), 'ended_reason' => $reason])->save();
        }
    }

    public function record(string $event, ?Authenticatable $user, ?string $identifier = null, ?string $detail = null, ?UserSession $about = null): void
    {
        if (! Features::enabled(Features::SESSIONS)) {
            return;
        }

        $this->quietly(function () use ($event, $user, $identifier, $detail, $about) {
            $agent = $about !== null ? $about->user_agent : request()->userAgent();
            $ip = $about !== null ? $about->ip : request()->ip();
            $identifier ??= $user === null ? null : (string) ($user->email ?? '');

            LoginHistory::query()->create([
                'user_id' => $user === null ? null : (string) $user->getAuthIdentifier(),
                'identifier' => $identifier === null ? null : mb_substr($identifier, 0, 255),
                'event' => mb_substr($event, 0, 20),
                'ip' => $ip,
                'user_agent' => $agent === null ? null : mb_substr($agent, 0, 255),
                'device' => $about !== null ? $about->device : ClientInfo::device($agent),
                'location' => $about !== null ? $about->location : ClientInfo::location($ip),
                'detail' => $detail === null ? null : mb_substr($detail, 0, 255),
            ]);

            // Old rows are cleared now and then, so the tables do not grow without end.
            if (random_int(1, 100) === 1) {
                $this->prune();
            }
        });
    }

    /**
     * For the users screen: when each person last signed in, and whether they are using the app right now (a session
     * touched in the last five minutes). Null while this part is off or its tables are not there.
     *
     * @param  list<string>  $userIds
     * @return array<string, array{last_login_at: ?string, online: bool}>|null
     */
    public function activity(array $userIds): ?array
    {
        if (! Features::enabled(Features::SESSIONS)) {
            return null;
        }

        try {
            $lastLogins = LoginHistory::query()->toBase()
                ->whereIn('user_id', $userIds)->where('event', 'berhasil')
                ->groupBy('user_id')->selectRaw('user_id, max(id) as id')->pluck('id', 'user_id');
            $times = LoginHistory::query()->whereKey($lastLogins->values()->all())->get()->keyBy('user_id');
            $online = UserSession::query()->whereIn('user_id', $userIds)->whereNull('ended_at')
                ->where('last_activity_at', '>', now()->subMinutes(5))->pluck('user_id')->flip();
        } catch (Throwable) {
            return null;
        }

        return collect($userIds)->mapWithKeys(fn (string $id) => [$id => [
            'last_login_at' => $times->get($id)?->created_at?->toIso8601String(),
            'online' => $online->has($id),
        ]])->all();
    }

    public function prune(): void
    {
        $days = (int) config('lir-kit.sessions.keep_days', 180);

        if ($days > 0) {
            LoginHistory::query()->where('created_at', '<', now()->subDays($days))->delete();
            UserSession::query()->where('updated_at', '<', now()->subDays($days))->delete();
        }
    }

    /**
     * What the history card shows for one person.
     *
     * @return array{sessions: list<array<string, mixed>>, data: list<array<string, mixed>>}
     */
    public function overview(Authenticatable|string|int $user, ?Session $session = null): array
    {
        $current = $session === null ? null : $session->get(self::TOKEN);
        $currentHash = is_string($current) ? hash('sha256', $current) : null;

        return [
            'sessions' => $this->active($user)->map(fn (UserSession $s) => [
                'ip' => $s->ip,
                'device' => (string) $s->device,
                'location' => $s->location,
                'last_activity' => $s->last_activity_at?->toIso8601String(),
                'current' => $s->token_hash === $currentHash,
            ])->values()->all(),
            'data' => LoginHistory::query()->where('user_id', $this->idOf($user))->orderByDesc('id')->limit(100)->get()
                ->map(fn (LoginHistory $h) => [
                    'id' => (string) $h->id,
                    'event' => $h->event,
                    'identifier' => $h->identifier,
                    'ip' => $h->ip,
                    'device' => $h->device,
                    'location' => $h->location,
                    'user_agent' => $h->user_agent,
                    'detail' => $h->detail,
                    'waktu' => $h->created_at?->toIso8601String(),
                ])->values()->all(),
        ];
    }

    private function activeQuery(string $userId): Builder
    {
        return UserSession::query()->where('user_id', $userId)->whereNull('ended_at')
            ->where('last_activity_at', '>', now()->subMinutes((int) config('session.lifetime', 120)));
    }

    private function idOf(Authenticatable|string|int $user): string
    {
        return (string) ($user instanceof Authenticatable ? $user->getAuthIdentifier() : $user);
    }

    private function quietly(callable $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
