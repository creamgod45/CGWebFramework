<?php

namespace App\Http\Requests;

use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;

class CustomerRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required'],
            'email' => ['required', 'email', 'max:254'],
            'phone' => ['nullable'],
            'address' => ['nullable'],
            'city' => ['nullable'],
            'state' => ['nullable'],
            'country' => ['nullable'],
            'zip_code' => ['nullable'],
            'avatar' => ['nullable', 'file','image','mimes:jpeg,png,jpg,svg','max:2048'],
        ];
    }

    public function authorize(): bool
    {
        return $this->user()?->can('create', Customer::class) ?? false;
    }
}
