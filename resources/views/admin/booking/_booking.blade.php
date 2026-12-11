@php
    $labels = ['confirmed' => ['Confirmada', 'bg-emerald-50 text-emerald-800'], 'completed' => ['Realizada', 'bg-chrome-100 text-chrome-700'], 'no_show' => ['No vino', 'bg-amber-50 text-amber-800'], 'cancelled' => ['Cancelada', 'bg-vinyl-50 text-vinyl-800']];
    [$label, $cls] = $labels[$b->status] ?? [$b->status, 'bg-chrome-100'];
    $edge = ['confirmed' => 'border-emerald-500', 'completed' => 'border-chrome-300', 'no_show' => 'border-amber-500', 'cancelled' => 'border-vinyl-300'][$b->status] ?? 'border-chrome-200';
    $s = $b->localStart($shop);
    $pass = $b->customer?->pass;
@endphp
<li class="border-l-4 {{ $edge }} p-4 text-sm {{ $b->status === 'cancelled' ? 'opacity-60' : '' }}">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div class="min-w-0">
            <p class="font-semibold tabular-nums">
                @if ($showDate ?? false){{ $s->translatedFormat('D j M') }} · @endif{{ $s->format('H:i') }}–{{ $b->localEnd($shop)->format('H:i') }}
                <span class="ml-1 rounded px-1.5 py-0.5 text-xs font-medium {{ $cls }}">{{ $label }}</span>
            </p>
            <p>{{ $b->service_name }} · <span class="font-medium">{{ $b->customer_name }}</span>@if ($b->customer_phone) · <a href="tel:{{ $b->customer_phone }}" class="underline">{{ $b->customer_phone }}</a>@endif</p>
            @if ($showStaff ?? false)<p class="text-chrome-500">Con {{ $b->staff?->name ?? '—' }}</p>@endif
            @if ($b->notes)<p class="text-chrome-500">«{{ $b->notes }}»</p>@endif
            @if ($b->source === 'panel')<p class="text-xs text-chrome-500">Creada en el panel</p>@endif
        </div>
    </div>

    @if ($b->status === 'confirmed')
        <div class="mt-3 flex flex-wrap items-center gap-2">
            <form method="POST" action="{{ route('admin.agenda.complete', $b) }}">@csrf<button class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white">Realizada</button></form>
            <form method="POST" action="{{ route('admin.agenda.noshow', $b) }}" data-confirm="¿Marcar que el cliente no vino?">@csrf<button class="rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-semibold text-white">No vino</button></form>
            <form method="POST" action="{{ route('admin.agenda.cancel', $b) }}" data-confirm="¿Cancelar esta cita?">@csrf<button class="rounded-lg bg-vinyl-700 px-3 py-1.5 text-xs font-semibold text-white">Cancelar</button></form>
            <details class="w-full">
                <summary class="cursor-pointer text-xs font-semibold text-vinyl-700 underline">Mover a otra hora</summary>
                <form method="POST" action="{{ route('admin.agenda.move', $b) }}" class="mt-2 flex flex-wrap items-center gap-2">
                    @csrf
                    <input type="date" name="date" value="{{ $s->format('Y-m-d') }}" required class="bp-input">
                    <input type="time" name="time" value="{{ $s->format('H:i') }}" step="300" required class="bp-input">
                    @if ($canForce)<label class="flex items-center gap-1 text-xs"><input type="checkbox" name="force" value="1" class="rounded border-chrome-300"> Forzar hora</label>@endif
                    <button class="bp-btn-ghost !px-3 !py-1.5 !text-xs">Mover</button>
                </form>
            </details>
        </div>
    @elseif ($b->status === 'completed' && $pass)
        <div class="mt-3">
            @if (in_array('booking:'.$b->id, $stamped, true))
                <span class="text-xs font-semibold text-emerald-700">Tarjeta sellada ✓</span>
            @else
                <form method="POST" action="{{ route('admin.agenda.stamp', $b) }}">@csrf<button class="rounded-lg bg-pedal px-3 py-1.5 text-xs font-semibold text-white">Sellar tarjeta</button></form>
            @endif
        </div>
    @endif
</li>
