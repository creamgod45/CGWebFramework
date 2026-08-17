<?php

namespace App\Http\Requests;

use App\Models\Customer;
use App\Models\File;
use Illuminate\Foundation\Http\FormRequest;

class FileFormRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'type' => ['required'],
            'disk' => ['required'],
            'path' => ['required'],
            'filename' => ['required'],
            'extension' => ['required'],
            'store_name' => ['required'],
            'original_name' => ['required'],
            'size' => ['required'],
            'mime_type' => ['required'],
            'author' => ['required'],
        ];
    }

    public function authorize(): bool
    {
        return $this->user()?->can('create', File::class) ?? false;
    }
}
