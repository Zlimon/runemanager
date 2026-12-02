<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Plugin\PluginMeta;
use Illuminate\Http\JsonResponse;

class PluginMetaController extends Controller
{
    /**
     * What this site accepts from the plugin (the version contract). Open to
     * anyone and never refused with 426, so any plugin build can read it
     * before it logs in.
     */
    public function show(PluginMeta $meta): JsonResponse
    {
        return response()->json($meta->toArray())
            ->header('Cache-Control', 'public, max-age=300');
    }
}
