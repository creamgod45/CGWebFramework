@php
    use App\Enums\NotifyType;
    use App\Support\Notify;

    /**
     * toast / callout 的唯一 markup 來源。三個入口都走這裡：
     *   1. @include('partials.notify.notification', ['payload' => Notify::callout(...)])
     *   2. NotifyController::renderCallSafely()（render-blade 模式）
     *   3. window.notify.*（JS 端會鏡像這份結構）
     *
     * 直接傳 payload，或傳 message + config 讓這裡自己建。
     */
    $payload = $payload ?? Notify::{$kind ?? 'toast'}($message ?? '', $config ?? null);

    $type = NotifyType::coerce($payload['type']);
    $actions = $payload['actions'] ?? [];
@endphp
<div class="cg-note cg-note--{{ $payload['kind'] }} cg-note--{{ $type->value }}"
     data-notify-id="{{ $payload['id'] }}"
     data-notify-kind="{{ $payload['kind'] }}"
     data-notify-timeout="{{ $payload['timeout'] }}"
     data-notify-delay="{{ $payload['delay'] ?? 0 }}"
     role="{{ $type === NotifyType::DANGER ? 'alert' : 'status' }}"
     aria-live="{{ $type === NotifyType::DANGER ? 'assertive' : 'polite' }}">

    <svg class="cg-note-icon" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
        <path d="{{ $type->iconPath() }}"/>
    </svg>

    <div class="cg-note-body">
        @if(filled($payload['title']))
            <p class="cg-note-title">{{ $payload['title'] }}</p>
        @endif

        <div class="cg-note-message">{{ $payload['message'] }}</div>

        @if($actions !== [])
            <div class="cg-note-actions">
                @foreach($actions as $action)
                    <button type="button"
                            class="cg-note-action is-{{ $action['style'] }}"
                            data-notify-action="{{ $action['key'] }}"
                            @if($action['destructive']) data-notify-destructive="1" @endif
                            @if($action['url']) data-notify-url="{{ $action['url'] }}" @endif
                            data-notify-method="{{ $action['method'] }}"
                            @if($action['event']) data-notify-event="{{ $action['event'] }}" @endif
                            @if($action['params'] !== []) data-notify-params="{{ json_encode($action['params'], JSON_UNESCAPED_UNICODE) }}" @endif
                    >{{ $action['label'] }}</button>
                @endforeach
            </div>
        @endif
    </div>

    @if($payload['dismissible'])
        <button type="button"
                class="cg-note-close"
                data-notify-action="dismiss"
                aria-label="{{ __('view.notify.actions.dismiss') }}">&times;</button>
    @endif
</div>
