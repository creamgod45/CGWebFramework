@php
    /**
     * OpenObserve RUM 設定注入點。
     *
     * 設定值走 config/rum.php，避免寫死進 JS bundle；
     * user 區塊只在 rum.identify_user 開啟且有登入者時才輸出。
     */
    $user = null;

    if (config('rum.identify_user') && ($authenticated = auth()->user()) !== null) {
        $user = array_filter([
            'id' => (string) $authenticated->getAuthIdentifier(),
            'name' => $authenticated->name ?? null,
            'email' => $authenticated->email ?? null,
        ], fn ($value): bool => $value !== null && $value !== '');
    }

    /**
     * site 留空時走 nginx 的同源反向代理（location /o2/rum/）：以當下 request 的
     * host 組出端點，使用者從哪個網域進來就送到哪裡，不會踩到 CORS，
     * 也不會有 https 頁面打 http 端點的 mixed content 問題。
     * 填了 RUM_SITE 才會直連 OpenObserve。
     */
    $configuredSite = config('rum.site');
    $usesSameOriginProxy = blank($configuredSite);

    $site = $usesSameOriginProxy
        ? request()->getHttpHost().rtrim((string) config('rum.proxy_path'), '/')
        : $configuredSite;

    $insecureHttp = $usesSameOriginProxy
        ? ! request()->isSecure()
        : config('rum.insecure_http');

    $tracingUrls = config('rum.allowed_tracing_urls');

    if ($tracingUrls === []) {
        $tracingUrls = [request()->getSchemeAndHttpHost()];
    }

    $rumConfig = [
        'clientToken' => config('rum.client_token'),
        'applicationId' => config('rum.application_id'),
        'site' => $site,
        'organizationIdentifier' => config('rum.organization_identifier'),
        'service' => config('rum.service'),
        'env' => config('rum.env'),
        'version' => config('rum.version'),
        'apiVersion' => config('rum.api_version'),
        'insecureHTTP' => $insecureHttp,
        'trackResources' => config('rum.track_resources'),
        'trackLongTasks' => config('rum.track_long_tasks'),
        'trackUserInteractions' => config('rum.track_user_interactions'),
        'defaultPrivacyLevel' => config('rum.privacy_level'),
        'sessionSampleRate' => config('rum.session_sample_rate'),
        'sessionReplaySampleRate' => config('rum.session_replay_sample_rate'),
        'forwardErrorsToLogs' => config('rum.forward_errors_to_logs'),
        'allowedTracingUrls' => $tracingUrls,
        'user' => $user,
    ];
@endphp

<script>
    window.__APP_RUM__ = @js($rumConfig);
</script>

@vite('resources/js/rum.js')
