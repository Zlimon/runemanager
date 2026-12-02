<?php

namespace App\Services\Legal;

use App\Support\Instance;
use Illuminate\Support\Str;
use Laravel\Jetstream\Jetstream;

/**
 * Renders a legal markdown template (`resources/markdown/{policy,terms}.md`)
 * with the instance's own details filled in. Placeholders are written
 * `{{ instance_name }}`, `{{ operator_email }}` and `{{ site_url }}`; values are
 * inserted as escaped text after the markdown is rendered, and an operator contact email that was never set shows as a visible
 * "[operator contact email not set]" so the gap is obvious.
 */
class LegalDocument
{
    /** @param  string  $file  Markdown file name, e.g. `policy.md`. */
    public function render(string $file): string
    {
        $markdown = file_get_contents(Jetstream::localizedMarkdownPath($file));

        // Values go in after rendering, as escaped text, so a name or email
        // can never be read as markdown (links) or HTML.
        $html = Str::markdown($markdown, ['html_input' => 'escape', 'allow_unsafe_links' => false]);

        return strtr($html, $this->replacements());
    }

    /**
     * @return array<string, string>
     */
    private function replacements(): array
    {
        return [
            '{{ instance_name }}' => e(Instance::displayName()),
            '{{ operator_email }}' => e(Instance::operatorEmail() ?? '[operator contact email not set]'),
            '{{ site_url }}' => e(rtrim((string) config('app.url'), '/')),
        ];
    }
}
