<?php

namespace App\Http\Controllers;

use App\Services\Legal\LegalDocument;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Jetstream\Http\Controllers\Inertia\PrivacyPolicyController as JetstreamPrivacyPolicyController;

/**
 * Jetstream's `policy.show` route, bound to this class in AppServiceProvider so
 * the policy template gets the instance's details filled in.
 */
class PrivacyPolicyController extends JetstreamPrivacyPolicyController
{
    public function show(Request $request, ?LegalDocument $document = null): Response
    {
        return Inertia::render('PrivacyPolicy', [
            'policy' => ($document ?? app(LegalDocument::class))->render('policy.md'),
        ]);
    }
}
