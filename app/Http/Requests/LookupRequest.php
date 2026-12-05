<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LookupRequest extends FormRequest
{
    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'command' => ['required', Rule::in(['doc'])],
            'repo' => ['required', 'string', 'max:255'],
            'q' => ['required', 'string', 'max:500'],
        ];
    }
}
