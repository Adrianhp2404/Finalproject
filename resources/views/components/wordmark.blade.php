@props(['size' => 'md'])
{{-- Placa de fábrica de BarberPass: cromo con dos tornillos, como la del sillón. --}}
<span {{ $attributes->merge(['class' => 'bp-wordmark '.($size === 'sm' ? 'bp-wordmark--sm' : '')]) }}>
    <span class="bp-wordmark__screw" aria-hidden="true"></span>
    BarberPass
    <span class="bp-wordmark__screw" aria-hidden="true"></span>
</span>
