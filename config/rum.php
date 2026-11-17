<?php

declare(strict_types=1);

/**
 * OpenObserve Real User Monitoring（前端瀏覽器端監測）。
 *
 * 與後端的 OpenTelemetry（config/opentelemetry.php）是兩條獨立管線：
 * 後端走 OTLP，前端走 OpenObserve 自家的 RUM ingest API。
 * 兩者靠 allowed_tracing_urls 注入的 traceparent header 串成同一條 trace。
 */
return [
    /**
     * 總開關。關閉時不會輸出任何前端腳本。
     */
    'enabled' => filter_var(env('RUM_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    /**
     * RUM client token。設計上就會送到瀏覽器端，只能寫入 RUM 事件，
     * 無法讀取資料。可從 OpenObserve 的 RUM 設定頁隨時輪替。
     */
    'client_token' => env('RUM_CLIENT_TOKEN'),

    /**
     * OpenObserve 站台位置（host:port[/path]，不含 scheme）。
     *
     * 預設留空 —— 留空時由 Blade 端以「目前這個 request 的 host + proxy_path」
     * 動態組出來，走 nginx 的同源反向代理。
     *
     * 這是唯一能同時避開兩個瀏覽器限制的做法：
     * 1. CORS：OpenObserve 不回 Access-Control-Allow-Origin，跨源直連一律被擋
     * 2. Mixed content：https 頁面不准對 http 端點發 request
     *
     * 只有在 OpenObserve 自己有對外網域與憑證時，才需要填死這一項。
     */
    'site' => env('RUM_SITE'),

    /**
     * 同源代理的路徑前綴，需與 nginx 的 location 一致。
     * 見 web_gw/conf.d/app_filament-test-case.conf 的 location /o2/rum/。
     */
    'proxy_path' => env('RUM_PROXY_PATH', '/o2'),

    /**
     * OpenObserve 走 http（非 https）時必須為 true。
     * site 留空走同源代理時，此值由當下 request 的 scheme 決定，這裡不會被使用。
     */
    'insecure_http' => filter_var(env('RUM_INSECURE_HTTP', false), FILTER_VALIDATE_BOOLEAN),

    'organization_identifier' => env('RUM_ORGANIZATION', 'default'),
    'application_id' => env('RUM_APPLICATION_ID', 'cgwebframework'),
    'service' => env('RUM_SERVICE', 'cgwebframework-web'),
    'env' => env('RUM_ENV', env('APP_ENV', 'local')),
    'version' => env('RUM_VERSION', '0.0.1'),
    'api_version' => env('RUM_API_VERSION', 'v1'),

    /**
     * 取樣率（百分比）。
     */
    'session_sample_rate' => (int) env('RUM_SESSION_SAMPLE_RATE', 100),

    /**
     * 工作階段重播取樣率（百分比）。
     *
     * 重播會錄下畫面內容，畫面上有用戶資料時務必評估後再開；
     * 要開請一併確認 privacy_level 的遮蔽等級。
     */
    'session_replay_sample_rate' => (int) env('RUM_SESSION_REPLAY_SAMPLE_RATE', 0),

    /**
     * 重播的隱私等級。
     *
     * - 'mask'            全部文字遮蔽，最安全
     * - 'mask-user-input' 只遮輸入欄位（預設）
     * - 'allow'           完全不遮，畫面上的個資會原樣錄進去
     */
    'privacy_level' => env('RUM_PRIVACY_LEVEL', 'mask-user-input'),

    /**
     * 是否送出登入者身分（id / 名稱 / email）供工作階段搜尋。
     */
    'identify_user' => filter_var(env('RUM_IDENTIFY_USER', true), FILTER_VALIDATE_BOOLEAN),

    'track_resources' => filter_var(env('RUM_TRACK_RESOURCES', true), FILTER_VALIDATE_BOOLEAN),
    'track_long_tasks' => filter_var(env('RUM_TRACK_LONG_TASKS', true), FILTER_VALIDATE_BOOLEAN),
    'track_user_interactions' => filter_var(env('RUM_TRACK_USER_INTERACTIONS', true), FILTER_VALIDATE_BOOLEAN),

    /**
     * 把瀏覽器 console error 轉成 log 送出。
     */
    'forward_errors_to_logs' => filter_var(env('RUM_FORWARD_ERRORS_TO_LOGS', true), FILTER_VALIDATE_BOOLEAN),

    /**
     * 對這些網址注入 tracing header，讓前端 trace 與後端 trace 串起來。
     *
     * propagatorTypes 用 tracecontext（W3C traceparent），對應
     * config/opentelemetry.php 的 propagators 設定。
     * 預設只涵蓋自己的網域，避免把 traceparent 送到第三方。
     */
    'allowed_tracing_urls' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('RUM_ALLOWED_TRACING_URLS', ''))
    ))),
];
