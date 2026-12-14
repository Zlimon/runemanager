<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Services\Instance\RuntimeHealth;
use Illuminate\Http\JsonResponse;

/**
 * Deep health check for the control plane: 200 when the databases, the
 * scheduler, the queue worker and Reverb are all alive, 503 otherwise, with
 * each check's result in the body. Token-guarded by EnsureInternalToken.
 */
class HealthController extends Controller
{
    public function show(RuntimeHealth $health): JsonResponse
    {
        $report = $health->report();

        return response()->json($report, $report['ok'] ? 200 : 503);
    }
}
