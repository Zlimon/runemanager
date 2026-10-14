<?php

namespace App\Http\Controllers;

use App\Services\Legal\LegalDocument;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Jetstream\Http\Controllers\Inertia\TermsOfServiceController as JetstreamTermsOfServiceController;

/**
 * Jetstream's `terms.show` route, bound to this class in AppServiceProvider so
 * the terms template gets the instance's details filled in.
 */
class TermsOfServiceController extends JetstreamTermsOfServiceController
{
    public function show(Request $request, ?LegalDocument $document = null): Response
    {
        return Inertia::render('TermsOfService', [
            'terms' => ($document ?? app(LegalDocument::class))->render('terms.md'),
        ]);
    }
}
