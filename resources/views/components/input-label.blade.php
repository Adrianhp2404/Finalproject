@props(['value'])
<label {{ $attributes->merge(['class' => 'block text-sm font-semibold text-pedal']) }}>
    {{ $value ?? $slot }}
</label>
