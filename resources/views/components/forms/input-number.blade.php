<div class="form-input-grid">
    <label>{{ $slot ?? $attributes->string('label') }}</label>
    <input type="number" {{ $attributes->except('label')->merge() }}>
</div>