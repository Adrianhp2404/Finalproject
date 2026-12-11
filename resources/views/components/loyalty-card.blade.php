@props(['shop', 'pass' => null, 'customerName' => null, 'highlightLast' => false])
@php
    $n = $shop->stamps_required;
    $stamps = $pass?->stamps ?? 0;
    $cols = $n <= 6 ? $n : (int) ceil($n / 2);
@endphp
<div {{ $attributes->merge(['class' => 'bp-card']) }}
     style="--bp-bg: {{ $shop->bg_color }}; --bp-fg: {{ $shop->fg_color }}; --bp-accent: {{ $shop->accent_color }};">
    <div class="bp-card__head">
        @if ($shop->logo_path)
            <img class="bp-card__logo" src="{{ route('brand.logo', ['barbershop' => $shop, 'v' => $shop->updated_at?->timestamp]) }}" alt="{{ $shop->name }}">
        @else
            <span class="bp-card__name">{{ $shop->name }}</span>
        @endif
        <div class="bp-card__count">
            <span class="bp-label">Sellos</span>
            <strong data-card-count>{{ $stamps }}/{{ $n }}</strong>
        </div>
    </div>

    <div class="bp-card__strip" style="grid-template-columns: repeat({{ $cols }}, minmax(0, 1fr));" data-card-slots>
        @for ($i = 0; $i < $n; $i++)
            @php $reward = $i === $n - 1; @endphp
            <span @class([
                'bp-slot',
                'bp-slot--reward' => $reward,
                'bp-slot--on' => $i < $stamps,
                'bp-slot--new' => $highlightLast && $i === $stamps - 1,
            ]) style="--i: {{ $i }}" aria-label="{{ $i < $stamps ? 'Sello conseguido' : ($reward ? 'Premio' : 'Sello pendiente') }}">
                <x-stamp-icon :type="$reward ? 'star' : 'scissors'" />
            </span>
        @endfor
    </div>

    <div class="bp-progress" aria-hidden="true"><span style="--p: {{ $n > 0 ? round(min($stamps, $n) / $n, 3) : 0 }}"></span></div>

    <div class="bp-card__foot">
        <div>
            <span class="bp-label">Cliente</span>
            <p>{{ $customerName ?? $pass?->customer?->name ?? 'Tu nombre' }}</p>
        </div>
        <div>
            <span class="bp-label">Premio</span>
            <p>{{ $shop->reward_text }}</p>
        </div>
    </div>
    {{ $slot }}
</div>
