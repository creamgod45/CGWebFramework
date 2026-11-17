<?php

namespace App\Http\Requests;

use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $customer = $this->route('customer');

        // 有路由參數就是編輯，交給 policy 判斷是不是自己的資料
        return $customer instanceof Customer
            ? $this->user()?->can('update', $customer) ?? false
            : $this->user()?->can('create', Customer::class) ?? false;
    }

    public function rules(): array
    {
        $customer = $this->route('customer');

        return [
            'name' => ['required', 'string', 'max:128'],
            'email' => [
                'required', 'string', 'email', 'max:254',
                // 編輯時要排除自己，否則永遠撞到自己的 email
                Rule::unique('customer', 'email')->ignore($customer instanceof Customer ? $customer->id : null),
            ],
            'phone' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:64'],
            'state' => ['nullable', 'string', 'max:64'],
            'country' => ['nullable', 'string', 'max:64'],
            'zip_code' => ['nullable', 'string', 'max:16'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,bmp', 'max:10240'],
            // FileDrop 完成後送來的檔案 id；擁有權與型別在 controller 再驗一次
            'avatar_file' => ['nullable', 'integer', 'exists:file,id'],
            'remove_avatar' => ['nullable', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        $this->merge([
            'email' => is_string($email) ? mb_strtolower(trim($email)) : $email,
        ]);
    }

    public function attributes(): array
    {
        return collect(['name', 'email', 'phone', 'address', 'city', 'state', 'country', 'zip_code', 'avatar'])
            ->mapWithKeys(fn (string $field) => [$field => __('view.components.'.$field)])
            ->all();
    }
}
