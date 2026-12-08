<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DraftService;

class DraftController extends Controller
{
    public function __construct(private DraftService $drafts) {}

    public function latest()
    {
        return response()->json([
            'success' => true,
            'data' => $this->drafts->latest(),
        ]);
    }

    public function show(string $token)
    {
        $restored = $this->drafts->restore($token);

        if (!$restored) {
            return response()->json([
                'success' => false,
                'message' => 'Draft tidak ditemukan atau sudah kedaluwarsa.',
            ], 404);
        }

        $state = $restored['state'];

        return response()->json([
            'success' => true,
            'data' => [
                'token' => $token,
                'waktu' => $restored['waktu'],
                'nama_file' => $state['nama_file'] ?? null,
                'tahap' => $state['tahap'] ?? 0,
                'total_rows' => count($state['cl'] ?? []),
                'total_review' => count($state['rv'] ?? []),
                'saved' => (bool) ($state['saved'] ?? false),
            ],
        ]);
    }

    public function destroy(string $token)
    {
        $this->drafts->delete($token);

        return response()->json([
            'success' => true,
            'message' => 'Draft dihapus jika tersedia.',
        ]);
    }
}