@php
    $id = $attributes->get('id') ?? 'pw-'.Str::random(8);
    $maskable = $attributes->boolean('maskable');
    $input = $attributes->except(['label', 'maskable'])->merge(['id' => $id]);
@endphp
<div class="form-input-grid">
    <label for="{{ $id }}">{{ $slot ?? $attributes->string('label') }}</label>

    @if($maskable)
        <div class="form-input-mask">
            <input type="password" {{ $input }}>
            <button type="button"
                    class="form-input-mask-toggle"
                    data-cg-event="mask"
                    data-cg-target="{{ $id }}"
                    aria-controls="{{ $id }}"
                    aria-pressed="false"
                    aria-label="{{ __('view.components.password_show') }}"
                    title="{{ __('view.components.password_show') }}">
                {{-- 眼睛：目前遮蔽中，按下去會顯示 --}}
                <svg class="form-input-mask-icon is-hidden-state" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path d="M10 4c-4 0-7.3 2.6-9 6 1.7 3.4 5 6 9 6s7.3-2.6 9-6c-1.7-3.4-5-6-9-6Zm0 10a4 4 0 1 1 0-8 4 4 0 0 1 0 8Zm0-2a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z"/>
                </svg>
                {{-- 劃掉的眼睛：目前顯示中，按下去會遮蔽 --}}
                <svg class="form-input-mask-icon is-shown-state" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path d="M3.3 2.3a1 1 0 0 0-1.4 1.4l14 14a1 1 0 0 0 1.4-1.4l-2.2-2.2A11 11 0 0 0 19 10c-1.7-3.4-5-6-9-6a10 10 0 0 0-4.2.9L3.3 2.3Zm4 4L8.6 7.6a2 2 0 0 1 2.8 2.8l1.3 1.3a4 4 0 0 0-5.4-5.4ZM1 10c.7 1.5 1.8 2.8 3.1 3.8l1.5-1.5A7.8 7.8 0 0 1 3.3 10c.4-.7.9-1.3 1.5-1.9L3.4 6.7A11 11 0 0 0 1 10Zm9 6c.9 0 1.8-.1 2.6-.4l-1.6-1.6a4 4 0 0 1-4.6-4.6L4.8 7.8"/>
                </svg>
            </button>
        </div>
    @else
        <input type="password" {{ $input }}>
    @endif
</div>
