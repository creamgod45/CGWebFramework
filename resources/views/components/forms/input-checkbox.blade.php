@php
    $id = $attributes->get('id') ?? 'cb-'.Str::random(8);
    $name = $attributes->get('name');
    // 一定要明寫 value：預設值是 "on"，過不了 boolean 驗證規則
    $value = $attributes->get('value', 1);
    $checked = $attributes->has('checked')
        ? $attributes->boolean('checked')
        : (bool) old($name, false);
    $input = $attributes->except(['label', 'checked', 'value'])->merge(['id' => $id]);
@endphp
<div class="form-input-grid">
    <label for="{{ $id }}">{{ $slot ?? $attributes->string('label') }}</label>
    <div class="form-input-checkbox">
        {{-- 沒勾時瀏覽器不會送出該欄位，補一個 0 讓 old() 與後端都拿得到值 --}}
        @if($name)
            <input type="hidden" name="{{ $name }}" value="0">
        @endif
        <input type="checkbox" value="{{ $value }}" @checked($checked) {{ $input }}>
    </div>
</div>
