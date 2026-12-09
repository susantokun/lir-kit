<?php

namespace Lir\Kit\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lir\Kit\Features;
use Lir\Kit\Models\EmailChange;
use Lir\Kit\Models\LoginHistory;
use Lir\Kit\Models\UserSession;
use Lir\Kit\Support\ClientInfo;
use Throwable;

/**
 * Tempat tiap orang sedang masuk, mengakhiri sesi saat sesi baru mengambil alih, dan riwayat masuk.
 *
 * Sesi yang masuk membawa token acak; tabel menyimpan hash-nya. Mengakhiri sesi hanya menandai barisnya, dan
 * middleware mengeluarkan browser itu di permintaan berikutnya. Jalan dengan semua driver sesi.
 *
 * Tidak ada di sini yang boleh menghalangi orang masuk: sebelum migrasi berjalan, semua penulisan dilewati.
 */
class SessionTracker
{
    /** Key sesi untuk token. Tetap ada walau id sesi dibuat ulang saat masuk. */
    public const TOKEN = 'lir_session_token';

    public function __construct(private SessionPolicy $policy) {}

    /**
     * Mencatat browser ini sebagai sedang masuk, dan mengakhiri sesi lain orang itu bila dibatasi satu sesi.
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
     * Menandai sesi masih dipakai, paling sering sekali semenit.
     */
    public function touch(UserSession $row): void
    {
        if ($row->last_activity_at === null || $row->last_activity_at->lt(now()->subMinute())) {
            $row->forceFill(['last_activity_at' => now(), 'ip' => request()->ip()])->save();
        }
    }

    /**
     * Sesi yang dipakai dalam masa berlaku sesi dan belum diakhiri.
     *
     * @return Collection<int, UserSession>
     */
    public function active(Authenticatable|string|int $user): Collection
    {
        return $this->activeQuery($this->idOf($user))->orderByDesc('last_activity_at')->get();
    }

    /**
     * Sesi lain yang masih aktif untuk ditanyakan sebelum masuk; null bila orangnya boleh punya beberapa atau tidak punya.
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
            // Riwayat menampilkan perangkat yang dikeluarkan, dan dari mana penggantinya.
            $this->record('diakhiri', $user, null, __('Sesi diakhiri karena akun ini masuk dari perangkat lain (:ip).', ['ip' => (string) request()->ip()]), $other);
        }
    }

    /**
     * Mengeluarkan seseorang dari semua tempat setelah kata sandinya direset: baris milik kit (middleware mengeluarkan
     * browser itu) dan, dengan driver sesi database, sesi yang tersimpan.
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

            // Baris lama dibersihkan sesekali, agar tabel tidak tumbuh tanpa batas.
            if (random_int(1, 100) === 1) {
                $this->prune();
            }
        });
    }

    /**
     * Untuk layar pengguna: kapan tiap orang terakhir masuk, dan apakah sedang memakai aplikasi (sesi yang disentuh dalam
     * lima menit terakhir). Null selama bagian ini mati atau tabelnya belum ada.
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
            // Masuk berhasil terakhir tiap akun disimpan: tanpa itu, akun yang lama tidak dipakai terbaca "masuk pertama
            // kali" dan email peringatan masuk tidak terkirim.
            $latest = LoginHistory::query()->selectRaw('max(id) as id')->where('event', 'berhasil')->whereNotNull('user_id')->groupBy('user_id');

            LoginHistory::query()->where('created_at', '<', now()->subDays($days))
                ->whereNotIn('id', fn ($query) => $query->select('id')->fromSub($latest, 'terakhir'))
                ->delete();
            UserSession::query()->where('updated_at', '<', now()->subDays($days))->delete();
        }

        EmailChange::prune();
    }

    /**
     * Yang ditampilkan kartu riwayat untuk satu orang.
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
