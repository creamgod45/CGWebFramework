import { openobserveRum } from '@openobserve/browser-rum';
import { openobserveLogs } from '@openobserve/browser-logs';

/**
 * OpenObserve RUM bootstrap.
 *
 * 設定值由 Blade 端注入 window.__APP_RUM__（見 resources/views/observability/rum.blade.php），
 * 不寫死在 bundle 裡 —— 換環境、換 token、調取樣率都不需要重新 build。
 */
const config = window.__APP_RUM__;

if (config && config.clientToken) {
    const shared = {
        clientToken: config.clientToken,
        site: config.site,
        organizationIdentifier: config.organizationIdentifier,
        service: config.service,
        env: config.env,
        version: config.version,
        insecureHTTP: config.insecureHTTP,
        apiVersion: config.apiVersion,
    };

    openobserveRum.init({
        ...shared,
        applicationId: config.applicationId,
        trackResources: config.trackResources,
        trackLongTasks: config.trackLongTasks,
        trackUserInteractions: config.trackUserInteractions,
        defaultPrivacyLevel: config.defaultPrivacyLevel,
        allowedTracingUrls: (config.allowedTracingUrls || []).map((match) => ({
            match,
            propagatorTypes: ['tracecontext'],
        })),
        sessionSampleRate: config.sessionSampleRate,
        sessionReplaySampleRate: config.sessionReplaySampleRate,
    });

    openobserveLogs.init({
        ...shared,
        forwardErrorsToLogs: config.forwardErrorsToLogs,
    });

    if (config.user) {
        openobserveRum.setUser(config.user);
    }

    if (config.sessionReplaySampleRate > 0) {
        openobserveRum.startSessionReplayRecording();
    }
}
