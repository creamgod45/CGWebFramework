<div class="form-input-grid">
    <label>{{ ($slot->isNotEmpty()) ? $slot : $attributes->string('label') }}</label>
    <input type="file" {{ $attributes->except('label')->merge() }}>
</div>