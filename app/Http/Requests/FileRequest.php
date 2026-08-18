<?php

namespace App\Http\Requests;

use App\Models\File;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 檔案的編輯表單。
 *
 * 這裡不驗證上傳內容 —— 實際檔案由 FileDrop 的 /file-drop/complete
 * 建立資料列，那條路徑有自己的票驗證。使用者在這頁能改的只有
 * 「顯示名稱」，實際存檔名是隨機字串，不開放編輯。
 */
class FileRequest extends FormRequest
{
    public function authorize(): bool
    {
        $file = $this->route('file');

        return $file instanceof File
            ? $this->user()?->can('update', $file) ?? false
            : $this->user()?->can('create', File::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'original_name' => ['required', 'string', 'max:255'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('original_name');

        $this->merge([
            'original_name' => is_string($name) ? trim($name) : $name,
        ]);
    }

    public function attributes(): array
    {
        return [
            'original_name' => __('file.fields.name'),
        ];
    }
}
