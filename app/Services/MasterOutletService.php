<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class MasterOutletService
{
    /**
     * Mengambil data dari tabel master_outlet.
     */
    public function query()
    {
        return DB::table('master_outlet');
    }

    /**
     * Mengubah nilai menjadi string.
     */
    public static function str(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_array($value) || is_object($value)) {
            return json_encode($value) ?: '';
        }

        return trim((string) $value);
    }
}
