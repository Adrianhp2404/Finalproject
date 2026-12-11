<x-public-layout :shop="$shop" :title="'Tarjeta · ' . $shop->name" :manifest="route('card.manifest', $pass)">
    <div id="card-app" class="pb-stagger contents"
         data-token-url="{{ $owns ? route('card.token', $pass) : '' }}"
         data-version="{{ $pass->version }}"
         data-referral-url="{{ $pass->referralUrl() }}"
         data-shop-name="{{ $shop->name }}">

        @if (session('status'))
            <div class="bp-flash mb-4 rounded-xl bg-emerald-600 p-3 text-center text-sm font-medium text-white shadow" role="status">{{ session('status') }}</div>
        @endif

        @if ($isNew)
            <div class="bp-flash mb-4 rounded-xl bg-emerald-500/95 p-3 text-center text-sm font-medium text-white shadow">
                ¡Listo, {{ strtok($pass->customer->name, ' ') }}! Guarda tu tarjeta en el móvil.
            </div>
        @endif

        <x-loyalty-card :shop="$shop" :pass="$pass" class="mb-4" />

        @if ($pass->message)
            <div class="mb-4 rounded-xl bg-white p-3 text-sm shadow-sm">
                <span class="text-xs font-semibold uppercase tracking-wider text-stone-400">Mensaje de {{ $shop->name }}</span>
                <p class="mt-1" data-card-message>{{ $pass->message }}</p>
            </div>
        @endif

        <p class="mb-4 text-center text-sm font-medium text-stone-700" data-card-status>{{ $pass->statusText() }}</p>
        @if ($owns && ! $appleEnabled && ! $googleEnabled)
            <p class="mb-4 text-center text-xs text-stone-500">Apple Wallet y Google Wallet todavía no están disponibles en esta barbería. Mientras tanto, añade esta página a tu pantalla de inicio para tener la tarjeta siempre a mano.</p>
        @endif

        {{-- Botones Wallet según el sistema operativo detectado --}}
        <div class="space-y-3">
            @if (in_array($platform, ['ios', 'other']))
                @if ($appleEnabled)
                    <a href="{{ route('card.apple', $pass) }}" class="btn-wallet">
                        <svg viewBox="0 0 24 24" class="h-6 w-6" fill="currentColor" aria-hidden="true"><path d="M16.4 12.6c0-2.6 2.1-3.8 2.2-3.9-1.2-1.8-3.1-2-3.7-2-1.6-.2-3.1.9-3.9.9s-2-.9-3.4-.9c-1.7 0-3.3 1-4.2 2.6-1.8 3.1-.5 7.7 1.3 10.2.8 1.2 1.8 2.6 3.1 2.6 1.3-.1 1.7-.8 3.3-.8s2 .8 3.4.8 2.2-1.3 3-2.5c1-1.4 1.4-2.8 1.4-2.9 0 0-2.6-1-2.5-4.1zM13.9 4.9c.7-.9 1.2-2 1-3.2-1 0-2.3.7-3 1.6-.7.8-1.2 2-1.1 3.1 1.2.1 2.3-.6 3.1-1.5z"/></svg>
                        Añadir a Apple Wallet
                    </a>
                @endif
            @endif
            @if (in_array($platform, ['android', 'other']))
                @if ($googleEnabled)
                    <a href="{{ route('card.google', $pass) }}" class="btn-wallet">
                        <svg viewBox="0 0 24 24" class="h-6 w-6" aria-hidden="true"><path fill="#4285F4" d="M3 7h18v4H3z"/><path fill="#34A853" d="M3 11h18v4H3z"/><path fill="#FBBC04" d="M3 15h18v4H3z"/><path fill="#EA4335" d="M3 5a2 2 0 012-2h14a2 2 0 012 2v2H3z"/></svg>
                        Añadir a Google Wallet
                    </a>
                @endif
            @endif
        </div>

        {{-- QR dinámico (respaldo web) --}}
        <section class="mt-6 rounded-2xl bg-white p-5 text-center shadow-sm">
            <h2 class="text-sm font-semibold uppercase tracking-wider text-stone-500">Enseña este código al barbero</h2>
            @if ($owns)
                <div class="mx-auto mt-4 grid aspect-square w-60 max-w-full place-items-center rounded-xl bg-white">
                    <canvas data-card-qr class="h-full w-full" aria-label="Código QR de tu tarjeta"></canvas>
                </div>
                <div class="mx-auto mt-3 h-1 w-40 overflow-hidden rounded bg-stone-200">
                    <div data-card-timer class="h-full bg-stone-800 transition-[width] duration-1000 ease-linear" style="width:100%"></div>
                </div>
                <p class="mt-2 text-xs text-stone-500">Se renueva cada 30 s · Nº {{ $pass->shortId() }}</p>
                <p data-card-offline class="mt-2 hidden text-xs text-red-600">Sin conexión: el código no se puede renovar.</p>
            @else
                <p class="mt-3 text-sm text-stone-600">
                    Esta tarjeta está vinculada a otro móvil. Si es tuya, pide al barbero que te la vincule a este.
                </p>
            @endif
        </section>

        @if ($owns && $upcoming)
            <section class="mt-4 rounded-2xl bg-white p-5 text-sm shadow-sm">
                <h2 class="font-semibold">Tu próxima cita</h2>
                <p class="mt-1 first-letter:uppercase">{{ $upcoming->localStart($shop)->translatedFormat('l j \d\e F, H:i') }} · {{ $upcoming->service_name }}</p>
                <a href="{{ route('booking.show', $upcoming->manage_token) }}" class="mt-3 inline-block rounded-lg bg-stone-900 px-3 py-2 font-semibold text-white">Ver, cambiar o cancelar</a>
            </section>
        @endif

        <x-review-link :shop="$shop" class="mt-4" />

        {{-- Referidos --}}
        <section class="mt-4 rounded-2xl bg-white p-5 shadow-sm">
            <h2 class="font-semibold">Invita a un amigo</h2>
            <p class="mt-1 text-sm text-stone-600">
                Tu amigo empieza con {{ $shop->referral_bonus }} sello(s) y tú ganas {{ $shop->referral_bonus }} cuando venga por primera vez.
            </p>
            @if ($pass->pending_referral_stamps > 0)
                <p class="mt-2 rounded-lg bg-amber-50 p-2 text-sm text-amber-900">
                    Sellos de invitación pendientes: <strong>{{ $pass->pending_referral_stamps }}</strong>. Tu tarjeta está llena: se te sumarán al canjear tu premio.
                </p>
            @endif
            <div class="mt-3 flex items-center gap-2">
                <code class="flex-1 rounded-lg bg-stone-100 px-3 py-2 text-center font-mono text-lg tracking-widest">{{ $pass->referral_code }}</code>
                <button type="button" data-card-share class="rounded-lg bg-stone-900 px-4 py-2 text-sm font-semibold text-white">Compartir</button>
            </div>
        </section>

        {{-- Info de la barbería --}}
        <section class="mt-4 space-y-2 rounded-2xl bg-white p-5 text-sm shadow-sm">
            <h2 class="font-semibold">{{ $shop->name }}</h2>
            @if ($shop->hoursLines())
                <ul class="text-stone-600">@foreach ($shop->hoursLines() as $line)<li>{{ $line }}</li>@endforeach</ul>
            @endif
            <div class="flex flex-wrap gap-2 pt-2">
                @if ($shop->bookingEnabled() && ! $shop->isSuspended())
                    <a href="{{ route('booking.create', $shop) }}" class="rounded-lg bg-stone-900 px-3 py-2 font-semibold text-white">Reservar cita</a>
                @elseif ($shop->booking_url)
                    <a href="{{ $shop->booking_url }}" rel="noopener" target="_blank" class="rounded-lg bg-stone-900 px-3 py-2 font-semibold text-white">Reservar cita</a>
                @endif
                @if ($shop->phone)<a href="tel:{{ preg_replace('/[^\d+]/', '', $shop->phone) }}" class="rounded-lg bg-stone-100 px-3 py-2"><x-icon name="phone" class="h-4 w-4" /> {{ $shop->phone }}</a>@endif
                @if ($shop->maps_url)<a href="{{ $shop->maps_url }}" rel="noopener" target="_blank" class="rounded-lg bg-stone-100 px-3 py-2"><x-icon name="pin" class="h-4 w-4" /> {{ $shop->address ?: 'Cómo llegar' }}</a>@endif
            </div>
        </section>

        @if ($owns && $pass->customer->email === null)
            <section class="mt-4 rounded-2xl bg-amber-50 p-5 text-sm shadow-sm" aria-labelledby="add-email-title">
                <h2 id="add-email-title" class="font-semibold text-amber-900">Añade tu correo para recibir tus citas y avisos</h2>
                <form method="POST" action="{{ route('card.email', $pass) }}" class="mt-3 space-y-3" novalidate>
                    @csrf
                    <label for="card_email" class="sr-only">Correo electrónico</label>
                    <input id="card_email" name="email" type="email" required maxlength="120" autocomplete="email" inputmode="email"
                           value="{{ old('email') }}" placeholder="tucorreo@ejemplo.com"
                           class="block w-full rounded-xl border-stone-300 text-base focus:border-stone-900 focus:ring-stone-900">
                    <p class="text-xs text-stone-600">No lo compartimos.</p>
                    <x-input-error :messages="$errors->email->get('email')" />
                    <button class="w-full rounded-xl bg-stone-900 px-4 py-2.5 font-semibold text-white">Guardar correo</button>
                </form>
            </section>
        @endif

        @if ($owns)
            @php($hasPassword = $pass->customer->password !== null)
            {{-- Contraseña para «Ver mi tarjeta» desde otro móvil --}}
            <details class="mt-4 rounded-2xl bg-white p-5 text-sm shadow-sm" @if (! $hasPassword || request()->boolean('clave') || $errors->password->any()) open @endif>
                <summary class="cursor-pointer font-semibold">{{ $hasPassword ? 'Cambiar mi contraseña' : 'Crea tu contraseña' }}</summary>
                @unless ($hasPassword)
                    <p class="mt-2 text-stone-600">Así podrás ver tu tarjeta desde otro móvil entrando con tu teléfono y esta contraseña.</p>
                @endunless
                <form method="POST" action="{{ route('card.password', $pass) }}" class="mt-3 space-y-3">
                    @csrf
                    <input name="password" type="password" required minlength="8" maxlength="72" autocomplete="new-password" placeholder="Nueva contraseña (mín. 8)"
                           class="block w-full rounded-xl border-stone-300 text-base focus:border-stone-900 focus:ring-stone-900">
                    <input name="password_confirmation" type="password" required minlength="8" maxlength="72" autocomplete="new-password" placeholder="Repítela"
                           class="block w-full rounded-xl border-stone-300 text-base focus:border-stone-900 focus:ring-stone-900">
                    <x-input-error :messages="$errors->password->get('password')" />
                    <button class="w-full rounded-xl bg-stone-900 px-4 py-2.5 font-semibold text-white">Guardar contraseña</button>
                </form>
            </details>

            <x-install-app class="mt-4" />
        @endif

        <div data-card-toast class="pointer-events-none fixed inset-x-4 top-4 z-50 mx-auto hidden max-w-sm rounded-xl bg-emerald-600 p-4 text-center font-semibold text-white shadow-lg"></div>
    </div>
</x-public-layout>
