<?php

namespace Cg\ComponentFramework\Support\Linker;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;

/**
 * @linker 的屬性產生器。
 *
 *   <div class="customer-page" @linker('customer')>
 *
 * Stateful 產出：
 *   data-linker="customer"
 *   data-linker-instance="9f2c…"
 *   data-linker-rev="0"
 *   data-linker-min-delay="800"
 *
 * Stateless 產出 alias、mode、temporary signed URL 與 min-delay，不建立伺服器端實例。
 *
 * data-linker-min-delay 是互動最低送出間隔（毫秒），來自
 * config('linker.interaction.min_delay_seconds')，見 config/linker.php。
 *
 * 值一律過 e()，理由與 RenderAttributes::bag() 相同：屬性值常常來自
 * 使用者資料，沒逃逸就是斷屬性注入。
 */
class LinkerAttributes
{
    public static function mount(string $alias, array $params = []): HtmlString
    {
        $class = LinkerRegistry::resolve($alias);

        if ($class === null) {
            // 開發期就炸掉：打錯別名不該等到瀏覽器才發現
            throw new InvalidArgumentException(
                "沒有註冊的 linker 元件：{$alias}（可用：".implode(', ', array_keys(LinkerRegistry::all())).'）'
            );
        }

        $userId = (int) (Auth::id() ?? 0);

        if ($userId === 0) {
            throw new InvalidArgumentException('@linker 需要登入的使用者');
        }

        if (LinkerRegistry::mode($alias) === LinkerMode::Stateless) {
            if ($params !== []) {
                throw new InvalidArgumentException(
                    '@linker Stateless 模式不支援掛載參數；請改由可驗證的呼叫參數傳遞範圍'
                );
            }

            return new HtmlString(implode(' ', [
                'data-linker="'.e($alias).'"',
                'data-linker-mode="'.LinkerMode::Stateless->value.'"',
                'data-linker-url="'.e(StatelessLinkerToken::issue($alias, $userId)).'"',
                self::minDelayAttribute(),
            ]));
        }

        $component = $class::mountNew($userId, $params);

        return new HtmlString(implode(' ', [
            'data-linker="'.e($alias).'"',
            'data-linker-instance="'.e($component->instance).'"',
            'data-linker-rev="'.e((string) $component->rev).'"',
            self::minDelayAttribute(),
        ]));
    }

    /** 互動最低送出間隔，毫秒。負數、非數字一律視為 0（關閉） */
    public static function minDelayMilliseconds(): int
    {
        $seconds = config('linker.interaction.min_delay_seconds', 0.8);

        if (! is_numeric($seconds)) {
            return 0;
        }

        return max(0, (int) round((float) $seconds * 1000));
    }

    protected static function minDelayAttribute(): string
    {
        return 'data-linker-min-delay="'.self::minDelayMilliseconds().'"';
    }

    /** 一組綁定裡認得的 key。多打一個就是打錯字，開發期就該炸 */
    public const BINDING_KEYS = ['on', 'call', 'args', 'value', 'extra', 'debounce', 'prevent', 'confirm'];

    /** confirm 裡認得的 key */
    public const CONFIRM_KEYS = ['message', 'title', 'label', 'target', 'danger'];

    /**
     * 一個元素掛多組觸發。
     *
     *   <input name="keyword" @linkerBind([
     *       ['on' => 'input', 'call' => 'preview', 'debounce' => 300, 'args' => 'keyword'],
     *       ['on' => 'blur',  'call' => 'commit',  'args' => 'form'],
     *   ])>
     *
     * 產出 data-linker-bind='[…]'，前端照順序綁。
     *
     * 走 PHP 產生器而不是讓人手寫 JSON，理由與動作表相同：**打錯字要在
     * 開發期就擋掉**。事件名、方法名、debounce 型別、認不得的 key 在這裡
     * 全部丟例外；手寫 JSON 的話，錯字的症狀是「按了沒反應」。
     *
     * 單組觸發繼續用純量屬性（data-linker-call="…"），不需要為它包一層陣列。
     */
    public static function bind(array $bindings): HtmlString
    {
        return new HtmlString('data-linker-bind="'.e(self::bindingValue($bindings)).'"');
    }

