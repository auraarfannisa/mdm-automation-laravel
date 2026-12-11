<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Draft pekerjaan yang belum disimpan ke master (tahan refresh / tombol Back).
 * Disimpan di tabel draft_kerja (Neon) dengan token di URL (?s=...).
 * Format payload: JSON -> gzip -> base64 -> bytea (tidak lagi pickle Python).
 * Semua method aman: kegagalan tidak boleh mengganggu aplikasi.
 */
class DraftService
{
    public const HARI = 14;

    /** Kunci state yang ikut disimpan. */
    public const KUNCI = [
        'nama_file', 'hash', 'batch_week', 'base_ver', 'tahap', 'cl', 'cl_run', 'kol_cl', 'info_bersih',
        'n_cust_cocok', 'run_args', 'ganti_id_aktif', 'keputusan', 'kota_override', 'nama_override',
        'segmen_override', 'master_nama_override', 'rv', 'rv_ver', 'tab_aktif', 'sama_pilih', 'cust_pilih', 'saved',
    ];

    public function __construct(private BatchHistoryService $history)
    {
    }

    public function newToken(): string
    {
        return substr(bin2hex(random_bytes(8)), 0, 12);
    }

    /** Sidik jari ringan keadaan kerja; draft hanya ditulis ulang bila berubah. */
    public function signature(array $state): string
    {
        $h = md5((string) json_encode(
            array_diff_key($state, array_flip(['cl', 'rv'])),
            JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE
        ));
        foreach (['cl' => ['KOTA_BARU', 'SEGMENT_BARU', 'PNAMLANG_AKHIR'],
                  'rv' => ['KOTA_BARU', 'SEGMENT_BARU', 'PNAMLANG_AKHIR', 'SETUJU', 'BUANG', 'GABUNG']] as $k => $kols) {
            $h .= '|' . count($state[$k] ?? []);
            foreach ($state[$k] ?? [] as $row) {
                $h = md5($h . implode('~', array_map(fn ($c) => MasterOutletService::str($row[$c] ?? ''), $kols)));
            }
        }

        return $h;
    }

    /** Simpan bila berubah. True bila benar-benar menulis. */
    public function save(string $token, array $state): bool
    {
        if ($token === '' || empty($state['cl'])) {
            return false;
        }
        try {
            $this->history->ensureTables();
            $state = array_intersect_key($state, array_flip(self::KUNCI));
            $sig = $this->signature($state);
            if (Cache::get("mdm.draft.sig.{$token}") === $sig) {
                return false;
            }
            $json = json_encode($state, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            $blob = base64_encode(gzcompress((string) $json, 3));
            DB::statement(
                "INSERT INTO draft_kerja (token, waktu, nama_file, tahap, payload) VALUES (?, now(), ?, ?, decode(?, 'base64')) "
                . 'ON CONFLICT (token) DO UPDATE SET waktu = now(), nama_file = EXCLUDED.nama_file, '
                . 'tahap = EXCLUDED.tahap, payload = EXCLUDED.payload',
                [$token, MasterOutletService::str($state['nama_file'] ?? ''), (int) ($state['tahap'] ?? 0), $blob]
            );
            Cache::put("mdm.draft.sig.{$token}", $sig, now()->addDays(self::HARI));

            return true;
        } catch (\Throwable $e) {
            report($e);

            logger()->error('DraftService save gagal', [
                'token' => $token,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return false;
        }
    }

    /** @return array{state:array, waktu:string}|null null bila tidak ada / sudah disimpan ke master */
    public function restore(string $token): ?array
    {
        try {
            $r = DB::selectOne("SELECT encode(payload, 'base64') AS p, waktu FROM draft_kerja WHERE token = ?", [$token]);
            if (!$r) {
                return null;
            }
            $json = gzuncompress((string) base64_decode($r->p));
            $state = json_decode((string) $json, true);
            if (!is_array($state) || empty($state['cl']) || !empty($state['saved'])) {
                return null;
            }
            Cache::put("mdm.draft.sig.{$token}", $this->signature($state), now()->addDays(self::HARI));

            return ['state' => $state, 'waktu' => BatchHistoryService::wib($r->waktu)];
        } catch (\Throwable $e) {
            logger()->error('DraftService restore gagal', [
                'token' => $token,
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return null;
        }
    }

    /** Draft terakhir (untuk tombol "Pulihkan pekerjaan terakhir"). */
    public function latest(): ?array
    {
        try {
            $this->purgeExpired();
            $r = DB::table('draft_kerja')->select('token', 'nama_file', 'waktu', 'tahap')->orderByDesc('waktu')->first();

            return $r ? ['token' => $r->token, 'nama_file' => $r->nama_file, 'tahap' => (int) $r->tahap,
                         'waktu' => BatchHistoryService::wib($r->waktu)] : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function delete(string $token): void
    {
        try {
            DB::table('draft_kerja')->where('token', $token)->delete();
            Cache::forget("mdm.draft.sig.{$token}");
        } catch (\Throwable) {
        }
    }

    public function purgeExpired(): void
    {
        try {
            DB::statement('DELETE FROM draft_kerja WHERE waktu < now() - make_interval(days => ?)', [self::HARI]);
        } catch (\Throwable) {
        }
    }

    /** Dipanggil di akhir halaman Update: simpan draft, atau hapus bila hasil sudah tersimpan ke master. */
    public function checkpoint(string $token, array $state): void
    {
        !empty($state['saved']) ? $this->delete($token) : $this->save($token, $state);
    }
}