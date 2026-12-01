<?php

namespace Cg\ComponentFramework\Http\Controllers;

use Cg\ComponentFramework\Http\Requests\RenderBladeRequest;
use Cg\ComponentFramework\Support\HtmlMinifier;
use Cg\ComponentFramework\Support\MenuContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;

/**
 * 依需求即時渲染 Blade 片段。
 *
 * 兩道關卡：
 *   1. name 必須是用了 CanRenderCallSafely 的 Controller（ViewControllerCallableRule）
 *      — 白名單是「能力」而不是路徑，杜絕任意 view 渲染
 *   2. key 是存在 session 的一次性 token（ValidatorRenderBladeCSRF）
 *      — 獨立於 Laravel CSRF，用完即棄
 *
 * token 為什麼是「池」而不是單一值：
 *
 * 原本 session 裡放一個字串，每次回應就換掉。這在兩種情況下必定失敗 ——
 *
 *   1. 併發：兩個 renderBlade 同時發出，都讀到同一份 meta token。第一個
 *      回來就把它換掉，第二個帶著舊值到達，驗證失敗。renderBladeAuto 用
 *      Promise.all 併發送出，頁面上有兩個自動容器就會踩到；一個容器載入
 *      途中去點編輯也會。
 *
 *   2. 多分頁：兩個分頁共用同一個 session。A 分頁渲染一次就把 token 換了，
 *      B 分頁手上的值永遠對不上，之後完全不能用。
 *
 * 改成保留最近 POOL 個 token：每次頁面渲染發一個新的，每次請求消耗一個。
 * 「一次性」的語意完整保留 —— 同一個 token 用第二次照樣失敗，
 * 只是不再因為「別人用過」而失效。
 */
class RenderBladeController extends Controller
{
    /**
     * 同時有效的 token 數。
     *
     * 每次完整頁面渲染會發一個，超出就淘汰最舊的。太小會讓「開很久沒動的
     * 分頁」失效；太大則 session 變肥（一個 token 64 bytes，16 個約 1KB）。
     */
    protected const POOL = 16;

    /** session 欄位名 */
    public static function key(): string
    {
        return Session::getName().'_render_before';
    }

    /**
     * 頁面渲染前呼叫（layout 的 meta 標籤）。
     *
     * 每次都發新的、不共用 —— 兩個分頁各自拿到自己的 token，
     * 誰先用都不會把對方弄壞。
     */
    public static function renderBefore(): string
    {
        return self::issue();
    }

    /** 發一個新 token 放進池子 */
    public static function issue(): string
    {
        $pool = self::pool();
        $pool[] = $value = Str::random(64);

        Session::put(self::key(), array_slice($pool, -self::POOL));

        return $value;
    }

    /** 只驗證、不消耗。給 validation rule 用 */
    public static function validateValue($value): bool
    {
        return is_string($value) && $value !== '' && self::find($value) !== null;
    }

    /**
     * 消耗一個 token；用過就從池子移除，這是「一次性」的實作點。
     *
     * false 代表池子裡找不到 —— 已經被用掉，或從來沒發過。
     */
    public static function consume(string $value): bool
    {
        $index = self::find($value);

        if ($index === null) {
            return false;
        }

        $pool = self::pool();
        unset($pool[$index]);

        Session::put(self::key(), array_values($pool));

        return true;
    }

    /** 定值比對，避免比對耗時洩漏 token 內容 */
    protected static function find(string $value): ?int
    {
        foreach (self::pool() as $index => $candidate) {
            if (hash_equals($candidate, $value)) {
                return $index;
            }
        }

        return null;
    }

    /**
     * 池子內容。
     *
     * 舊版存的是單一字串，升級後第一次讀會拿到 string，這裡一併吸收掉，
     * 那些 session 在下一次頁面渲染時會補發新 token。
     */
    protected static function pool(): array
    {
        $pool = Session::get(self::key());

        if (is_string($pool) && $pool !== '') {
            return [$pool];
        }

        return is_array($pool)
            ? array_values(array_filter($pool, fn ($value) => is_string($value) && $value !== ''))
            : [];
    }

