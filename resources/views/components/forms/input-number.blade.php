<div class="form-input-grid">
    <label>{{ ($slot->isNotEmpty()) ? $slot : $attributes->string('label') }}</label>
    <input type="number" {{ $attributes->except('label')->merge() }}>
</div>