@php
    $initial = [
        'name' => old('name', $shop->name),
        'bg' => old('bg_color', $shop->bg_color),
        'fg' => old('fg_color', $shop->fg_color),
        'accent' => old('accent_color', $shop->accent_color),
        'stamps' => (int) old('stamps_required', $shop->stamps_required),
        'reward' => old('reward_text', $shop->reward_text),
        'logo' => $shop->logo_path ? route('brand.logo', ['barbershop' => $shop, 'v' => $shop->updated_at?->timestamp]) : null,
        'preview' => 3,
    ];
    $field = 'mt-1 block w-full rounded-lg border-chrome-300 focus:border-vinyl-500 focus:ring-vinyl-500';
@endphp
<x-app-layout>
    <x-slot name="title">Diseño</x-slot>
    <x-slot name="header">
        <h2>Diseño de la tarjeta</h2>
    </x-slot>

    <div class="py-6" x-data="brandingPreview(@js($initial))">
        <form method="POST" action="{{ route('admin.branding.update') }}" enctype="multipart/form-data"
              class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 grid gap-6 lg:grid-cols-[1fr_24rem]">
            @csrf @method('PUT')

            <div class="space-y-6">
                <section class="bp-panel p-5  space-y-4">
                    <h3 class="bp-h">Marca</h3>
                    <div>
                        <x-input-label for="name" value="Nombre de la barbería" />
                        <input id="name" name="name" x-model="name" maxlength="80" required class="{{ $field }}">
                        <x-input-error :messages="$errors->get('name')" class="mt-1" />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <x-input-label for="logo" value="Logotipo (PNG/JPG, ≤ 1 MB, horizontal)" />
                            <input id="logo" name="logo" type="file" accept="image/png,image/jpeg" @change="previewLogo($event)" class="mt-1 block w-full text-sm">
                            @if ($shop->logo_path)
                                <label class="mt-1 flex items-center gap-2 text-xs text-chrome-600"><input type="checkbox" name="remove_logo" value="1" @change="if ($event.target.checked) logo = null" class="rounded"> Quitar logo</label>
                            @endif
                            <x-input-error :messages="$errors->get('logo')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="icon" value="Icono (PNG/JPG cuadrado, ≤ 1 MB)" />
                            <div class="mt-1 flex items-center gap-3">
                                <img src="{{ route('brand.icon', ['barbershop' => $shop, 'size' => 192, 'v' => $shop->updated_at?->timestamp]) }}" alt="" class="h-10 w-10 rounded-lg">
                                <input id="icon" name="icon" type="file" accept="image/png,image/jpeg" class="block w-full text-sm">
                            </div>
                            @if ($shop->icon_path)
                                <label class="mt-1 flex items-center gap-2 text-xs text-chrome-600"><input type="checkbox" name="remove_icon" value="1" class="rounded"> Usar icono por defecto</label>
                            @endif
                            <x-input-error :messages="$errors->get('icon')" class="mt-1" />
                        </div>
                    </div>
                    <div class="grid grid-cols-3 gap-4">
                        @foreach ([['bg_color', 'bg', 'Fondo'], ['fg_color', 'fg', 'Texto'], ['accent_color', 'accent', 'Acento']] as [$input, $model, $label])
                            <div>
                                <x-input-label :for="$input" :value="$label" />
                                <div class="mt-1 flex items-center gap-2">
                                    <input type="color" x-model="{{ $model }}" class="h-10 w-12 cursor-pointer rounded border-chrome-300" aria-label="{{ $label }}">
                                    <input id="{{ $input }}" name="{{ $input }}" x-model="{{ $model }}" maxlength="7" pattern="#[0-9A-Fa-f]{6}" required class="w-full rounded-lg border-chrome-300 font-mono text-sm">
                                </div>
                                <x-input-error :messages="$errors->get($input)" class="mt-1" />
                            </div>
                        @endforeach
                    </div>
                    <p x-show="lowContrast" x-cloak class="text-xs text-amber-700">Poco contraste entre fondo y texto: puede leerse mal en el Wallet.</p>
                </section>

                <section class="bp-panel p-5  space-y-4">
                    <h3 class="bp-h">Programa de fidelidad</h3>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <x-input-label for="stamps_required" value="Sellos para el premio (el último es el premio)" />
                            <input id="stamps_required" name="stamps_required" type="number" min="4" max="12" x-model.number="stamps" required class="{{ $field }}">
                            <x-input-error :messages="$errors->get('stamps_required')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="reward_text" value="Premio" />
                            <input id="reward_text" name="reward_text" x-model="reward" maxlength="80" required class="{{ $field }}">
                            <x-input-error :messages="$errors->get('reward_text')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="cooldown_hours" value="Horas mínimas entre sellos (antifraude, 0 = sin límite)" />
                            <input id="cooldown_hours" name="cooldown_hours" type="number" min="0" max="168" value="{{ old('cooldown_hours', $shop->cooldown_hours) }}" required class="{{ $field }}">
                            <x-input-error :messages="$errors->get('cooldown_hours')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="referral_bonus" value="Sellos de regalo por referido (0-3)" />
                            <input id="referral_bonus" name="referral_bonus" type="number" min="0" max="3" value="{{ old('referral_bonus', $shop->referral_bonus) }}" required class="{{ $field }}">
                            <x-input-error :messages="$errors->get('referral_bonus')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="reminder_days" value="Recordatorio tras X días sin venir (0 = desactivado)" />
                            <input id="reminder_days" name="reminder_days" type="number" min="0" max="365" value="{{ old('reminder_days', $shop->reminder_days) }}" required class="{{ $field }}">
                            <x-input-error :messages="$errors->get('reminder_days')" class="mt-1" />
                        </div>
                    </div>
                </section>

                <section class="bp-panel p-5  space-y-4">
                    <h3 class="bp-h">Reverso de la tarjeta</h3>
                    <div>
                        <x-input-label for="hours" value="Horario (una línea por franja)" />
                        <textarea id="hours" name="hours" rows="3" maxlength="500" class="{{ $field }}" placeholder="L-V 10:00-20:00&#10;S 10:00-14:00">{{ old('hours', $shop->hours) }}</textarea>
                        <x-input-error :messages="$errors->get('hours')" class="mt-1" />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        @foreach ([['address', 'Dirección', 'text'], ['phone', 'Teléfono', 'tel'], ['maps_url', 'Enlace de Google Maps (https)', 'url'], ['booking_url', 'Enlace de reservas (https)', 'url'], ['review_url', 'Enlace para dejar una reseña (https, p. ej. Google)', 'url']] as [$f, $label, $type])
                            <div>
                                <x-input-label :for="$f" :value="$label" />
                                <input id="{{ $f }}" name="{{ $f }}" type="{{ $type }}" value="{{ old($f, $shop->$f) }}" class="{{ $field }}">
                                <x-input-error :messages="$errors->get($f)" class="mt-1" />
                            </div>
                        @endforeach
                        <div class="sm:col-span-2 rounded-lg bg-floor p-3 text-xs text-chrome-600">
                            <p><strong>Enlace de reseñas de Google:</strong> en tu ficha de Google (Perfil de Empresa) pulsa «Pedir reseñas» y copia el enlace. Si lo dejas vacío no se muestra el botón «Déjanos tu reseña».</p>
                            @if ($shop->review_url)
                                <a href="{{ $shop->review_url }}" target="_blank" rel="noopener noreferrer nofollow" class="mt-1 inline-block font-semibold underline">Probar el enlace guardado</a>
                            @endif
                        </div>
                        <div>
                            <x-input-label for="lat" value="Latitud (geolocalización en Wallet)" />
                            <input id="lat" name="lat" inputmode="decimal" value="{{ old('lat', $shop->lat) }}" class="{{ $field }}" placeholder="40.4168">
                            <x-input-error :messages="$errors->get('lat')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="lng" value="Longitud" />
                            <input id="lng" name="lng" inputmode="decimal" value="{{ old('lng', $shop->lng) }}" class="{{ $field }}" placeholder="-3.7038">
                            <x-input-error :messages="$errors->get('lng')" class="mt-1" />
                        </div>
                    </div>
                    <p class="text-xs text-chrome-500">Con latitud/longitud, la tarjeta aparece en la pantalla de bloqueo del cliente al pasar cerca del local. Truco: en Google Maps, clic derecho sobre el local → copia las coordenadas.</p>
                </section>
            </div>

            {{-- Vista previa en vivo (mismo aspecto que el pase) --}}
            <aside class="lg:sticky lg:top-6 self-start space-y-4">
                <p class="font-display text-lg font-extrabold uppercase tracking-wide text-pedal">Vista previa en vivo</p>
                <div class="bp-card" :style="`--bp-bg:${bg};--bp-fg:${fg};--bp-accent:${accent}`">
                    <div class="bp-card__head">
                        <template x-if="logo"><img class="bp-card__logo" :src="logo" alt=""></template>
                        <template x-if="!logo"><span class="bp-card__name" x-text="name || 'Tu barbería'"></span></template>
                        <div class="bp-card__count"><span class="bp-label">Sellos</span><strong x-text="`${previewStamps}/${safeStamps}`"></strong></div>
                    </div>
                    <div class="bp-card__strip" :style="`grid-template-columns: repeat(${cols}, minmax(0, 1fr))`">
                        <template x-for="i in safeStamps" :key="i">
                            <span class="bp-slot" :class="{ 'bp-slot--reward': i === safeStamps, 'bp-slot--on': i <= previewStamps }">
                                <svg x-show="i !== safeStamps" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="6" cy="18" r="3"/><circle cx="18" cy="18" r="3"/><path d="M8.2 15.8L19 3M15.8 15.8L5 3"/></svg>
                                <svg x-show="i === safeStamps" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2.5l2.9 6.1 6.6.8-4.9 4.6 1.3 6.6L12 17.3l-5.9 3.3 1.3-6.6-4.9-4.6 6.6-.8z"/></svg>
                            </span>
                        </template>
                    </div>
                    <div class="bp-card__foot">
                        <div><span class="bp-label">Cliente</span><p>Nombre del cliente</p></div>
                        <div><span class="bp-label">Premio</span><p x-text="reward"></p></div>
                    </div>
                </div>
                <label class="block text-xs text-chrome-600">Simular sellos: <span x-text="previewStamps"></span>
                    <input type="range" min="0" :max="safeStamps" x-model.number="preview" class="w-full">
                </label>
                <x-primary-button class="w-full justify-center py-3">Guardar y actualizar tarjetas</x-primary-button>
                <p class="text-xs text-chrome-500">Al guardar, los pases de Apple y Google Wallet de tus clientes se actualizan automáticamente.</p>
            </aside>
        </form>
        <form method="POST" action="{{ route('admin.branding.wallet-refresh') }}" class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 mt-6">
            @csrf
            <button class="rounded-lg border border-chrome-300 px-4 py-2 text-sm font-semibold text-chrome-800 hover:bg-chrome-50">Actualizar tarjetas en Wallet</button>
            <p class="mt-1 text-xs text-chrome-500">Reenvía todas las tarjetas de los clientes (útil tras activar o cambiar las reservas). Pueden tardar unos minutos en verse en los móviles.</p>
        </form>
    </div>
</x-app-layout>
