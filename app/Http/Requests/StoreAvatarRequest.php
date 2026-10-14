<?php

namespace App\Http\Requests;

use App\Rules\WavefrontFile;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreAvatarRequest extends FormRequest
{
    /**
     * Access is enforced by the route middleware (sanctum + plugin.account,
     * which also resolves the target Account onto the request attributes).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Wavefront OBJ + optional MTL exported by the RuneLite plugin.
     * OBJ/MTL are plain text so they're validated by extension rather than MIME,
     * plus a content check. A player export is a few hundred KB and its MTL a
     * few KB; the caps leave headroom for the largest NPC models.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'model' => ['required', 'file', 'extensions:obj', 'max:4096', new WavefrontFile('obj')],
            'material' => ['nullable', 'file', 'extensions:mtl', 'max:1024', new WavefrontFile('mtl')],
            // The opponent's model, sent only while the player is fighting an NPC.
            'npc_model' => ['nullable', 'file', 'extensions:obj', 'max:8192', new WavefrontFile('obj')],
            'npc_material' => ['nullable', 'file', 'extensions:mtl', 'max:1024', new WavefrontFile('mtl')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'model.extensions' => 'The avatar model must be a Wavefront .obj file.',
            'material.extensions' => 'The avatar material must be a .mtl file.',
            'npc_model.extensions' => 'The opponent model must be a Wavefront .obj file.',
            'npc_material.extensions' => 'The opponent material must be a .mtl file.',
        ];
    }
}
