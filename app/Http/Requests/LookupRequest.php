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
            'command' => ['required', Rule::in(['issue', 'doc'])],
            'repo' => ['required', 'string', 'max:255'],
            'number' => ['required_if:command,issue', 'integer', 'min:1'],
            'q' => ['required_if:command,doc', 'string', 'max:500'],
        ];
    }
}
