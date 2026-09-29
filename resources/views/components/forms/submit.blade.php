@use(App\Enums\FormSubmitType)
@php
    $v = '';
    if($attributes->get('type') instanceof FormSubmitType) {
        $v = $attributes->get('type')->value;
    } else {
        $v = $attributes->get('type') ?? '';
    }
    $type = FormSubmitType::tryFrom($v);
    $event = $attributes->get('event');
    $label = filled(trim($slot->toHtml()))
        ? $slot
        : ($attributes->get('label') ?? __('view.components.login.button'));

    // fit-link / full-link 渲染成 <a>，其餘是 <button>
    $isLink = $type !== null && str_contains($type->value, 'link');

    // submit 屬性：走瀏覽器原生表單送出，不接 CGEvent（檔案上傳等場合用）
    $isSubmit = $attributes->boolean('submit');

    // 屬性一律走 ComponentAttributeBag，不要自己拼字串：
    // {{ }} 會把引號逃逸成 &#039;，屬性值會多帶引號進去
    $tag = $attributes
        ->except(['type', 'event', 'label', 'submit'])
        ->merge(array_filter([
            'class' => 'form-input-button '.($type?->value ?? ''),
            'data-cg-event' => $event,
        ]));
@endphp
@if($type)
    @if($isLink)
        <a {{ $tag->merge(['href' => '#']) }}>{{ $label }}</a>
    @else
        <button type="{{ $isSubmit ? 'submit' : 'button' }}" {{ $tag }}>{{ $label }}</button>
    @endif
@endif
