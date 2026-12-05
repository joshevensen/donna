<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Turning discussion mode on or off.
 */
class UpdateDiscussionRequest extends FormRequest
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