    public function renderBlade(RenderBladeRequest $request): JsonResponse
    {
        $validated = $request->validated();

        // 驗證規則只確認 token 存在，實際消耗在這裡。
        // 同一個 token 送第二次會在這一步失敗（正常流程不會走到）
        abort_unless(self::consume($validated['key']), 419, 'render token already consumed');

        // 讓片段知道自己代表哪一頁。實際處理請求的路由是 renderBlade，
        // 不設的話選單的 isActive 一律算成 false
        MenuContext::fromUrl($validated['url'] ?? null);

        // 重畫的片段要停在原本那一頁，不能每次都退回第一頁
        $this->rebasePagination($validated['url'] ?? null, $validated['params'] ?? []);

        $controller = app($validated['name']);

        // 白名單規則已擋過一次；這裡再確認一次，避免換了 controller 卻沒有這個方法時直接 500
        abort_unless(is_object($controller) && method_exists($controller, 'renderCallSafely'), 404);

        $view = $controller->renderCallSafely(
            $validated['params'] ?? [],
            $validated['method'],
        );

        $html = $view->render();

        // 片段是 JSON 的一個欄位，不會經過 CompressHtmlResponse 中介層，
        // 所以在這裡自己壓一次
        if (config('app.minify_html')) {
            $html = HtmlMinifier::compress($html);
        }

        $payload = [
            'method' => $validated['method'],
            'name' => $validated['name'],
            'target' => $validated['target'] ?? null,
            // 發一個新的給前端接手，讓這個分頁手上永遠有一個沒用過的。
            // unchanged 也一樣要發 —— 這次呼叫照樣消耗掉一個 token，
            // 不補的話前端手上那個用過的下次直接 419
            'key' => self::issue(),
        ];

        $fingerprint = $this->fingerprint($html, $validated['method']);

        if ($fingerprint !== null) {
            $payload['fingerprint'] = $fingerprint;

            // 內容跟前端手上那份一樣：不送 html，前端也不會動 DOM
            if (hash_equals($fingerprint, (string) ($validated['fingerprint'] ?? ''))) {
                return response()->json($payload + ['unchanged' => true]);
            }
        }

        return response()->json($payload + ['html' => $html]);
    }

    /**
     * 片段指紋。null 代表這次不參與比對。
     *
     * 算在**最終要送出的字串**上 —— 壓縮之後，不是之前。算前面的話
     * 前端手上那份跟這裡算的是兩個不同的字串，永遠對不起來。
     *
     * 只給 components：toast 每次都要長出一個新節點，跳過就等於通知不見；
     * page 換掉整個 body 而且會推 history，跳過的語意不清楚，先不碰。
     * isolated 走 shadow root，同理留給之後再說。
     *
     * xxh128 不是密碼雜湊，這裡也不需要 —— 它比的是「有沒有變」，不是
     * 「有沒有被竄改」。客戶端控制整台瀏覽器，它送回來的指紋本來就不可信；
     * 最壞情況是使用者讓自己看到舊畫面。
     *
     * **含 @linker 的片段永遠不會 unchanged。** 那個 directive 每渲染一次
     * 就發一個新的 instance uuid，HTML 每次都不同。這不是 bug —— 掛載點
     * 本來就該放在不會被重畫的外層（partials.X.list），重畫的是內層的
     * results。哪天發現某個片段從來沒有命中過，先去看它是不是自己掛了
     * 一個 @linker。
     */
    protected function fingerprint(string $html, string $method): ?string
    {
        if ($method !== 'components' || ! config('app.render_blade_fingerprint', true)) {
            return null;
        }

        return hash('xxh128', $html);
    }

    /**
     * 這個片段要顯示第幾頁。
     *
     * paginator 的頁碼預設從 query string 讀，而重畫片段時當前請求是
     * POST /render-blade，沒有 query —— 不設的話每次重畫都退回第一頁。
     *
     * 只管**資料**（要撈第幾頁），不管連結長什麼樣：href 的基準網址是模板的事，
     * 在 components/pagination/render-blade.blade.php 用 withPath() 處理。
     * 兩件事分開，才不會有「controller 偷偷改全域 resolver」這種遠端作用。
     *
     * 來源順序：params.page（前端明講的）→ url 的 ?page=（重畫當下所在的頁）。
     */
    protected function rebasePagination(?string $url, array $params): void
    {
        parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $query);

        $page = (int) ($params['page'] ?? $query['page'] ?? 1);

        Paginator::currentPageResolver(fn () => max(1, $page));
    }
}
