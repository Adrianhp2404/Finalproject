@php
    $links = [
        ['admin.dashboard', 'Panel', 'admin.dashboard'],
        ['admin.scanner', 'Escáner', 'admin.scanner'],
        ['admin.customers.index', 'Clientes', 'admin.customers.*'],
    ];
    $bookingOn = Auth::user()->barbershop?->bookingEnabled();
    if ($bookingOn) {
        $links[] = ['admin.agenda.index', 'Agenda', 'admin.agenda.*'];
    }
    if (Auth::user()->isOwner()) {
        if ($bookingOn) {
            $links[] = ['admin.booking.settings', 'Reservas', 'admin.booking.*'];
        }
        $links[] = ['admin.branding.edit', 'Diseño', 'admin.branding.*'];
        $links[] = ['admin.promos.create', 'Promos', 'admin.promos.*'];
        $links[] = ['admin.staff.index', 'Equipo', 'admin.staff.*'];
    }
@endphp
@if (Auth::user()->isPlatformAdmin())
    <x-dynamic-component :component="$component" :href="route('platform.dashboard')" :active="request()->routeIs('platform.dashboard', 'platform.shops.*')">Empresa</x-dynamic-component>
    <x-dynamic-component :component="$component" :href="route('platform.wallet.edit')" :active="request()->routeIs('platform.wallet.*')">Wallets</x-dynamic-component>
    <x-dynamic-component :component="$component" :href="route('platform.mail.edit')" :active="request()->routeIs('platform.mail.*')">Correo</x-dynamic-component>
@endif
@if (Auth::user()->barbershop_id)
    @foreach ($links as [$route, $label, $pattern])
        <x-dynamic-component :component="$component" :href="route($route)" :active="request()->routeIs($pattern)">
            {{ $label }}
        </x-dynamic-component>
    @endforeach
@endif
