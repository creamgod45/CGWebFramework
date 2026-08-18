<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:64'],
            // mimes 是靠實際內容判斷，不是看副檔名
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            // FileDrop 完成後送來的檔案 id；擁有權與型別在 controller 再驗一次
            'avatar_file' => ['nullable', 'integer', 'exists:file,id'],
            'remove_avatar' => ['nullable', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('name');

        $this->merge([
            'name' => is_string($name) ? trim($name) : $name,
        ]);
    }

    public function attributes(): array
    {
        return [
            'name' => __('view.components.name'),
            'avatar' => __('view.components.avatar'),
        ];
    }
}
