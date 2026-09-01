<?php

return [

    /*
    |--------------------------------------------------------------------------
    | 元件實例的儲存位置
    |--------------------------------------------------------------------------
    |
    | 留空就用預設的 cache store（單機開發夠用）。設成 'linker' 會走
    | config/cache.php 裡那一組獨立的 store —— 好處是 `php artisan cache:clear`
    | 不會把正在進行的表單 / 精靈流程一起清掉。
    |
    | 多台機器一定要指向共用的 Redis：實例狀態在伺服器，不隨請求往返，
    | 所以下一個請求打到別台機器時必須讀得到同一份。
    |
    */

    'store' => env('LINKER_CACHE_STORE'),

    /*
    |--------------------------------------------------------------------------
    | Stateful 實例存活時間
    |--------------------------------------------------------------------------
    |
    | 使用中實例只在 renew_interval_seconds 到期後續約，避免每個操作都寫
    | Cache。續約後從當下重新計算 idle 時間，但永遠不超過首次建立後的
    | max_lifetime_minutes。
    |
     | LINKER_TTL_MINUTES 是舊設定，保留作 idle_minutes 的遷移 fallback。
     |
     | 每個 instance 的 read → dispatch → write 共用原子鎖。鎖的 lease 從
     | 真正取得鎖時開始，覆蓋目前一個完整的合法 idle 視窗，以及既有 record
     | 剩餘可操作時間（expires_at 與 absolute_expires_at 中較短者）兩者較長
     | 的時間，再加 safety。這可涵蓋等待期間續約、legacy metadata 補齊，及
     | 部署後縮短 lifetime 設定但舊 record 仍合法的情況。從取得鎖時計算，
     | lease = max(目前合法視窗, 既有 record 剩餘可操作時間) + safety；程序
     | 崩潰後，鎖的最長殘留時間也由這個公式限制。
     | lock_wait_seconds 到期時回傳 service，不執行方法。Stateful store 必須
     | 實作 Laravel LockProvider。
     |
     */

    'stateful' => [
        'idle_minutes' => (int) env('LINKER_STATEFUL_IDLE_MINUTES', env('LINKER_TTL_MINUTES', 30)),
        'renew_interval_seconds' => (int) env('LINKER_STATEFUL_RENEW_INTERVAL_SECONDS', 90),
        'max_lifetime_minutes' => (int) env('LINKER_STATEFUL_MAX_LIFETIME_MINUTES', 480),
        'lock_safety_seconds' => (int) env('LINKER_STATEFUL_LOCK_SAFETY_SECONDS', 60),
        'lock_wait_seconds' => (int) env('LINKER_STATEFUL_LOCK_WAIT_SECONDS', 3),
    ],

    /*
    |--------------------------------------------------------------------------
    | Stateless capability lifetime
    |--------------------------------------------------------------------------
    |
    | Stateless transport keeps no Linker record. Its signed URL uses a sliding
    | idle expiry, capped by an immutable absolute expiry carried in signature.
    |
    */

    'stateless' => [
        'idle_minutes' => (int) env('LINKER_STATELESS_IDLE_MINUTES', 30),
        'max_lifetime_minutes' => (int) env('LINKER_STATELESS_MAX_LIFETIME_MINUTES', 480),
    ],

    /*
    |--------------------------------------------------------------------------
    | 來源網址白名單
    |--------------------------------------------------------------------------
    |
    | 元件可以宣告「我只准從這幾頁被呼叫」（LinkerComponent::allowsRefererUrls）。
    |
    | 這**不是**授權機制，先講清楚它擋得住什麼、擋不住什麼：
    |
    |   擋得住 —— 別的網站把你的端點嵌進去用。瀏覽器不讓頁面偽造 Referer，
    |             所以跨來源的呼叫帶的一定是它自己的網址。
    |   擋不住 —— curl / Postman / 腳本。那些想寫什麼 Referer 就寫什麼。
    |
    | 也就是說它是**縮小暴露面**的東西（這支元件只服務這幾頁），不是身分驗證。
    | 真正的把關仍然是 #[Computable]、#[Authorize] 與 policy。
    |
    | referer          —— 總開關。關掉之後所有元件的白名單一律不檢查。
    |                     測試、除錯、或用非瀏覽器客戶端打 API 時關它。
    | require_referer  —— 連「沒有 Referer 標頭」都拒絕。預設 false，因為
    |                     Referrer-Policy: no-referrer、某些代理與隱私設定
    |                     都會讓標頭消失，開了會誤殺真實使用者。
    |
    | 元件沒有宣告白名單 = 不設限。要知道哪些元件還沒宣告，跑 linker:list。
    |
    */

    'strict' => [
        'referer' => (bool) env('LINKER_STRICT_REFERER', true),
        'require_referer' => (bool) env('LINKER_REQUIRE_REFERER', false),
    ],

];
