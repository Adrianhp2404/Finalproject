{{-- Barra inferior tipo app: solo cuando el panel se abre como app instalada (display-mode: standalone). --}}
@if (Auth::user()->barbershop_id)
    @php
        $tabs = [
            ['admin.scanner', 'Sellar', 'scan', 'admin.scanner'],
            ['admin.customers.index', 'Clientes', 'users', 'admin.customers.*'],
            ['admin.dashboard', 'Inicio', 'home', 'admin.dashboard'],
        ];
        if (Auth::user()->barbershop?->bookingEnabled()) {
            $tabs[] = ['admin.agenda.index', 'Agenda', 'clock', 'admin.agenda.*'];
        }
        if (Auth::user()->isOwner()) {
            $tabs[] = ['admin.staff.index', 'Equipo', 'key', 'admin.staff.*'];
        }
    @endphp
    <nav class="bp-app-tabbar" aria-label="Navegación de la app">
        @foreach ($tabs as [$route, $label, $icon, $pattern])
            <a href="{{ route($route) }}" @class(['bp-app-tab', 'is-active' => request()->routeIs($pattern)]) @if (request()->routeIs($pattern)) aria-current="page" @endif>
                <x-icon :name="$icon" class="h-6 w-6" />
                <span>{{ $label }}</span>
            </a>
        @endforeach
    </nav>
@endif
