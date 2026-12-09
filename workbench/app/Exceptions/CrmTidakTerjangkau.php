<?php

namespace Workbench\App\Exceptions;

use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Gagal sungguhan dari CRM yang memang tidak ada di playground. Job tetap gagal dan diulang seperti biasa,
 * tapi log cukup satu baris peringatan, tanpa stack trace.
 */
class CrmTidakTerjangkau extends RuntimeException
{
    public function report(): void
    {
        Log::warning('Playground: CRM contoh tidak terjangkau (sengaja), job SinkronkanKontakCrm gagal.', ['alasan' => $this->getMessage()]);
    }
}
