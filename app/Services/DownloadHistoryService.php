<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class DownloadHistoryService
{
    private static bool $ensured = false;

    private function ensureTable(): void
    {
        if (self::$ensured) {
            return;
        }

        DB::statement('
            CREATE TABLE IF NOT EXISTS riwayat_unduhan (
                id SERIAL PRIMARY KEY,
                waktu TIMESTAMPTZ DEFAULT NOW(),
                jenis TEXT NOT NULL,
                nama_file TEXT NOT NULL,
                batch_id INTEGER NULL,
                jumlah_data INTEGER NULL,
                detail TEXT NULL
            )
        ');

        self::$ensured = true;
    }

    public function record(
        string $jenis,
        string $namaFile,
        ?int $jumlahData = null,
        ?int $batchId = null,
        ?string $detail = null
    ): void {
        $this->ensureTable();

        DB::table('riwayat_unduhan')->insert([
            'waktu' => now('Asia/Jakarta'),
            'jenis' => $jenis,
            'nama_file' => $namaFile,
            'batch_id' => $batchId,
            'jumlah_data' => $jumlahData,
            'detail' => $detail,
        ]);
    }

    public function latest(int $limit = 100): array
    {
        $this->ensureTable();

        return DB::table('riwayat_unduhan')
            ->select(
                'id',
                'waktu',
                'jenis',
                'nama_file',
                'batch_id',
                'jumlah_data',
                'detail'
            )
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(function ($row) {
                $row->waktu = $row->waktu
                    ? \Carbon\Carbon::parse($row->waktu)
                        ->timezone('Asia/Jakarta')
                        ->format('Y-m-d H:i:s')
                    : null;

                return (array) $row;
            })
            ->all();
    }
}
