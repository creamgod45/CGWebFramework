<?php

namespace App\Http\Requests;

use App\Models\Note;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class NoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $note = $this->route('note');

        return $note instanceof Note
            ? $this->user()?->can('update', $note) ?? false
            : $this->user()?->can('create', Note::class) ?? false;
    }

    public function rules(): array
    {
        $userId = $this->user()?->id;

        return [
            'title' => ['required', 'string', 'max:128'],
            // 對應 text 欄位（65535 bytes）。用字元數上限保守一點：
            // 中文一個字最多 4 bytes，16000 字元最壞情況是 64000 bytes
            'body' => ['nullable', 'string', 'max:16000'],
            'notebook_id' => [
                'nullable', 'integer',
                // 只能指定自己的分類。少了 where 就能把筆記塞進別人的分類裡
                Rule::exists('notebook', 'id')->where('user_id', $userId),
            ],
            'pinned' => ['nullable', 'boolean'],
            // 標籤以名稱送出，controller 再 firstOrCreate
            'tags' => ['nullable', 'array', 'max:10'],
            'tags.*' => ['string', 'max:32'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $tags = $this->input('tags');

        // 前端送的是逗號分隔字串（一個 input 就搞定），這裡拆成陣列
        if (is_string($tags)) {
            $tags = preg_split('/[,，]/u', $tags) ?: [];
        }

        $this->merge([
            'pinned' => $this->boolean('pinned'),
            'tags' => collect(is_array($tags) ? $tags : [])
                ->map(fn ($tag) => trim(mb_substr((string) $tag, 0, 32)))
                ->filter()
                // 大小寫不同視為同一個標籤，避免 work / Work 各存一份
                ->unique(fn (string $tag) => mb_strtolower($tag))
                ->values()
                ->all(),
        ]);
    }

    public function attributes(): array
    {
        return [
            'title' => __('note.field.title'),
            'body' => __('note.field.body'),
            'notebook_id' => __('note.field.notebook'),
            'tags' => __('note.field.tags'),
        ];
    }
}
