<?php

namespace App\Rules;

use App\Http\Controllers\Controller;
use App\Traits\CanRenderCallSafely;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Log;
use ReflectionClass;

/**
 * name 必須是「可安全被前端呼叫」的 Controller。
 *
 * 條件：功能開著、類別存在且可實例化、是本專案 Controller 的子類、
 * 並且真的用了 CanRenderCallSafely（不是只湊一個同名方法）。
 */
class ViewControllerCallableRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->passes($value)) {
            return;
        }

        Log::warning('renderBlade: rejected controller', ['name' => $value]);

        $fail('not supported yet.');
    }

    protected function passes(mixed $value): bool
    {
        if (! config('app.render_blade')) {
            return false;
        }

        if (! is_string($value) || ! class_exists($value)) {
            return false;
        }

        if (! is_subclass_of($value, Controller::class)) {
            return false;
        }

        // 抽象類別 app() 不出來，先擋掉才不會噴 500
        if ((new ReflectionClass($value))->isAbstract()) {
            return false;
        }

        // 用 trait 判定而不是 method_exists，避免只是剛好有同名方法
        return in_array(CanRenderCallSafely::class, $this->traitsOf($value), true);
    }

    /** 含父類別與 trait 內嵌 trait 的完整清單 */
    protected function traitsOf(string $class): array
    {
        $traits = [];

        foreach (array_merge([$class], class_parents($class) ?: []) as $current) {
            $traits += class_uses($current) ?: [];
        }

        foreach ($traits as $trait) {
            $traits += class_uses($trait) ?: [];
        }

        return array_values($traits);
    }
}
