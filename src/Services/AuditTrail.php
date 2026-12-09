<?php

namespace Lir\Kit\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Lir\Kit\Models\AuditCheckpoint;
use Lir\Kit\Models\AuditLog;

/**
 * Menulis log audit dan menjaganya. Tiap entri menyimpan hash entri sebelumnya (rantai), jadi baris yang diubah atau
 * dihapus ketahuan saat rantai diperiksa; tiap pemeriksaan bersih juga menyimpan titik acuan, yang menangkap rantai yang
 * diam-diam dihitung ulang. Nilai yang tampak rahasia disamarkan sebelum disimpan.
 */
class AuditTrail
{
    /** Konteks permintaan hanya masuk hash bila ada, agar baris tanpa konteks tetap punya hash yang stabil. */
    private const OPTIONAL = ['user_agent', 'method', 'url', 'tenant_id'];

    private const FIELDS = [
        'actor_id', 'role', 'entity', 'entity_id', 'action', 'before', 'after', 'note', 'ip', 'user_agent', 'method', 'url', 'prev_hash', 'tenant_id',
    ];

    public function __construct(private Access $access) {}

    /**
     * Jenis objek yang disentuh aksi, diambil dari kode aksi (hook hanya memberikan aksinya).
     */
    public static function entityFor(string $action): string
    {
        return match (true) {
            in_array($action, ['masuk_otp', 'masuk_sso'], true) => 'sesi',
            str_ends_with($action, '_pengguna'), in_array($action, ['kirim_tautan_kata_sandi', 'kirim_verifikasi_email', 'undang_anggota_perusahaan'], true) => 'user',
            in_array($action, ['minta_ganti_email', 'batalkan_ganti_email', 'ganti_email'], true) => 'user',
            str_ends_with($action, '_perusahaan'), $action === 'ajukan_perpanjangan' => 'perusahaan',
            str_ends_with($action, '_token_api'), str_ends_with($action, '_webhook') => 'integrasi',
            str_ends_with($action, '_peran') => 'role',
            str_ends_with($action, '_menu') => 'menu',
            in_array($action, ['ubah_metode_masuk', 'ubah_sso'], true) => 'login_method',
            $action === 'ubah_situs' => 'site',
            in_array($action, ['ubah_keamanan_sesi', 'ubah_peringatan_masuk'], true) => 'login_method',
            in_array($action, ['ubah_desain', 'ubah_halaman_masuk'], true) => 'design',
            in_array($action, ['aktivasi_license', 'unggah_file_license'], true) => 'license',
            str_ends_with($action, '_email_kode'), $action === 'ubah_pengaturan_email' => 'email',
            in_array($action, ['verifikasi_integritas', 'integritas_rusak', 'ekspor_audit'], true) => 'audit_log',
            str_ends_with($action, '_job_gagal'), str_ends_with($action, '_jadwal') => 'queue',
            str_ends_with($action, '_integrasi') => 'integrasi',
            default => 'sistem',
        };
    }

    public function log(
        string $action,
        ?Authenticatable $actor = null,
        mixed $before = null,
        mixed $after = null,
        ?string $entity = null,
        string|int|null $entityId = null,
        ?string $note = null,
    ): AuditLog {
        $request = request();
        $path = $request->path();

        return DB::transaction(function () use ($action, $actor, $before, $after, $entity, $entityId, $note, $request, $path) {
            $previous = AuditLog::query()->orderByDesc('id')->lockForUpdate()->first();
            $company = $this->company();
            $payload = ($company === null ? [] : ['tenant_id' => $company]) + [
                'actor_id' => $actor === null ? null : (string) $actor->getAuthIdentifier(),
                'role' => $actor === null ? null : $this->roleKeys($actor),
                'entity' => $entity ?? self::entityFor($action),
                'entity_id' => $entityId === null ? null : (string) $entityId,
                'action' => $action,
                'before' => $this->encode($before),
                'after' => $this->encode($after),
                'note' => $note,
                'ip' => $request->ip(),
                'user_agent' => $this->clip($request->userAgent(), 255),
                'method' => $request->method(),
                'url' => $this->clip('/'.ltrim($path, '/'), 500),
                'prev_hash' => $previous?->hash,
                'created_at' => now()->format('Y-m-d H:i:s'),
            ];

            return AuditLog::query()->create($payload + ['hash' => $this->hash($payload)]);
        });
    }

