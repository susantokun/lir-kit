<?php

namespace Lir\Kit\Support\Licensing;

/**
 * Jawaban portal lisensi: status HTTP dan isi mentah (berkas lisensi bila berhasil).
 */
final readonly class LicenseReply
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(public int $status, public string $body, public array $data) {}

    public function ok(): bool
    {
        return $this->status === 200;
    }

    public function revoked(): bool
    {
        return ($this->data['revoked'] ?? false) === true;
    }

    /**
     * Pesan dari portal, atau galat validasi pertama (422), atau catatan biasa dengan statusnya.
     */
    public function message(): string
    {
        $errors = $this->data['errors'] ?? null;

        if ($this->status === 422 && is_array($errors)) {
            $first = collect($errors)->flatten()->first();

            if (is_string($first)) {
                return $first;
            }
        }

        $message = $this->data['message'] ?? null;

        return is_string($message) && $message !== '' ? $message : __('Server license membalas dengan status :status.', ['status' => $this->status]);
    }
}