    /**
     * 給 Blade component bound attribute 使用：只回傳屬性值，讓元件自己的
     * ComponentAttributeBag 負責輸出 data-linker-bind。
     */
    public static function bindingValue(array $bindings): string
    {
        if ($bindings === []) {
            throw new InvalidArgumentException('@linkerBind 需要至少一組綁定');
        }

        $seen = [];
        $out = [];

        foreach (array_values($bindings) as $index => $binding) {
            if (! is_array($binding)) {
                throw new InvalidArgumentException("@linkerBind 第 {$index} 組要是陣列");
            }

            $unknown = array_diff(array_keys($binding), self::BINDING_KEYS);

            if ($unknown !== []) {
                throw new InvalidArgumentException(
                    "@linkerBind 第 {$index} 組有認不得的 key：".implode(', ', $unknown)
                    .'（可用：'.implode(', ', self::BINDING_KEYS).'）'
                );
            }

            $one = self::binding($binding, $index);

            /*
             * 同事件同方法重複：前端的 slot 表會安靜略過第二組，
             * 所以在這裡擋下來 —— 安靜的行為差異最難查。
             */
            $key = ($one['on'] ?? '').'·'.$one['call'];

            if (isset($seen[$key])) {
                throw new InvalidArgumentException("@linkerBind 有重複的綁定：{$key}");
            }

            $seen[$key] = true;
            $out[] = $one;
        }

        return (string) json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** 單組綁定的規則檢查。回傳整理過的形狀（沒設的 key 不輸出，JSON 才不會胖） */
    protected static function binding(array $binding, int $index): array
    {
        $call = (string) ($binding['call'] ?? '');

        if (! preg_match('/^[a-zA-Z][a-zA-Z0-9]*$/', $call)) {
            throw new InvalidArgumentException("@linkerBind 第 {$index} 組的 call 不合法：{$call}");
        }

        $one = ['call' => $call];

        // on 省略時由前端決定（表單元素 change、其餘 click），這裡只驗格式。
        // 允許冒號與點：自訂事件（cg:rendered）也要能綁
        if (isset($binding['on'])) {
            $on = (string) $binding['on'];

            if (! preg_match('/^[a-zA-Z][a-zA-Z0-9:._-]*$/', $on)) {
                throw new InvalidArgumentException("@linkerBind 第 {$index} 組的 on 不合法：{$on}");
            }

            $one['on'] = $on;
        }

        // args：字串（'form' / 'a,b' / JSON）或陣列（具名清單 / 字面值）
        if (isset($binding['args'])) {
            if (! is_string($binding['args']) && ! is_array($binding['args'])) {
                throw new InvalidArgumentException("@linkerBind 第 {$index} 組的 args 要是字串或陣列");
            }

            $one['args'] = $binding['args'];
        }

        if (isset($binding['value'])) {
            $one['value'] = (string) $binding['value'];
        }

        if (isset($binding['extra'])) {
            if (! is_array($binding['extra'])) {
                throw new InvalidArgumentException("@linkerBind 第 {$index} 組的 extra 要是陣列");
            }

            $one['extra'] = $binding['extra'];
        }

        if (isset($binding['debounce'])) {
            if (! is_int($binding['debounce']) || $binding['debounce'] < 0) {
                throw new InvalidArgumentException("@linkerBind 第 {$index} 組的 debounce 要是非負整數");
            }

            $one['debounce'] = $binding['debounce'];
        }

        if (array_key_exists('prevent', $binding)) {
            if (! is_bool($binding['prevent'])) {
                throw new InvalidArgumentException("@linkerBind 第 {$index} 組的 prevent 要是布林");
            }

            $one['prevent'] = $binding['prevent'];
        }

        if (isset($binding['confirm'])) {
            $one['confirm'] = self::confirm($binding['confirm'], $index);
        }

        return $one;
    }

    protected static function confirm(mixed $confirm, int $index): array
    {
        if (is_string($confirm)) {
            return ['message' => $confirm];
        }

        if (! is_array($confirm)) {
            throw new InvalidArgumentException("@linkerBind 第 {$index} 組的 confirm 要是字串或陣列");
        }

        $unknown = array_diff(array_keys($confirm), self::CONFIRM_KEYS);

        if ($unknown !== []) {
            throw new InvalidArgumentException(
                "@linkerBind 第 {$index} 組的 confirm 有認不得的 key：".implode(', ', $unknown)
                .'（可用：'.implode(', ', self::CONFIRM_KEYS).'）'
            );
        }

        if (($confirm['message'] ?? '') === '') {
            throw new InvalidArgumentException("@linkerBind 第 {$index} 組的 confirm 需要 message");
        }

        return $confirm;
    }

    /**
     * dom.repeat 的第一頁資料，嵌在頁面裡讓前端一載入就填好，不用多一次往返：
     *
     *   Blade：@ linkerRefSeed('budget', $items)（實際寫法不含空格）
     *
     * JSON 放在 <script type="application/json"> 裡 —— 瀏覽器不執行它，前端用
     * JSON.parse 讀。HEX 旗標把 < > & ' " 轉成 \u003C 之類，資料裡就算有
     * </script> 也關不掉這個標籤。$items 是 null 時什麼都不輸出。
     *
     * @param  array<array-key, mixed>|null  $items  陣列，或 ['data' => [...], 'total' => …]
     */
    public static function refSeed(string $ref, ?array $items): HtmlString
    {
        if ($items === null) {
            return new HtmlString('');
        }

        $json = json_encode(
            $items,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );

        return new HtmlString(
            '<script type="application/json" data-linker-ref-seed="'.e($ref).'">'.$json.'</script>'
        );
    }
}
