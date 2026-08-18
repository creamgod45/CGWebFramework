<?php

namespace App\Http\Requests;

use App\Rules\ValidatorRenderBladeCSRF;
use App\Rules\ViewControllerCallableRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RenderBladeRequest extends FormRequest
{
    /** 對應前端 CGEvent 的四種放置方式 */
    public const METHODS = ['isolated', 'toast', 'components', 'page'];

    public function authorize(): bool
    {
        return (bool) config('app.render_blade');
    }

    public function rules(): array
    {
        return [
            'method' => ['required', 'string', Rule::in(self::METHODS)],
            'name' => ['required', 'string', new ViewControllerCallableRule],
            'params' => ['nullable', 'array'],
            // params 的值只允許純量，擋掉巢狀陣列灌爆記憶體或塞進奇怪結構。
            // 2048 是為了讓 notify 的 actions JSON 字串進得來。
            'params.*' => ['nullable', 'string', 'max:2048'],
            // components 方式需要知道要塞進哪個元素
            'target' => ['nullable', 'string', 'max:128'],
            // 換頁後這個片段代表的目標網址；只用來決定選單 isActive
            'url' => ['nullable', 'string', 'max:2048'],
            'key' => ['required', 'string', new ValidatorRenderBladeCSRF],
        ];
    }
}
