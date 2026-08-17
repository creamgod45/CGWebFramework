<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() === null;
    }

    public function rules(): array
    {
        // 這裡不做 exists 檢查：帳號存不存在屬於認證結果，
        // 在驗證層擋下來等於對外公開哪些帳號已註冊。
        return [
            'username' => ['required_without:email', 'nullable', 'string', 'max:32'],
            'email' => ['required_without:username', 'nullable', 'string', 'email', 'max:254'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ];
    }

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
