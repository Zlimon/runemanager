<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * A plain-text Wavefront upload (`obj` or `mtl`), checked by content because
 * the extension alone would let anything through to the public disk. Rejects
 * NUL bytes and markup (a browser that sniffs the file must never find HTML or
 * SVG in it). An OBJ must hold at least one vertex (`v `) and one face (`f `)
 * line and an MTL at least one `newmtl`, as every plugin export does.
 */
class WavefrontFile implements ValidationRule
{
    /**
     * @param  'obj'|'mtl'  $kind
     */
    public function __construct(private string $kind) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $contents = $value instanceof UploadedFile ? $value->get() : false;

        if (! is_string($contents) || str_contains($contents, "\0") || preg_match('#<[A-Za-z/!]#', $contents) === 1) {
            $fail('The :attribute must be a plain-text Wavefront file.');

            return;
        }

        $hasContent = $this->kind === 'mtl'
            ? preg_match('/^newmtl\s/m', $contents) === 1
            : preg_match('/^v\s/m', $contents) === 1 && preg_match('/^f\s/m', $contents) === 1;

        if (! $hasContent) {
            $fail($this->kind === 'mtl'
                ? 'The :attribute must contain at least one material.'
                : 'The :attribute must contain vertex and face data.');
        }
    }
}
