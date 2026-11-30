<?php

namespace App\Http\Controllers;

use App\Traits\CanRenderCallSafely;
use Illuminate\Contracts\View\View;
use InvalidArgumentException;

/**
 * 計算機 demo。
 *
 * 前端有一台純客戶端的計算機（狀態全在 renderBlade 的狀態存放區），
 * 這裡是「送伺服器重算」那條路的另一端。存在的理由是示範分界：
 *
 *   - 伺服器完全不知道客戶端存了什麼，只看得到這次明挑進 params 的三個值
 *   - params 一律當使用者輸入處理，型別、運算子、除以零都在這裡擋
 *   - 擋下來也只是回一段錯誤片段，客戶端狀態不受影響
 */
class CalculatorDemoController extends Controller
{
    use CanRenderCallSafely;

    /** 支援的運算子。前端傳什麼都不算數，以這裡為準 */
    protected const OPERATORS = ['+', '-', '*', '/'];

    /** demo 頁本身 */
    public function index()
    {
        return view('pages.calculator-demo');
    }

    /** 被 /render-blade 呼叫時渲染的結果片段 */
    public function renderCallSafely(array $params = [], string $method = 'components'): View
    {
        // params.* 的驗證規則只保證是字串、長度上限，內容仍是不可信輸入
        $a = $params['a'] ?? '';
        $b = $params['b'] ?? '';
        $op = $params['op'] ?? '';
        $precision = $params['precision'] ?? 'auto';

        $error = $this->validateInput($a, $b, $op);

        return view('pages.calculator-result', [
            'a' => $a,
            'b' => $b,
            'op' => $op,
            'error' => $error,
            'result' => $error === null ? $this->compute((float) $a, $op, (float) $b, $precision) : null,
            'computedAt' => now()->format('H:i:s'),
        ]);
    }

    /** @return string|null null 代表通過 */
    protected function validateInput(string $a, string $b, string $op): ?string
    {
        if (! is_numeric($a) || ! is_numeric($b)) {
            return '運算元不是數字';
        }

        if (! in_array($op, self::OPERATORS, true)) {
            return '不支援的運算子：'.$op;
        }

        if ($op === '/' && (float) $b === 0.0) {
            return '除以零';
        }

        return null;
    }

    protected function compute(float $a, string $op, float $b, string $precision): string
    {
        $value = match ($op) {
            '+' => $a + $b,
            '-' => $a - $b,
            '*' => $a * $b,
            '/' => $a / $b,
            default => throw new InvalidArgumentException('不支援的運算子：'.$op),
        };

        // 'auto' 以外的值只接受 0-6，避免 number_format 收到亂七八糟的位數
        return is_numeric($precision) && $precision >= 0 && $precision <= 6
            ? number_format($value, (int) $precision, '.', '')
            : (string) $value;
    }
}
