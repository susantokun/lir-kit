<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Lir\Kit\Support\SealedSetting;

/**
 * Encrypts the settings that were saved before values were encrypted. The column stays as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->rewrite(fn (mixed $decoded) => is_array($decoded) ? SealedSetting::seal($decoded) : null);
    }

    public function down(): void
    {
        $this->rewrite(fn (mixed $decoded, string $stored) => is_string($decoded) ? json_encode(SealedSetting::open($stored)) : null);
    }

    /**
     * @param  Closure(mixed, string): (string|null)  $change  the new stored value, or null to leave the row
     */
    private function rewrite(Closure $change): void
    {
        $table = config('lir-kit.tables.settings');

        foreach (DB::table($table)->whereNotNull('value')->get(['key', 'value']) as $row) {
            $value = $change(json_decode($row->value, true), $row->value);

            if ($value !== null) {
                DB::table($table)->where('key', $row->key)->update(['value' => $value]);
                Cache::forget('lir-kit:setting:'.$row->key);
            }
        }
    }
};
