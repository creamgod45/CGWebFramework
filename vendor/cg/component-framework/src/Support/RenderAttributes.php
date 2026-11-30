<?php

namespace Cg\ComponentFramework\Support;

use Cg\ComponentFramework\Traits\CanRenderCallSafely;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * CGEvent / renderBlade 的屬性產生器，供 Blade directive 使用。
 *
 * 輸出 HtmlString，值一律先 e()。屬性值常常來自使用者資料（客戶名稱等），
 * 沒逃逸就是 XSS。為什麼不用 ComponentAttributeBag 見 bag() 的註解。
 */
class RenderAttributes
{
    /** 前端 renderObject.js 認得的動作，順序無所謂 */
    public const ACTIONS = ['render', 'state:read', 'state:write'];

    /**
     * 授權邊界：一段 DOM 宣告成 render-blade 物件，裡面的觸發屬性才會生效。
     *
     *   <section @renderObject('customerPanel', ['render', 'state:write'])>
     *       <button @renderBlade(CustomerController::class)>重新載入</button>
     *       <input data-state-bind="keyword">
     *   </section>
     *
     * 產出：
     *   data-render-blade-object="customerPanel"
     *   data-render-allow="render state:write"
     *
     * 名稱同時是狀態的命名空間 —— 同一個片段渲染在兩個物件裡，狀態不會互相蓋。
     * 沒有這層的話，data-cg-event="renderBlade" 與 data-state-* 都會被前端拒絕。
     *
     * @param  array<int, string>  $allow  ACTIONS 的子集
     */
    public static function object(string $name, array $allow = ['render']): HtmlString
    {
        if ($name === '') {
            throw new \InvalidArgumentException('@renderObject 需要名稱（狀態命名空間用它）');
        }

        // 打錯字在這裡就炸，不必等使用者按下去才在 console 看到拒絕
        $unknown = array_diff($allow, self::ACTIONS);

        if ($unknown !== []) {
            throw new \InvalidArgumentException(
                '@renderObject 不認得的動作：'.implode(' ', $unknown)
                .'（可用：'.implode(' ', self::ACTIONS).'）'
            );
        }

        return self::bag([
            'data-render-blade-object' => $name,
            'data-render-allow' => implode(' ', $allow),
        ]);
    }

    /**
     * 點擊觸發 render-blade。
     *
     *   <a href="..." @renderBlade(CustomerController::class, 'page', ['id' => $c->id])>
     *
     * 產出：
     *   data-cg-event="renderBlade"
     *   data-render-name="Cg\ComponentFramework\Http\Controllers\CustomerController"
     *   data-render-method="page"
     *   data-param-id="3"
     *
     * 要放在允許 render 的 @renderObject 裡面，否則前端會拒絕。
     */
    public static function render(
        string $controller,
        string $method = 'components',
        array $params = [],
        ?string $target = null,
        array $extra = [],
    ): HtmlString {
        return self::bag(array_merge([
            'data-cg-event' => 'renderBlade',
            'data-render-name' => self::controller($controller),
            'data-render-method' => $method,
            'data-render-target' => $target,
        ], self::params($params), $extra));
    }

    /**
     * 頁面載入時自動渲染的容器。需要 id，renderBlade 靠選擇器決定插入位置。
     * 同樣要在允許 render 的 @renderObject 裡面。
     *
     *   <div id="detail" @renderAuto(CustomerController::class, 'components', ['id' => 3, 'mode' => 'detail'])>
     */
    public static function auto(
        string $controller,
        string $method = 'components',
        array $params = [],
        array $extra = [],
    ): HtmlString {
        return self::bag(array_merge([
            'data-render-auto' => true,
            'data-render-name' => self::controller($controller),
            'data-render-method' => $method,
        ], self::params($params), $extra));
    }

