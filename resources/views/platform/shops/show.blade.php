<x-app-layout>
    <x-slot name="title">{{ $shop->name }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2>{{ $shop->name }}
                @if ($shop->isSuspended())<span class="ml-2 rounded-full bg-red-100 px-2 py-0.5 text-xs text-red-800">Suspendida</span>@endif
            </h2>
            <a href="{{ route('platform.dashboard') }}" class="text-sm underline">← Barberías</a>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 grid gap-6 lg:grid-cols-2">

            <section class="bp-panel p-5  lg:col-span-2">
                <h3 class="bp-h">Acceso del dueño al panel</h3>
                <p class="mt-1 text-sm text-chrome-600">Envía este enlace al dueño. Con él elige su contraseña y entra a gestionar su barbería. Caduca en {{ \App\Support\Invitations::DAYS }} días y solo sirve una vez.</p>
                <ul class="mt-4 space-y-4">
                    @foreach ($owners as $owner)
                        <li class="rounded-lg border border-chrome-200 p-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm"><span class="font-medium">{{ $owner->name }}</span> · {{ $owner->email }}</p>
                                @if ($owner->hasPendingInvitation())
                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-800">Pendiente de activar</span>
                                @else
                                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs text-emerald-800">Activo</span>
                                @endif
                            </div>
                            @if ($owner->hasPendingInvitation())
                                @php $link = \App\Support\Invitations::url($owner); @endphp
                                <div class="mt-2 flex flex-wrap gap-2">
                                    <input readonly value="{{ $link }}" class="min-w-0 flex-1 rounded-md border-chrome-300 bg-chrome-50 text-xs" data-copy-source>
                                    <button type="button" data-copy class="rounded-md bg-vinyl-600 hover:bg-vinyl-700 px-3 py-1.5 text-xs font-semibold text-white">Copiar</button>
                                    <a href="{{ \App\Support\Invitations::mailto($owner, $shop->name) }}" class="rounded-md bg-white px-3 py-1.5 text-xs font-semibold ring-1 ring-chrome-300">Enviar por email</a>
                                </div>
                            @else
                                <form method="POST" action="{{ route('platform.shops.reinvite', [$shop, $owner]) }}" class="mt-2" data-confirm="Se anulará su contraseña actual y se generará un enlace nuevo. ¿Continuar?">
                                    @csrf
                                    <button class="text-xs underline">Generar nuevo enlace (si olvidó la contraseña)</button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <details class="mt-4 text-sm">
                    <summary class="cursor-pointer text-pedal">Añadir otro dueño</summary>
                    <form method="POST" action="{{ route('platform.shops.owners.store', $shop) }}" class="mt-3 grid gap-3 sm:grid-cols-[1fr_1fr_auto]">
                        @csrf
                        <x-text-input name="owner_name" placeholder="Nombre" required maxlength="80" autocomplete="off" pattern="[\p{L}\p{M}][\p{L}\p{M}\s'’.\-]*" title="Solo letras, espacios, apóstrofos y guiones" />
                        <x-text-input name="owner_email" type="email" placeholder="Email" required maxlength="254" inputmode="email" autocomplete="off" autocapitalize="none" />
                        <x-primary-button>Añadir</x-primary-button>
                    </form>
                    <x-input-error :messages="$errors->get('owner_email')" class="mt-1" />
                </details>
            </section>

            <section class="bp-panel p-5 ">
                <h3 class="bp-h">Captación de clientes</h3>
                <p class="mt-1 text-sm text-chrome-600">QR para imprimir en el local:</p>
                <canvas data-qr="{{ route('onboarding.show', $shop) }}" class="mx-auto mt-3 h-40 w-40"></canvas>
                <p class="mt-2 break-all text-center text-xs text-chrome-500">{{ route('onboarding.show', $shop) }}</p>
                <div class="text-center"><button type="button" data-qr-download="{{ route('onboarding.show', $shop) }}" data-qr-filename="qr-{{ $shop->slug }}.png" class="bp-btn-ghost mt-3 !px-3 !py-1.5 !text-xs"><x-icon name="arrow" class="h-4 w-4 rotate-90" /> Descargar QR para imprimir</button></div>
                <dl class="mt-4 grid grid-cols-3 gap-2 text-center text-sm">
                    <div class="rounded-lg bg-chrome-50 p-2"><dt class="text-xs text-chrome-500">Clientes</dt><dd class="font-semibold">{{ $shop->customers_count }} / {{ $shop->hasCustomerLimit() ? $shop->max_customers : 'sin límite' }}</dd></div>
                    <div class="rounded-lg bg-chrome-50 p-2"><dt class="text-xs text-chrome-500">Tarjetas</dt><dd class="font-semibold">{{ $shop->passes_count }}</dd></div>
                    <div class="rounded-lg bg-chrome-50 p-2"><dt class="text-xs text-chrome-500">Equipo</dt><dd class="font-semibold">{{ $shop->users_count }}</dd></div>
                </dl>
            </section>

            <section class="bp-panel p-5  space-y-4">
                <h3 class="bp-h">Datos</h3>
                <form method="POST" action="{{ route('platform.shops.update', $shop) }}" class="space-y-3">
                    @csrf @method('PUT')
                    <div>
                        <x-input-label for="name" value="Nombre" />
                        <x-text-input id="name" name="name" class="mt-1 block w-full" :value="old('name', $shop->name)" required maxlength="80" />
                        <x-input-error :messages="$errors->get('name')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="slug" value="Identificador (/b/…)" />
                        <x-text-input id="slug" name="slug" class="mt-1 block w-full" :value="old('slug', $shop->slug)" required minlength="3" maxlength="60" pattern="[a-z0-9]+(-[a-z0-9]+)*" title="Minúsculas, números y guiones" autocapitalize="none" />
                        <x-input-error :messages="$errors->get('slug')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="max_customers" value="Máximo de clientes" />
                        <x-text-input id="max_customers" name="max_customers" type="number" min="0" max="1000000" step="1" inputmode="numeric" class="mt-1 block w-40" :value="old('max_customers', $shop->max_customers)" required />
                        <p class="mt-1 text-xs text-chrome-500">0 = sin límite. Si bajas el límite por debajo de los clientes actuales no se borra ninguno: solo deja de admitir altas nuevas.</p>
                        <x-input-error :messages="$errors->get('max_customers')" class="mt-1" />
                    </div>
                    <x-primary-button>Guardar</x-primary-button>
                </form>
                <form method="POST" action="{{ route('platform.shops.booking', $shop) }}" class="border-t border-chrome-100 pt-4 space-y-2">
                    @csrf
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" name="booking_enabled" value="1" @checked($shop->booking_enabled) class="mt-0.5 rounded border-chrome-300 text-vinyl-700 focus:ring-vinyl-500">
                        <span><strong>Reservas de citas</strong><br><span class="text-chrome-500">Activa la agenda y la página de reservas para esta barbería. Desactivadas, todo queda oculto (404).</span></span>
                    </label>
                    <x-primary-button>Guardar reservas</x-primary-button>
                </form>
                <form method="POST" action="{{ route('platform.shops.wallet-refresh', $shop) }}" class="border-t border-chrome-100 pt-4">
                    @csrf
                    <button class="rounded-lg border border-chrome-300 px-4 py-2 text-sm font-semibold text-chrome-800 hover:bg-chrome-50">Actualizar tarjetas en Wallet</button>
                    <p class="mt-1 text-xs text-chrome-500">Reenvía todas las tarjetas de los clientes (útil tras activar o cambiar las reservas). Pueden tardar unos minutos en verse en los móviles.</p>
                </form>
<form method="POST" action="{{ route('platform.shops.suspension', $shop) }}" class="border-t border-chrome-100 pt-4"
                      data-confirm="{{ $shop->isSuspended() ? '¿Reactivar la barbería?' : '¿Suspender? Se bloquea su panel y el alta de clientes (las tarjetas siguen visibles).' }}">
                    @csrf
                    <button @class(['rounded-lg px-4 py-2 text-sm font-semibold text-white', 'bg-emerald-600' => $shop->isSuspended(), 'bg-red-600' => ! $shop->isSuspended()])>
                        {{ $shop->isSuspended() ? 'Reactivar barbería' : 'Suspender barbería' }}
                    </button>
                </form>
            </section>

            <section class="bp-panel p-5 ring-1 ring-red-200">
                <h3 class="bp-h text-red-800">Eliminar barbería</h3>
                <p class="mt-1 text-sm text-chrome-600">Borra para siempre {{ $shop->name }} con <strong>todos</strong> sus clientes, tarjetas, historial y las cuentas de su equipo. Si solo quieres pausarla, usa «Suspender». No se puede deshacer.</p>
                <form method="POST" action="{{ route('platform.shops.destroy', $shop) }}" class="mt-3 flex flex-wrap items-end gap-3"
                      data-confirm="¿Eliminar definitivamente «{{ $shop->name }}» y todos sus datos?">
                    @csrf @method('DELETE')
                    <div>
                        <x-input-label for="confirm" value="Escribe {{ $shop->slug }} para confirmar" />
                        <x-text-input id="confirm" name="confirm" class="mt-1 block" autocomplete="off" required />
                        <x-input-error :messages="$errors->get('confirm')" class="mt-1" />
                    </div>
                    <x-danger-button>Eliminar barbería</x-danger-button>
                </form>
            </section>
        </div>
    </div>
</x-app-layout>
