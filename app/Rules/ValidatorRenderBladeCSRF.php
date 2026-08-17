<?php

namespace App\Rules;

use App\Http\Controllers\RenderBladeController;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Log;

class ValidatorRenderBladeCSRF implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if(filled($value)) {
            if (RenderBladeController::validateValue($value)) {
                return;
            }
        }
        Log::error('failed validation renderBladeCSRF');
        $fail("failed validation render");
    }
}
