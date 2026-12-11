<x-public-layout :shop="$shop" :title="'Reservar cita · ' . $shop->name">
    <div class="pb-hero mb-5 text-center" style="color: {{ $shop->fg_color }};">
        <h1 class="font-display text-3xl font-extrabold uppercase leading-none">Reservar cita</h1>
        <p class="mt-1 text-sm opacity-80">{{ $shop->name }}</p>
    </div>

    <div class="pb-sheet" x-data="bookingFlow(@js($config))">
        @if ($errors->has('booking'))
            <div class="mb-4 rounded-xl bg-amber-50 p-3 text-sm text-amber-900" role="alert">{{ $errors->first('booking') }}</div>
        @endif

        @if (empty($config['services']))
            <p class="text-sm text-stone-600">Ahora mismo no hay servicios disponibles para reservar online. Llama a la barbería.</p>
        @else
            @include('public.booking._steps')
            <button type="button" x-show="step > 1" x-cloak @click="back()" class="pb-back"><svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg> Atrás</button>

            {{-- 1. Servicio --}}
            <section x-show="step === 1" class="pb-step" @if (old('service_id')) x-cloak @endif>
                <h2 class="pb-title">¿Qué te hacemos?</h2>
                <ul class="mt-3 space-y-2.5">
                    <template x-for="(s, i) in cfg.services" :key="s.id">
                        <li class="pb-in" :style="'--i:' + i">
                            <button type="button" @click="pickService(s.id)" class="pb-card" :class="serviceId === s.id ? 'is-selected' : ''" :aria-pressed="serviceId === s.id ? 'true' : 'false'">
                                <span class="min-w-0 flex-1">
                                    <span class="block text-base font-bold leading-tight" x-text="s.name"></span>
                                    <span class="mt-1 block text-sm text-stone-600" x-show="s.description" x-text="s.description"></span>
                                    <span class="mt-2 flex flex-wrap items-center gap-2">
                                        <span class="pb-chip"><svg viewBox="0 0 24 24" class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/></svg><span x-text="s.duration + ' min'"></span></span>
                                        <span class="pb-chip pb-chip--price" x-show="s.price" x-text="s.price"></span>
                                    </span>
                                </span>
                                <span class="pb-tick" aria-hidden="true"><svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span>
                            </button>
                        </li>
                    </template>
                </ul>
            </section>

            {{-- 2. Barbero --}}
            <section x-show="step === 2" x-cloak class="pb-step">
                <h2 class="pb-title">¿Con quién?</h2>
                <ul class="mt-3 space-y-2.5">
                    <li class="pb-in" style="--i: 0">
                        <button type="button" @click="pickStaff('')" class="pb-card items-center" :class="staffPicked && staffId === '' ? 'is-selected' : ''">
                            <span class="pb-avatar pb-avatar--any" aria-hidden="true"><svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 3h5v5M4 20 21 3M21 16v5h-5M15 15l6 6M4 4l5 5"/></svg></span>
                            <span class="min-w-0 flex-1"><span class="block text-base font-bold leading-tight">Cualquiera</span><span class="block text-sm text-stone-600">El primero libre</span></span>
                            <span class="pb-tick" aria-hidden="true"><svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span>
                        </button>
                    </li>
                    <template x-for="(u, i) in (service ? service.staff : [])" :key="u.id">
                        <li class="pb-in" :style="'--i:' + (i + 1)">
                            <button type="button" @click="pickStaff(u.id)" class="pb-card items-center" :class="staffPicked && String(staffId) === String(u.id) ? 'is-selected' : ''">
                                <span class="pb-avatar" aria-hidden="true" x-text="initials(u.name)"></span>
                                <span class="min-w-0 flex-1 text-base font-bold leading-tight" x-text="u.name"></span>
                                <span class="pb-tick" aria-hidden="true"><svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span>
                            </button>
                        </li>
                    </template>
                </ul>
            </section>

            {{-- 3. Día --}}
            <section x-show="step === 3" x-cloak class="pb-step">
                <h2 class="pb-title">Elige el día</h2>
                @include('public.booking._calendar')
            </section>

            {{-- 4. Hora --}}
            <section x-show="step === 4" x-cloak class="pb-step">
                <h2 class="pb-title first-letter:uppercase" x-text="date ? fmtLong(date) : ''"></h2>
                @include('public.booking._times')
            </section>

            {{-- 5. Datos --}}
            <section x-show="step === 5" x-cloak class="pb-step">
                <h2 class="pb-title">Revisa y confirma</h2>
                @include('public.booking._summary')

                <form method="POST" action="{{ route('booking.store', $shop) }}" class="mt-4 space-y-4" data-onboarding @submit="submitting = true">
                    @csrf
                    <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">
                    <input type="hidden" name="service_id" :value="serviceId">
                    <input type="hidden" name="staff_id" :value="staffId">
                    <input type="hidden" name="date" :value="date">
                    <input type="hidden" name="time" :value="time">
                    <div class="hidden" aria-hidden="true"><label>Web <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

                    @if ($customer)
                        <p class="rounded-xl bg-emerald-50 p-3 text-sm text-emerald-900">Reservas con tu tarjeta, <strong>{{ strtok($customer->name, ' ') }}</strong>.</p>
                    @else
                        <div>
                            <label for="name" class="block text-sm font-medium">Nombre y apellidos</label>
                            <input id="name" name="name" type="text" required maxlength="60" autocomplete="name" value="{{ old('name') }}" placeholder="Álex García López"
                                   class="mt-1 block w-full rounded-xl border-stone-300 text-base focus:border-stone-900 focus:ring-stone-900">
                            <x-input-error :messages="$errors->get('name')" class="mt-1" />
                        </div>
                        <div>
                            <label for="phone" class="block text-sm font-medium">Teléfono</label>
                            <input id="phone" name="phone" type="tel" required inputmode="numeric" maxlength="9" autocomplete="tel-national"
                                   pattern="{{ \App\Http\Requests\StoreCustomerRequest::PHONE_PATTERN }}" value="{{ old('phone') }}" placeholder="600123456"
                                   class="mt-1 block w-full rounded-xl border-stone-300 text-base focus:border-stone-900 focus:ring-stone-900">
                            <p class="mt-1 text-xs text-stone-500">Solo los 9 números, sin +34 ni espacios.</p>
                            <x-input-error :messages="$errors->get('phone')" class="mt-1" />
                        </div>
                        <div>
                            <label for="email" class="block text-sm font-medium">Email <span class="font-normal text-stone-500">(opcional)</span></label>
                            <input id="email" name="email" type="email" maxlength="120" autocomplete="email" value="{{ old('email') }}"
                                   class="mt-1 block w-full rounded-xl border-stone-300 text-base focus:border-stone-900 focus:ring-stone-900">
                            <p class="mt-1 text-xs text-stone-500">Para enviarte la confirmación y un recordatorio el día antes.</p>
                            <x-input-error :messages="$errors->get('email')" class="mt-1" />
                        </div>
                    @endif
                    <x-input-error :messages="$errors->get('service_id')" />
                    <x-input-error :messages="$errors->get('date')" />
                    <x-input-error :messages="$errors->get('time')" />
                    <x-input-error :messages="$errors->get('staff_id')" />
                    <x-input-error :messages="$errors->get('idempotency_key')" />

                    <p class="text-xs text-stone-500">{{ $shop->name }} usará tus datos solo para gestionar esta cita (<a href="{{ route('privacy') }}" class="underline">privacidad</a>).</p>
                    <button type="submit" class="pb-confirm" :disabled="submitting" :aria-busy="submitting ? 'true' : 'false'"
                            style="background: {{ $shop->accent_color }}; color: {{ $shop->bg_color }};">
                        <span x-show="!submitting">Confirmar cita</span>
                        <span x-show="submitting" x-cloak class="inline-flex items-center gap-2"><span class="pb-spinner" aria-hidden="true"></span> Reservando…</span>
                    </button>
                </form>
            </section>
        @endif
    </div>
</x-public-layout>
