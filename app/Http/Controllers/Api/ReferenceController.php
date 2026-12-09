<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PedomanService;
use App\Services\SegmentService;

class ReferenceController extends Controller
{
    public function __construct(
        private PedomanService $pedoman,
        private SegmentService $segments,
    ) {}

public function regions()
{
    return response()->json([
        'success' => true,
        'data' => [
            'options' => $this->pedoman->allOfficialNames(),
            'stats' => $this->pedoman->stats(),
        ],
    ]);
}

    public function segments()
    {
        return response()->json([
            'success' => true,
            'data' => [
                'options' => $this->segments->options(),
                'official' => $this->segments->officialSegments(),
            ],
        ]);
    }
}