<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        // 已登入就不該再走註冊
        return $this->user() === null;
    }

    public function rules(): array
    {
        return [
            'username' => [
                'required',
                'string',
                'min:3',
                'max:32',
                'regex:/^[A-Za-z0-9_.-]+$/',
                Rule::unique('users', 'username'),
            ],
            'email' => [
                'required',
                'string',
                'email:rfc,dns',
                'max:254',
                Rule::unique('users', 'email'),
            ],
            'password' => [
                'required',
                'string',
                'confirmed',
                Password::defaults(),
            ],
        ];
    }

    /** 正規化：避免 " Foo " 與 "foo" 被當成不同帳號而繞過 unique */
    protected function prepareForValidation(): void
    {
        $username = $this->input('username');
        $email = $this->input('email');

        $this->merge([
            'username' => is_string($username) ? trim($username) : $username,
            'email' => is_string($email) ? mb_strtolower(trim($email)) : $email,
        ]);
    }

    public function attributes(): array
    {
        return [
            'username' => __('view.components.username'),
            'email' => __('view.components.email'),
            'password' => __('view.components.password'),
        ];
    }
}
