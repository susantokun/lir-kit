<?php

namespace Lir\Kit\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Lir\Kit\Features;
use Lir\Kit\Models\Role;
use Lir\Kit\Models\Tenant;
use Lir\Kit\Models\UserNotice;
use Lir\Kit\Support\Licensing\LicenseState;
use Throwable;

/**
 * Menaruh pemberitahuan di lonceng. Pemberitahuan tidak pernah menghentikan aksi yang dikabarkannya: kegagalan hanya dilaporkan.
 */
class Notifier
{
    private const LEVELS = [Tenant::OWNER => 'Pemilik', Tenant::ADMIN => 'Admin', Tenant::MEMBER => 'Anggota'];

    /**
     * @param  int|string|iterable<int|string>  $userIds
     * @param  array<string, string|int>  $params  Placeholder judul dan pesan. Nama berakhiran `_date` berisi
     *                                             tanggal (yyyy-mm-dd) dan ditampilkan dalam bahasa pembaca.
     * @param  string|null  $url  Tujuan klik: path yang diawali satu "/", atau alamat http(s).
     * @param  string|null  $dedupe  Seseorang hanya mendapat satu pemberitahuan dengan nilai yang sama.
     */
    public function send(int|string|iterable $userIds, string $title, ?string $message = null, ?string $url = null, array $params = [], string $type = 'info', ?string $dedupe = null): void
    {
        if (! Features::enabled(Features::NOTIFICATIONS)) {
            return;
        }

        try {
            $attributes = [
                'type' => mb_substr($type, 0, 40),
                'title' => mb_substr($title, 0, 255),
                'message' => $message,
                'params' => $params === [] ? null : $params,
                'url' => $this->safeUrl($url),
            ];

            /** @var list<string> $fresh Orang yang benar-benar mendapat pemberitahuan baru kali ini. */
            $fresh = [];

            foreach (collect(is_iterable($userIds) ? $userIds : [$userIds])->map(fn ($id) => (string) $id)->unique() as $userId) {
                $notice = $dedupe === null
                    ? UserNotice::query()->create(['user_id' => $userId] + $attributes)
                    : UserNotice::query()->firstOrCreate(['user_id' => $userId, 'dedupe' => mb_substr($dedupe, 0, 120)], $attributes);

                // Yang sudah pernah menerima pemberitahuan yang sama tidak dikabari lagi (terutama oleh pengingat harian).
                if ($notice->wasRecentlyCreated) {
                    $fresh[] = $userId;
                }
            }

            $realtime = app(Realtime::class);

            foreach ($fresh as $userId) {
                $realtime->ping($userId);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * @return list<string>
     */
    public function superadmins(): array
    {
        if (! Features::enabled(Features::ACCESS)) {
            return [];
        }

        $roles = config('lir-kit.tables.roles', 'lir_roles');
        $pivot = config('lir-kit.tables.role_user', 'lir_role_user');

        return DB::table($pivot)->join($roles, "{$roles}.id", '=', "{$pivot}.role_id")
            ->where("{$roles}.key", Role::SUPERADMIN)->distinct()->pluck("{$pivot}.user_id")
            ->map(fn ($id) => (string) $id)->all();
    }

    /**
     * Pemilik dan admin sebuah perusahaan.
     *
     * @return list<string>
     */
    public function managers(Tenant $company): array
    {
        return app(Tenancy::class)->members()->where('tenant_id', $company->getKey())
            ->whereIn('level', [Tenant::OWNER, Tenant::ADMIN])->pluck('user_id')->map(fn ($id) => (string) $id)->all();
    }

    public function unread(Authenticatable $user): int
    {
        return $this->of($user)->whereNull('read_at')->count();
    }

    /**
     * Pemberitahuan terbaru satu orang, dalam bahasa aktif.
     *
     * @return list<array<string, mixed>>
     */
    public function latest(Authenticatable $user, int $limit = 30): array
    {
        return $this->of($user)->latest('id')->limit($limit)->get()->map(function (UserNotice $notice) {
            $params = $this->words($notice->params ?? []);

            return [
                'id' => $notice->ulid,
                'type' => $notice->type,
                'title' => $this->text($notice->title, $params),
                'message' => $notice->message === null ? null : $this->text($notice->message, $params),
                'url' => $notice->url,
                'read' => $notice->read_at !== null,
                'created_at' => $notice->created_at->toIso8601String(),
            ];
        })->all();
    }

    /**
     * Menandai satu pemberitahuan orang ini sebagai dibaca, atau semuanya.
     */
    public function markRead(Authenticatable $user, ?string $ulid = null): void
    {
        $this->of($user)->whereNull('read_at')->when($ulid !== null, fn (Builder $query) => $query->where('ulid', $ulid))
            ->update(['read_at' => now()]);
    }

    public function forgetUser(int|string $userId): void
    {
        rescue(fn () => UserNotice::query()->where('user_id', (string) $userId)->delete());
    }

    /**
     * Rantai log audit tidak cocok: semua superadmin diberi tahu, sekali sehari.
     *
     * @param  array<string, mixed>  $result  Hasil AuditTrail::verify().
     */
    public function auditBroken(array $result): void
    {
        if (($result['valid'] ?? true) === false) {
            $this->send($this->superadmins(), 'Integritas log audit bermasalah', 'Catatan #:id tidak cocok dengan rantai log audit.', '/access/audit', ['id' => (int) ($result['rusak']['id'] ?? 0)], 'security', 'audit:'.now()->toDateString());
        }
    }

    /**
     * Yang hanya ketahuan bila dilihat: langganan dan lisensi yang akan habis. Dijalankan sekali sehari oleh lir-kit:notify.
     */
    public function remind(): void
    {
        if (! Features::enabled(Features::NOTIFICATIONS)) {
            return;
        }

        if (Tenancy::enabled()) {
            $this->remindSubscriptions();
        }

        if (Features::enabled(Features::LICENSE)) {
            $this->remindLicense();
        }

        $days = (int) config('lir-kit.notifications.keep_days', 90);

        if ($days > 0) {
            UserNotice::query()->where('created_at', '<', now()->subDays($days))->delete();
        }
    }

    private function remindLicense(): void
    {
        $license = app(LicenseState::class);

        if (! $license->isEnforced() || ($message = $license->message()) === null) {
            return;
        }

        $this->send($this->superadmins(), 'License aplikasi', $message, '/settings/license', [], 'license', 'license:'.$license->status()->value.':'.$license->license()?->expiresAt->toDateString());
    }

    private function remindSubscriptions(): void
    {
        if (! Subscription::enabled()) {
            return;
        }

        $subscription = app(Subscription::class);
        $steps = collect((array) config('lir-kit.notifications.remind_days', [14, 7, 1]))->map(fn ($day) => (int) $day)->sort()->values();

        foreach (Tenant::query()->where('is_active', true)->whereNotNull('subscription_expires_at')->cursor() as $company) {
            $status = $subscription->status($company);
            $left = $subscription->daysLeft($company);
            $step = $status === Subscription::VALID ? $steps->first(fn (int $day) => $left <= $day) : $status;

            if ($step === null) {
                continue;
            }

            [$title, $message] = match ($status) {
                Subscription::VALID => ['Langganan segera habis', 'Langganan :company habis pada :end_date.'],
                Subscription::GRACE => ['Langganan dalam masa tenggang', 'Langganan :company habis pada :end_date. Setelah :grace_date data hanya bisa dibaca.'],
                default => ['Langganan sudah berakhir', 'Data :company hanya bisa dibaca sampai langganan diperpanjang.'],
            };
            $expires = $company->subscription_expires_at->toDateString();

            $this->send($this->managers($company), $title, $message, "/{$company->slug}/settings/subscription", [
                'company' => $company->name,
                'end_date' => $expires,
                'grace_date' => $company->subscription_expires_at->copy()->addDays($subscription->graceDays())->toDateString(),
            ], 'subscription', "subscription:{$company->getKey()}:{$expires}:{$step}");
        }
    }

    private function of(Authenticatable $user): Builder
    {
        return UserNotice::query()->where('user_id', (string) $user->getAuthIdentifier());
    }

    /**
     * Hanya alamat yang aman untuk tautan: tidak pernah "javascript:" atau "//host".
     */
    private function safeUrl(?string $url): ?string
    {
        return $url !== null && strlen($url) <= 500 && preg_match('#\A(https?://|/(?![/\\\\]))[^\s\\\\]*\z#i', $url) === 1 ? $url : null;
    }

    /**
     * @param  array<string, string|int>  $params
     * @return array<string, string>
     */
    private function words(array $params): array
    {
        $words = [];

        foreach ($params as $name => $value) {
            $words[$name] = match (true) {
                str_ends_with((string) $name, '_date') => (string) rescue(fn () => now()->parse((string) $value)->translatedFormat('j F Y'), (string) $value, false),
                $name === 'level' => $this->text(self::LEVELS[(string) $value] ?? (string) $value),
                default => (string) $value,
            };
        }

        return $words;
    }

    /**
     * @param  array<string, string>  $params
     */
    private function text(string $source, array $params = []): string
    {
        $text = __($source, $params);

        return is_string($text) ? $text : $source;
    }
}
