<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Turning eval mode on or off.
 */
class UpdateEvalModeRequest extends FormRequest
{
    /**
     * @return array<string, list<ValidationRule|Closure|string>>
     */
    public function rules(): array
    {
        return [
            'on' => ['required', 'boolean'],
        ];
    }
}
