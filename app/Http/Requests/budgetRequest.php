<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class budgetRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'threshold' => ['required'],
            'value' => ['required'],
            'user_id' => ['required', 'exists:users'],
        ];
    }

    public function authorize(): bool
    {
        return true;
    }
}
