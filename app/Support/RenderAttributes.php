<?php

namespace App\Support;

use App\Traits\CanRenderCallSafely;
use Illuminate\Support\HtmlString;

/**
 * CGEvent / renderBlade 的屬性產生器，供 Blade directive 使用。
 *
 * 輸出 HtmlString，值一律先 e()。屬性值常常來自使用者資料（客戶名稱等），
 * 沒逃逸就是 XSS。為什麼不用 ComponentAttributeBag 見 bag() 的註解。
 */
class RenderAttributes
{
    /**
     * 點擊觸發 render-blade。
     *
     *   <a href="..." @renderBlade(CustomerController::class, 'page', ['id' => $c->id])>
     *
     * 產出：
     *   data-cg-event="renderBlade"
     *   data-render-name="App\Http\Controllers\CustomerController"
     *   data-render-method="page"
     *   data-param-id="3"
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
    protected static function controller(string $controller): string
    {
        if (config('app.debug') && ! in_array(CanRenderCallSafely::class, class_uses_recursive($controller), true)) {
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
        return str_replace('_', '-', \Illuminate\Support\Str::kebab($key));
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
