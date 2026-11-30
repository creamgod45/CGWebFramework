<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BudgetItemRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'budget_id' => ['required', 'exists:budgets'],
            'value' => ['required'],
            'user_id' => ['required', 'exists:users'],
        ];
    }

    public function authorize(): bool
    {
        return true;
    }
}