    /**
     * Entri pertama yang tidak cocok dengan rantai, atau null bila seluruh rantai utuh.
     *   - "rantai_putus": menunjuk pendahulu yang bukan entri sebelumnya (ada entri di antaranya yang dihapus).
     *   - "isi_berubah": isinya tidak cocok lagi dengan hash-nya (diubah setelah ditulis).
     *   - "titik_acuan": tidak cocok lagi dengan titik acuan sebelumnya (rantai ditulis ulang).
     *
     * @return array{id: int, alasan: string}|null
     */
    public function firstBrokenEntry(): ?array
    {
        $previousHash = null;

        foreach (AuditLog::query()->orderBy('id')->cursor() as $entry) {
            if ($entry->prev_hash !== $previousHash) {
                return ['id' => (int) $entry->id, 'alasan' => 'rantai_putus'];
            }

            if ($entry->hash !== $this->hash($entry->only([...self::FIELDS, 'created_at']))) {
                return ['id' => (int) $entry->id, 'alasan' => 'isi_berubah'];
            }

            $previousHash = $entry->hash;
        }

        foreach (AuditCheckpoint::query()->orderBy('id')->cursor() as $point) {
            $entry = AuditLog::query()->find($point->log_id);

            if ($entry === null || $entry->hash !== $point->hash) {
                return ['id' => (int) $point->log_id, 'alasan' => 'titik_acuan'];
            }
        }

        return null;
    }

    /**
     * Memeriksa seluruh rantai, menulis hasilnya ke log audit, dan (bila utuh dan ada entri baru sejak titik acuan
     * terakhir) menyimpan titik acuan.
     *
     * @return array{valid: bool, rusak: array{id: int, alasan: string}|null, jumlah: int, diperiksa_pada: string}
     */
    public function verify(?Authenticatable $actor = null, bool $scheduled = false): array
    {
        $broken = $this->firstBrokenEntry();
        $count = AuditLog::query()->count();

        $this->log(
            $broken ? 'integritas_rusak' : 'verifikasi_integritas',
            $actor,
            null,
            ['valid' => $broken === null, 'rusak' => $broken, 'jumlah' => $count, 'terjadwal' => $scheduled],
        );

        if ($broken !== null) {
            Log::critical('lir-kit: integritas log audit bermasalah', $broken);
        } else {
            $this->checkpoint();
        }

        return ['valid' => $broken === null, 'rusak' => $broken, 'jumlah' => $count, 'diperiksa_pada' => now()->toIso8601String()];
    }

    private function checkpoint(): void
    {
        $last = AuditLog::query()->orderByDesc('id')->first();
        $previous = AuditCheckpoint::query()->orderByDesc('id')->first();

        if ($last === null || $previous?->log_id === $last->id) {
            return;
        }

        AuditCheckpoint::query()->create(['log_id' => $last->id, 'hash' => $last->hash, 'count' => AuditLog::query()->count()]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function hash(array $payload): string
    {
        foreach (self::OPTIONAL as $optional) {
            if (($payload[$optional] ?? null) === null) {
                unset($payload[$optional]);
            }
        }

        $payload['created_at'] = (string) $payload['created_at'];
        ksort($payload);

        return hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Perusahaan pemilik entri, bila perusahaan dipisah.
     */
    private function company(): ?string
    {
        // Tindakan superadmin pada aplikasi atau perusahaan lain bukan bagian log perusahaan mana pun.
        if (! Tenancy::isolates() || request()->attributes->get('lir_platform')) {
            return null;
        }

        $scope = app(Tenancy::class)->scopeId();

        return ctype_digit($scope) && $scope !== '0' ? $scope : null;
    }

    private function roleKeys(Authenticatable $actor): ?string
    {
        try {
            return $this->access->rolesOf($actor)->pluck('key')->implode(',') ?: null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function clip(?string $value, int $max): ?string
    {
        return $value === null ? null : mb_substr($value, 0, $max);
    }

    private function encode(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return is_scalar($value) ? (string) $value : json_encode($this->redact($value), JSON_UNESCAPED_UNICODE);
    }

    private function redact(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        foreach ($value as $key => $item) {
            $value[$key] = is_string($key) && preg_match('/password|secret|token|kata_sandi|server_key|api_key|private_key/i', $key) && ! str_starts_with($key, 'has_')
                ? '***'
                : $this->redact($item);
        }

        return $value;
    }
}
