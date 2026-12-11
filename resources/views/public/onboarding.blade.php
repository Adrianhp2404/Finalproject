<x-public-layout :shop="$shop" :title="'Tu tarjeta de ' . $shop->name" :manifest="route('onboarding.manifest', $shop)">
    <x-loyalty-card :shop="$shop" class="mb-6" />

    @if ($shop->bookingEnabled())
        <a href="{{ route('booking.create', $shop) }}" class="mb-4 block rounded-2xl px-4 py-3 text-center text-base font-semibold shadow active:scale-[.98] transition"
           style="background: {{ $shop->accent_color }}; color: {{ $shop->bg_color }};">Reservar cita</a>
    @endif

    <div class="rounded-2xl bg-white p-5 shadow-sm">
        @if ($existing)
            <a href="{{ route('card.show', $existing) }}" class="mb-4 block rounded-xl bg-emerald-600 p-3 text-center font-semibold text-white shadow">
                Abrir mi tarjeta de este móvil →
            </a>
        @endif

        @php($tab = session('tab') ?? ($errors->login->any() ? 'login' : 'new'))
        <div x-data="{ tab: '{{ $tab }}' }">
            <div class="grid grid-cols-2 gap-1 rounded-xl bg-stone-100 p-1 text-sm font-semibold" role="tablist">
                <button type="button" role="tab" :aria-selected="tab === 'new'" @click="tab = 'new'"
                        :class="tab === 'new' ? 'bg-white shadow' : 'text-stone-500'" class="rounded-lg px-3 py-2">Crear tarjeta nueva</button>
                <button type="button" role="tab" :aria-selected="tab === 'login'" @click="tab = 'login'"
                        :class="tab === 'login' ? 'bg-white shadow' : 'text-stone-500'" class="rounded-lg px-3 py-2">Ver mi tarjeta</button>
            </div>

        <div x-show="tab === 'new'" @if ($tab !== 'new') x-cloak @endif class="mt-5">
        @if ($full || $errors->has('limit'))
            <div class="rounded-xl bg-amber-50 p-4 text-sm text-amber-900" role="status">
                <p class="font-semibold">{{ \App\Http\Controllers\OnboardingController::FULL_MESSAGE }}</p>
                <p class="mt-1">Si ya tienes tarjeta, entra en «Ver mi tarjeta».</p>
            </div>
        @else
        <h1 class="font-display text-3xl font-extrabold uppercase leading-none">Consigue tu tarjeta en 10 segundos</h1>
        <p class="mt-1 text-sm text-stone-600">
            Cada visita suma un sello. Al completar {{ $shop->stamps_required }}: <strong>{{ $shop->reward_text }}</strong>.
        </p>
        @if ($ref)
            <p class="mt-3 rounded-lg bg-amber-50 p-2 text-sm text-amber-800">Vienes invitado: empiezas con {{ $shop->referral_bonus }} sello(s) de regalo.</p>
        @endif

        <form method="POST" action="{{ route('onboarding.store', $shop) }}" class="mt-5 space-y-4" novalidate data-onboarding>
            @csrf
            <input type="hidden" name="ref" value="{{ old('ref', $ref) }}">
            {{-- Honeypot: los humanos no lo ven --}}
            <div class="hidden" aria-hidden="true">
                <label>Web <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
            </div>

            <div>
                <label for="name" class="block text-sm font-medium">Nombre y apellidos</label>
                <input id="name" name="name" type="text" required maxlength="60" autocomplete="name" autofocus
                       value="{{ old('name') }}" placeholder="Álex García López"
                       class="mt-1 block w-full rounded-xl border-stone-300 text-base focus:border-stone-900 focus:ring-stone-900">
                <x-input-error :messages="$errors->get('name')" class="mt-1" />
            </div>

            <div>
                <label for="phone" class="block text-sm font-medium">Teléfono</label>
                <input id="phone" name="phone" type="tel" required inputmode="numeric" maxlength="9"
                       pattern="{{ \App\Http\Requests\StoreCustomerRequest::PHONE_PATTERN }}" autocomplete="tel-national"
                       value="{{ old('phone') }}" placeholder="600123456" aria-describedby="phone-hint"
                       class="mt-1 block w-full rounded-xl border-stone-300 text-base focus:border-stone-900 focus:ring-stone-900">
                <p id="phone-hint" class="mt-1 text-xs text-stone-500">Solo los 9 números, sin +34 ni espacios.</p>
                <x-input-error :messages="$errors->get('phone')" class="mt-1" />
            </div>

            <div>
                <label for="email" class="block text-sm font-medium">Correo electrónico</label>
                <input id="email" name="email" type="email" required maxlength="120" autocomplete="email" inputmode="email"
                       value="{{ old('email') }}" aria-describedby="email-hint"
                       class="mt-1 block w-full rounded-xl border-stone-300 text-base focus:border-stone-900 focus:ring-stone-900">
                <p id="email-hint" class="mt-1 text-xs text-stone-500">Para enviarte tus citas y avisos. No lo compartimos.</p>
                <x-input-error :messages="$errors->get('email')" class="mt-1" />
            </div>

            <div x-data="{ show: false }">
                <label for="password" class="block text-sm font-medium">Contraseña</label>
                <div class="relative mt-1">
                    <input id="password" name="password" :type="show ? 'text' : 'password'" type="password" required minlength="8" maxlength="72" autocomplete="new-password"
                           class="block w-full rounded-xl border-stone-300 pr-20 text-base focus:border-stone-900 focus:ring-stone-900">
                    <button type="button" @click="show = !show" class="absolute inset-y-0 right-2 my-auto h-8 rounded-lg px-2 text-xs font-semibold text-stone-600" x-text="show ? 'Ocultar' : 'Mostrar'">Mostrar</button>
                </div>
                <p class="mt-1 text-xs text-stone-500">Mínimo 8 caracteres. La usarás para ver tu tarjeta desde otro móvil.</p>
                <x-input-error :messages="$errors->get('password')" class="mt-1" />
                <label for="password_confirmation" class="mt-3 block text-sm font-medium">Repite la contraseña</label>
                <input id="password_confirmation" name="password_confirmation" :type="show ? 'text' : 'password'" type="password" required minlength="8" maxlength="72" autocomplete="new-password"
                       class="mt-1 block w-full rounded-xl border-stone-300 text-base focus:border-stone-900 focus:ring-stone-900">
            </div>

            <label class="flex items-start gap-2 text-sm text-stone-600">
                <input type="checkbox" name="consent" value="1" required @checked(old('consent'))
                       class="mt-0.5 rounded border-stone-300 text-stone-900 focus:ring-stone-900">
                <span>Acepto que {{ $shop->name }} guarde mi nombre y contacto para gestionar la tarjeta (<a href="{{ route('privacy') }}" class="underline">privacidad</a>).</span>
            </label>
            <x-input-error :messages="$errors->get('consent')" />

            <button type="submit" class="w-full rounded-xl px-4 py-3 text-base font-semibold shadow active:scale-[.98] transition"
                    style="background: {{ $shop->accent_color }}; color: {{ $shop->bg_color }};">
                Crear mi tarjeta
            </button>
        </form>
        @endif
        </div>

        <div x-show="tab === 'login'" @if ($tab !== 'login') x-cloak @endif class="mt-5">
            <h2 class="font-display text-3xl font-extrabold uppercase leading-none">Ver mi tarjeta</h2>
            <p class="mt-1 text-sm text-stone-600">Entra con el teléfono y la contraseña que pusiste al crearla.</p>
            <form method="POST" action="{{ route('card.login', $shop) }}" class="mt-5 space-y-4" novalidate data-onboarding>
                @csrf
                <div>
                    <label for="login_phone" class="block text-sm font-medium">Teléfono</label>
                    <input id="login_phone" name="phone" type="tel" required inputmode="numeric" maxlength="9"
                           pattern="{{ \App\Http\Requests\StoreCustomerRequest::PHONE_PATTERN }}" autocomplete="tel-national"
                           value="{{ $errors->login->any() ? old('phone') : '' }}" placeholder="600123456"
                           class="mt-1 block w-full rounded-xl border-stone-300 text-base focus:border-stone-900 focus:ring-stone-900">
                    <x-input-error :messages="$errors->login->get('phone')" class="mt-1" />
                </div>
                <div>
                    <label for="login_password" class="block text-sm font-medium">Contraseña</label>
                    <input id="login_password" name="password" type="password" required autocomplete="current-password"
                           class="mt-1 block w-full rounded-xl border-stone-300 text-base focus:border-stone-900 focus:ring-stone-900">
                    <x-input-error :messages="$errors->login->get('password')" class="mt-1" />
                </div>
                <button type="submit" class="w-full rounded-xl px-4 py-3 text-base font-semibold shadow active:scale-[.98] transition"
                        style="background: {{ $shop->accent_color }}; color: {{ $shop->bg_color }};">
                    Ver mi tarjeta
                </button>
                <p class="text-center text-xs text-stone-500">¿Olvidaste la contraseña o tu tarjeta es de antes y no tiene? Pídele al barbero tu enlace: lo escaneas y eliges una nueva.</p>
            </form>
        </div>
        </div>
    </div>

    <x-review-link :shop="$shop" class="mt-4" />
    <x-install-app class="mt-4" />
</x-public-layout>
