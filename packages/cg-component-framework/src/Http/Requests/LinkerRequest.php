<?php

namespace Cg\ComponentFramework\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Linker 端點的傳輸層驗證。
 *
 * 這裡只驗「封包長得對不對」，不驗業務參數 —— 那是元件的 #[Validate] 的事。
 * args 允許巢狀（跟 render-blade 的 params 只收純量不同），因為 linker
 * 傳的是業務資料而不是渲染指令；上限用 JSON 深度與大小控制。
 */
class LinkerRequest extends FormRequest
{
    public function authorize(): bool
    {
        // 端點本身要登入。個別方法的授權在元件的 #[Authorize]
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'component' => ['required', 'string', 'max:64', 'regex:/^[a-z][a-zA-Z0-9]*$/'],
            'instance' => ['required', 'string', 'uuid'],
            'method' => ['required', 'string', 'max:64', 'regex:/^[a-zA-Z][a-zA-Z0-9]*$/'],
            'rev' => ['required', 'integer', 'min:0'],
            'args' => ['nullable', 'array'],
        ];
    }
}
