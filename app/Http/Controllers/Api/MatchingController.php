<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DraftService;
use App\Services\OutletIdService;
use App\Services\OutletMatchingService;
use App\Services\MasterOutletService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Throwable;
use App\Services\ExportService;
use App\Services\DownloadHistoryService;

class MatchingController extends Controller
{
    public function __construct(
        private DraftService $drafts,
        private OutletMatchingService $matching,
        private OutletIdService $ids,
        private MasterOutletService $master,
        private ExportService $export,
        private DownloadHistoryService $downloadHistory,
    ) {}

    private function restore(string $token)
    {
        if (!preg_match('/^[a-zA-Z0-9]{12,32}$/', $token)) {
            return null;
        }

        return $this->drafts->restore($token);
    }

    private function options(array $state): array
    {
        $args = $state['run_args'] ?? [];

        return [
            'cust_cfg' => $args['cust_cfg'] ?? [],
            'keputusan' => $state['keputusan'] ?? ($args['keputusan'] ?? []),
            'kota_override' => $state['kota_override'] ?? ($args['kota_override'] ?? []),
            'nama_override' => $state['nama_override'] ?? ($args['nama_override'] ?? []),
            'segmen_override' => $state['segmen_override'] ?? ($args['segmen_override'] ?? []),
            'master_nama_override' => $state['master_nama_override'] ?? ($args['master_nama_override'] ?? []),
            'ganti_id' => (bool) ($state['ganti_id_aktif'] ?? ($args['ganti_id'] ?? false)),
            'known' => $this->ids->knownFromWilayah(),
        ];
    }

    /**
     * false dari DraftService::save() bisa berarti state tidak berubah.
     * Verifikasi ulang state tersimpan sebelum menganggapnya gagal.
     */
    private function persist(string $token, array $state): bool
    {
        if ($this->drafts->save($token, $state)) {
            return true;
        }

        $restored = $this->drafts->restore($token);

        return $restored
            && $this->drafts->signature($restored['state'])
                === $this->drafts->signature($state);
    }

    public function process(Request $request, string $token)
    {
        $restored = $this->restore($token);

        if (!$restored) {
            return response()->json([
                'success' => false,
                'message' => 'Draft tidak ditemukan atau sudah kedaluwarsa.',
            ], 404);
        }

        $state = $restored['state'];

        $data = $request->validate([
            'cust_cfg' => ['sometimes', 'array'],
            'keputusan' => ['sometimes', 'array'],
            'kota_override' => ['sometimes', 'array'],
            'nama_override' => ['sometimes', 'array'],
            'segmen_override' => ['sometimes', 'array'],
            'master_nama_override' => ['sometimes', 'array'],
            'ganti_id' => ['sometimes', 'boolean'],
        ]);

        foreach ($data as $key => $value) {
            if ($key === 'ganti_id') {
                $state['ganti_id_aktif'] = $value;
            } else {
                $state[$key] = $value;
            }
        }

        try {
            $opts = $this->options($state);
            $res = $this->matching->process($state['cl'], $opts);

            // Simpan hanya opsi yang diperlukan untuk membangun ulang hasil.
            unset($opts['known']);

            $state['run_args'] = $opts;
            $state['rv'] = $res['calon'] ?? [];
            $state['rv_ver'] = ($state['rv_ver'] ?? 0) + 1;
            $state['tahap'] = 2;
            $state['ganti_id_aktif'] = (bool) ($opts['ganti_id'] ?? false);
            $state['keputusan'] = $opts['keputusan'];
            $state['kota_override'] = $opts['kota_override'];
            $state['nama_override'] = $opts['nama_override'];
            $state['segmen_override'] = $opts['segmen_override'];
            $state['master_nama_override'] = $opts['master_nama_override'];
            $state['saved'] = false;

            if (!$this->persist($token, $state)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Hasil matching gagal disimpan sebagai draft.',
                ], 500);
            }

