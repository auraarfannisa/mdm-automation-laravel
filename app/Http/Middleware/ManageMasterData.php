<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ManageMasterData
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user || !$user->canManageMasterData()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Anda tidak memiliki izin untuk mengelola Master Data.',
                ], 403);
            }

            abort(403, 'Anda tidak memiliki izin untuk mengelola Master Data.');
        }

        return $next($request);
    }
}