    /**
     * 伺服器端就地渲染，不發第二趟請求。
     *
     *   <div id="detail">@renderInline(CustomerController::class, ['id' => 3, 'mode' => 'detail'])</div>
     *
     * （範例寫在同一行：行首的 "@renderInline" 會被 PHPDoc 解析器當成標籤。）
     *
     * 與 renderAuto 的差別只在時機：controller 與 params 在渲染這一層
     * 就已經知道了，沒有理由讓瀏覽器先收到佔位符、再回頭問一次。
     * 省下的是一趟 RTT，不是位元組。
     *
     * 什麼時候還是該用 @renderAuto：內容很重而且不一定會被看到
     * （tab 切換、摺疊區塊），或需要顯示載入骨架。
     *
     * 走的是同一個 renderCallSafely()，所以 policy、abort 條件、
     * params 型別都與 render-blade 路徑完全一致 —— 兩條路不會漂移。
     */
    public static function inline(
        string $controller,
        array $params = [],
        string $method = 'components',
    ): HtmlString {
        // inline 不經過 ViewControllerCallableRule，所以白名單檢查
        // 不能只在 debug 開 —— 這是唯一的把關點
        $class = self::controller($controller, strict: true);

        // render-blade 的 params 只收字串（params.* 的驗證規則），
        // 這裡跟著轉型，兩條路徑拿到的型別才一樣
        $view = app($class)->renderCallSafely(
            array_map(fn ($value) => $value === null ? '' : (string) $value, $params),
            $method,
        );

        return new HtmlString($view->render());
    }

    /**
     * 綁一般的 CGEvent。
     *
     *   <button @cgEvent('customerSave')>
     *   <select @cgEvent('selectLanguage', ['on' => 'change'])>
     *   <button @cgEvent('customerDelete', ['url' => $url, 'name' => $c->name])>
     *
     * options 的 key 會變成 data-*，'on' 對應 data-cg-on，
     * 'params' 則展開成 data-param-*。
     */
    public static function on(string $event, array $options = []): HtmlString
    {
        $attributes = ['data-cg-event' => $event];

        if (isset($options['on'])) {
            $attributes['data-cg-on'] = $options['on'];
        }

        $attributes += self::params($options['params'] ?? []);

        foreach ($options as $key => $value) {
            if (in_array($key, ['on', 'params'], true)) {
                continue;
            }

            // notifyTarget → data-notify-target
            $attributes['data-'.self::kebab($key)] = $value;
        }

        return self::bag($attributes);
    }

    /* -------------------------------------------------------------- */

    /**
     * 開發期就擋下打錯的 controller。
     * 沒有 CanRenderCallSafely 的話 ViewControllerCallableRule 會在執行期回 422，
     * 那時只看得到一個模糊的「not supported yet.」，很難查。
     */
    protected static function controller(string $controller, bool $strict = false): string
    {
        // $strict：呼叫端沒有執行期的白名單保護（inline），一律要檢查
        if (($strict || config('app.debug')) && ! in_array(CanRenderCallSafely::class, class_uses_recursive($controller), true)) {
            throw new \InvalidArgumentException(
                $controller.' 不能被 render-blade 呼叫：缺少 '.CanRenderCallSafely::class
            );
        }

        return $controller;
    }

    /** ['id' => 3] → ['data-param-id' => 3] */
    protected static function params(array $params): array
    {
        $out = [];

        foreach ($params as $key => $value) {
            $out['data-param-'.self::kebab($key)] = $value;
        }

        return $out;
    }

    protected static function kebab(string $key): string
    {
        return str_replace('_', '-', Str::kebab($key));
    }

    /**
     * 自己組屬性字串，逃脫走 e()。
     *
     * 不要用 ComponentAttributeBag —— 它的 __toString() 是
     * str_replace('"', '\\"', $value)，那是 JS 風格的逃脫。
     * HTML parser 不認反斜線，遇到 " 就結束屬性，
     * 於是 a" onmouseover="alert(1) 會變成真的事件處理器。
     */
    protected static function bag(array $attributes): HtmlString
    {
        $html = [];

        foreach ($attributes as $key => $value) {
            if ($value === null || $value === false || $value === '') {
                continue;
            }

            // true 代表 boolean 屬性，輸出空字串值即可
            $html[] = $value === true
                ? e($key).'=""'
                : e($key).'="'.e((string) $value).'"';
        }

        return new HtmlString(implode(' ', $html));
    }
}
