<nav class="mb-6 flex flex-wrap gap-2 text-sm font-semibold" aria-label="Reservas">
    @foreach ([['settings', 'Ajustes', route('admin.booking.settings')], ['services', 'Servicios', route('admin.booking.services.index')], ['staff', 'Equipo', route('admin.booking.staff.index')]] as [$key, $label, $url])
        <a href="{{ $url }}" @class(['rounded-lg px-3 py-1.5', 'bg-pedal text-white' => $active === $key, 'bg-white ring-1 ring-black/10' => $active !== $key])>{{ $label }}</a>
    @endforeach
    <a href="{{ route('admin.agenda.index') }}" class="rounded-lg bg-white px-3 py-1.5 ring-1 ring-black/10">Agenda →</a>
</nav>
