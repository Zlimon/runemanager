<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** The member's choice to hide their online status and live position from other members. */
class UpdatePresencePrivacyRequest extends FormRequest
{
    /** Access is enforced by the route's auth middleware. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'hide_presence' => ['required', 'boolean'],
        ];
    }
}
