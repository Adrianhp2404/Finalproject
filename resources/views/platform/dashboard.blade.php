<x-app-layout>
    <x-slot name="title">Empresa</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2>Panel de empresa</h2>
            <a href="{{ route('platform.shops.create') }}" class="bp-btn">+ Nueva barbería</a>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @include('platform._mail-warning')
            @include('platform._wallet-status')

            @if ($requests->isNotEmpty())
                <section class="bp-panel p-5">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <h3 class="bp-h">Solicitudes desde la portada</h3>
                        <p class="text-sm text-chrome-500">{{ $requests->whereNull('handled_at')->count() }} sin atender</p>
                    </div>
                    <ul class="mt-4 divide-y divide-dashed divide-chrome-300">
                        @foreach ($requests as $r)
                            <li @class(['flex flex-wrap items-start justify-between gap-3 py-3', 'opacity-55' => $r->handled_at])>
                                <div class="min-w-0">
                                    <p class="font-semibold">{{ $r->shop_name }} <span class="font-normal text-chrome-500">· {{ $r->name }}@if ($r->city) · {{ $r->city }}@endif</span></p>
                                    <p class="text-sm">
                                        <a href="{{ $r->isEmail() ? 'mailto:'.$r->contact : 'tel:'.preg_replace('/[^\d+]/', '', $r->contact) }}" class="font-medium text-vinyl-600 underline">{{ $r->contact }}</a>
                                        <span class="text-chrome-500">· {{ $r->created_at->diffForHumans() }}</span>
                                    </p>
                                    @if ($r->message)<p class="mt-1 max-w-2xl text-sm text-chrome-600">{{ $r->message }}</p>@endif
                                </div>
                                <div class="flex shrink-0 items-center gap-2">
                                    @unless ($r->handled_at)
                                        <a href="{{ route('platform.shops.create', ['solicitud' => $r->id]) }}" class="bp-btn !px-3 !py-1.5 !text-xs">Dar de alta</a>
                                    @endunless
                                    <form method="POST" action="{{ route('platform.requests.handle', $r) }}">@csrf<button class="bp-btn-ghost !px-3 !py-1.5 !text-xs">{{ $r->handled_at ? 'Reabrir' : 'Marcar atendida' }}</button></form>
                                    <form method="POST" action="{{ route('platform.requests.destroy', $r) }}" data-confirm="¿Eliminar esta solicitud?">@csrf @method('DELETE')<button class="px-2 py-1.5 text-xs text-red-700 underline">Eliminar</button></form>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <div class="overflow-hidden bp-panel ">
                <table class="min-w-full divide-y divide-chrome-100 text-sm">
                    <thead class="bg-chrome-50 text-left text-chrome-500">
                        <tr>
                            <th class="px-4 py-2">Barbería</th>
                            <th class="px-4 py-2 hidden md:table-cell">Dueño</th>
                            <th class="px-4 py-2">Clientes</th>
                            <th class="px-4 py-2 hidden sm:table-cell">Sellos este mes</th>
                            <th class="px-4 py-2">Estado</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-chrome-100">
                        @forelse ($shops as $shop)
                            <tr class="hover:bg-chrome-50">
                                <td class="px-4 py-3">
                                    <a href="{{ route('platform.shops.show', $shop) }}" class="font-medium hover:underline">{{ $shop->name }}</a>
                                    <p class="text-xs text-chrome-500">/b/{{ $shop->slug }}</p>
                                </td>
                                <td class="px-4 py-3 hidden md:table-cell text-chrome-600">
                                    @foreach ($shop->users as $owner)
                                        {{ $owner->email }}@if ($owner->hasPendingInvitation()) <span class="text-xs text-amber-700">(sin activar)</span>@endif<br>
                                    @endforeach
                                </td>
                                <td class="px-4 py-3">{{ $shop->customers_count }}@if ($shop->hasCustomerLimit())<span @class(['text-chrome-500', '!text-red-700 font-semibold' => $shop->isFull($shop->customers_count)])> / {{ $shop->max_customers }}</span>@endif</td>
                                <td class="px-4 py-3 hidden sm:table-cell">{{ $shop->stamps_month }}</td>
                                <td class="px-4 py-3">
                                    @if ($shop->isSuspended())
                                        <span class="rounded-full bg-red-100 px-2 py-0.5 text-xs text-red-800">Suspendida</span>
                                    @else
                                        <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs text-emerald-800">Activa</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-4 py-10 text-center text-chrome-500">
                                Todavía no hay barberías. <a href="{{ route('platform.shops.create') }}" class="underline">Crea la primera</a>.
                            </td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
