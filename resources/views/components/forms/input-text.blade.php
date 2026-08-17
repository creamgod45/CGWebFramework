<div class="form-input-grid">
    <label>{{ $slot ?? $attributes->string('label') }}</label>
    <input type="text" {{ $attributes->except('label')->merge() }}>
</div>