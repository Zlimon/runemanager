<?php

namespace App\Http\Controllers;

use App\Services\Users\UserDataExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Profile → "Download your data": everything held about the signed-in user
 * as one JSON file (GDPR Art. 20).
 */
class UserDataExportController extends Controller
{
    public function show(Request $request, UserDataExport $export): JsonResponse
    {
        $filename = 'runemanager-data-'.now()->format('Y-m-d').'.json';

        return response()
            ->json($export->build($request->user()), options: JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            ->header('Content-Disposition', "attachment; filename=\"{$filename}\"");
    }
}