            return response()->json([
                'success' => true,
                'message' => 'Matching berhasil diproses.',
                'data' => [
                    'token' => $token,
                    'total_review' => count($state['rv']),
                    'stats' => $res['stats'] ?? [],
                    'cust_match' => $res['cust_match'] ?? [],
                    'cek_manual' => $res['cek_manual'] ?? [],
                    'gabung' => $res['gabung'] ?? [],
                    'preview' => array_slice($state['rv'], 0, 10),
                ],
            ]);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Gagal menjalankan matching.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    public function result(string $token, Request $request)
    {
        $restored = $this->restore($token);

        if (!$restored) {
            return response()->json([
                'success' => false,
                'message' => 'Draft tidak ditemukan atau sudah kedaluwarsa.',
            ], 404);
        }

        $state = $restored['state'];

        if ((int) ($state['tahap'] ?? 0) < 2 || empty($state['run_args'])) {
            return response()->json([
                'success' => false,
                'message' => 'Matching belum dijalankan untuk draft ini.',
            ], 409);
        }

        try {
            $res = $this->matching->process(
                $state['cl'],
                $this->options($state)
            );

            $rows = $state['rv'] ?? ($res['calon'] ?? []);
            $page = max(1, (int) $request->query('page', 1));
            $perPage = min(100, max(1, (int) $request->query('per_page', 20)));

            return response()->json([
                'success' => true,
                'data' => [
                    'total_rows' => count($rows),
                    'stats' => $res['stats'] ?? [],
                    'cust_match' => $res['cust_match'] ?? [],
                    'cek_manual' => $res['cek_manual'] ?? [],
                    'gabung' => $res['gabung'] ?? [],
                    'rows' => array_slice($rows, ($page - 1) * $perPage, $perPage),
                    'pagination' => [
                        'page' => $page,
                        'per_page' => $perPage,
                        'total_pages' => (int) ceil(count($rows) / $perPage),
                    ],
                ],
            ]);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Gagal mengambil hasil matching.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    public function review(Request $request, string $token)
    {
        $restored = $this->restore($token);

        if (!$restored) {
            return response()->json([
                'success' => false,
                'message' => 'Draft tidak ditemukan atau sudah kedaluwarsa.',
            ], 404);
        }

        $data = $request->validate([
            'edits' => ['required', 'array', 'min:1'],
        ]);

        $state = $restored['state'];

        if ((int) ($state['tahap'] ?? 0) < 2 || empty($state['run_args'])) {
            return response()->json([
                'success' => false,
                'message' => 'Jalankan matching terlebih dahulu.',
            ], 409);
        }

        try {
            $opts = $this->options($state);
            $res = $this->matching->process($state['cl'], $opts);

            $currentReview = $state['rv'] ?? ($res['calon'] ?? []);
            $updatedReview = $this->matching->applyReviewEdits(
                $currentReview,
                $data['edits'],
                $res,
                $opts['known']
            );

            $state['rv'] = $updatedReview;
            $state['rv_ver'] = ($state['rv_ver'] ?? 0) + 1;
            $state['saved'] = false;

            if (!$this->persist($token, $state)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Perubahan review gagal disimpan.',
                ], 500);
            }

            return response()->json([
                'success' => true,
                'message' => 'Review berhasil diperbarui.',
                'data' => [
                    'total_rows' => count($updatedReview),
                    'preview' => array_slice($updatedReview, 0, 10),
                ],
            ]);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Gagal menerapkan perubahan review.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    public function commit(string $token)
    {
        $restored = $this->restore($token);

        if (!$restored) {
            return response()->json([
                'success' => false,
                'message' => 'Draft tidak ditemukan atau sudah kedaluwarsa.',
            ], 404);
        }

        $state = $restored['state'];

        if ((int) ($state['tahap'] ?? 0) < 2 || empty($state['run_args'])) {
            return response()->json([
                'success' => false,
                'message' => 'Matching belum dijalankan.',
            ], 409);
        }

        try {
            // Bangun ulang hasil berdasarkan data draft dan opsi matching.
            $res = $this->matching->process(
                $state['cl'],
                $this->options($state)
            );

            $rv = $state['rv'] ?? ($res['calon'] ?? []);
            $plan = $this->matching->buildPlan($res, $rv);

            if (empty($plan['updates']) && empty($plan['inserts'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada perubahan master yang perlu disimpan.',
                ], 422);
            }

            // Simpan perubahan master sekaligus arsip hasil cleansing.
            // Arsip hanya dibuat setelah proses simpan master berhasil.
$batchId = $this->master->applyBatch($plan, [
    'batch_week' => $state['batch_week'] ?? now('Asia/Jakarta')->format('o-\WW'),
    'nama_file' => $state['nama_file'] ?? 'IMPORT',
    'hash_file' => $state['hash'] ?? '',
    'ringkasan' => 'Commit matching dari API',
    'hasil_cleansing' => $state['cl'] ?? [],
]);

            // Draft dan file upload dihapus setelah transaksi master berhasil.
            $this->drafts->delete($token);
            Storage::disk('local')->delete("mdm-imports/{$token}.xlsx");

            return response()->json([
                'success' => true,
                'message' => 'Data berhasil disimpan ke master.',
                'data' => [
                    'batch_id' => $batchId,
                    'updates' => count($plan['updates'] ?? []),
                    'inserts' => count($plan['inserts'] ?? []),
                    'stats' => $plan['stats'] ?? [],
                ],
            ]);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Commit gagal. Data master tidak dianggap berhasil disimpan.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    public function exportResult(string $token)
    {
        try {
            $state = $this->restore($token);

            if (!$state) {
                return response()->json([
                    'success' => false,
                    'message' => 'Draft tidak ditemukan atau sudah kedaluwarsa.',
                ], 404);
            }

            if (
                ($state['tahap'] ?? 0) < 2 ||
                empty($state['run_args'])
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Draft belum menyelesaikan proses matching.',
                ], 422);
            }

            $res = $this->matching->process(
                $state['cl'],
                $this->options($state)
            );

            $rv = $state['rv'] ?? ($res['calon'] ?? []);

            $plan = $this->matching->buildPlan($res, $rv);

            if (empty($plan['updates']) && empty($plan['inserts'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada hasil proses yang dapat diunduh.',
                ], 422);
            }

            $filename = 'HASIL_PROSES_' .
                now('Asia/Jakarta')->format('Ymd_His');

            $path = $this->export->resultWorkbook(
                $plan,
                null
            );

            $this->downloadHistory->record(
                'HASIL PROSES',
                basename($path),
                count($plan['updates'] ?? []) +
                    count($plan['inserts'] ?? []),
                null,
                'Unduhan hasil cleansing dan matching; Draft: ' . $token
            );

            return response()->download($path)->deleteFileAfterSend(true);

        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Gagal membuat file hasil proses.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }
}
