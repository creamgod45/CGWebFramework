<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class AuthenticateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => [ 'required', 'string', 'email' ],
            'password' => [ 'required', 'string', Password::defaults() ],
            'remember' => [ 'nullable', 'boolean' ],
        ];
    }
}
