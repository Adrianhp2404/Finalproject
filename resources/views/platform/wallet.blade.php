<x-app-layout>
    <x-slot name="title">Wallets</x-slot>
    <x-slot name="header">
        <h2>Apple Wallet y Google Wallet</h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @include('platform._wallet-status')

            @if ($unreadable)
                <div class="rounded-md border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900" role="alert">
                    <strong>Las credenciales guardadas no se pueden leer</strong> (la clave de cifrado del servidor ha cambiado, p. ej. tras reinstalarlo):
                    {{ implode(', ', $unreadable) }}. Vuelve a subirlas abajo; se sobrescriben las anteriores.
                </div>
            @endif

            <p class="text-sm text-chrome-600">
                Estas credenciales son de <strong>tu empresa</strong> y sirven para todas las barberías: cada una aparece con su nombre, logo y colores.
                Se guardan cifradas. Guía paso a paso para conseguirlas: <code>docs/CERTIFICADOS.md</code>.
            </p>

            {{-- APPLE --}}
            <section class="bp-panel p-5 ">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="bp-h"> Apple Wallet</h3>
                    @if ($appleReady)
                        <div class="flex gap-2">
                            <form method="POST" action="{{ route('platform.wallet.verify', 'apple') }}">@csrf<button class="rounded-md bg-white px-3 py-1.5 text-xs font-semibold ring-1 ring-chrome-300">Comprobar con Apple</button></form>
                            @if ($apple->source() === 'panel')
                                <form method="POST" action="{{ route('platform.wallet.destroy', 'apple') }}" data-confirm="¿Desactivar Apple Wallet?">@csrf @method('DELETE')<button class="rounded-md px-3 py-1.5 text-xs text-red-700 underline">Desactivar</button></form>
                            @endif
                        </div>
                    @endif
                </div>

                @if ($appleReady)
                    <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-3">
                        <div><dt class="text-chrome-500">Pass Type ID</dt><dd class="font-mono">{{ $apple->passTypeId() }}</dd></div>
                        <div><dt class="text-chrome-500">Team ID</dt><dd class="font-mono">{{ $apple->teamId() }}</dd></div>
                        <div><dt class="text-chrome-500">Caduca</dt><dd>{{ $settings->apple_certificate_expires_at?->format('d/m/Y') ?? '—' }}
                            @if ($settings->apple_certificate_expires_at && $settings->apple_certificate_expires_at->lt(now()->addDays(30)))<span class="text-red-700"> · renuévalo pronto</span>@endif</dd></div>
                    </dl>
                @endif

                <form method="POST" action="{{ route('platform.wallet.apple') }}" enctype="multipart/form-data" class="mt-4 space-y-3 border-t border-chrome-100 pt-4">
                    @csrf
                    <p class="text-sm text-chrome-600">{{ $appleReady ? 'Sustituir certificado:' : 'Necesitas una cuenta Apple Developer (99 USD/año) y el certificado de un Pass Type ID.' }}</p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <x-input-label for="apple_p12" value="Certificado .p12 (exportado del Llavero)" />
                            <input id="apple_p12" name="apple_p12" type="file" accept=".p12,.pfx" class="mt-1 block w-full text-sm">
                            <x-input-error :messages="$errors->get('apple_p12')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="apple_password" value="Contraseña del .p12 / de la clave" />
                            <x-text-input id="apple_password" name="apple_password" type="password" class="mt-1 block w-full" autocomplete="off" />
                        </div>
                    </div>
                    <details class="text-sm">
                        <summary class="cursor-pointer text-pedal">…o certificado (.cer/.pem) y clave privada (.pem) por separado</summary>
                        <div class="mt-2 grid gap-3 sm:grid-cols-2">
                            <div><x-input-label for="apple_cert" value="pass.cer / pass_cert.pem" /><input id="apple_cert" name="apple_cert" type="file" accept=".cer,.pem,.crt" class="mt-1 block w-full text-sm"><x-input-error :messages="$errors->get('apple_cert')" class="mt-1" /></div>
                            <div><x-input-label for="apple_key" value="Clave privada .pem" /><input id="apple_key" name="apple_key" type="file" accept=".pem,.key" class="mt-1 block w-full text-sm"><x-input-error :messages="$errors->get('apple_key')" class="mt-1" /></div>
                        </div>
                    </details>
                    <x-input-error :messages="$errors->get('apple')" />
                    <label class="flex items-center gap-2 text-sm text-chrome-600"><input type="checkbox" name="apple_sandbox" value="1" @checked($settings->apple_sandbox) class="rounded"> Usar APNs sandbox (solo pruebas de desarrollo)</label>
                    <x-primary-button>Guardar y comprobar con Apple</x-primary-button>
                    <p class="text-xs text-chrome-500">Se comprueba que el certificado es de un Pass Type ID, que lo firmó Apple (WWDR G4), que la clave corresponde y que Apple acepta la conexión (APNs).</p>
                </form>
            </section>

            {{-- GOOGLE --}}
            <section class="bp-panel p-5 ">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="bp-h">Google Wallet</h3>
                    @if ($googleReady)
                        <div class="flex gap-2">
                            <form method="POST" action="{{ route('platform.wallet.verify', 'google') }}">@csrf<button class="rounded-md bg-white px-3 py-1.5 text-xs font-semibold ring-1 ring-chrome-300">Comprobar con Google</button></form>
                            @if ($settings->hasGoogle())
                                <form method="POST" action="{{ route('platform.wallet.destroy', 'google') }}" data-confirm="¿Desactivar Google Wallet?">@csrf @method('DELETE')<button class="rounded-md px-3 py-1.5 text-xs text-red-700 underline">Desactivar</button></form>
                            @endif
                        </div>
                    @endif
                </div>
                @if ($googleReady)
                    <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                        <div><dt class="text-chrome-500">Issuer ID</dt><dd class="font-mono">{{ $googleIssuer }}</dd></div>
                        <div><dt class="text-chrome-500">Cuenta de servicio</dt><dd class="break-all font-mono text-xs">{{ $settings->google_client_email ?? '(desde .env)' }}</dd></div>
                    </dl>
                @endif
                <form method="POST" action="{{ route('platform.wallet.google') }}" enctype="multipart/form-data" class="mt-4 space-y-3 border-t border-chrome-100 pt-4">
                    @csrf
                    <p class="text-sm text-chrome-600">Gratis: proyecto de Google Cloud con «Google Wallet API», cuenta de servicio (clave JSON) e Issuer ID de Google Pay &amp; Wallet Console. Invita el email de la cuenta de servicio como usuario del emisor.</p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <x-input-label for="google_issuer_id" value="Issuer ID" />
                            <x-text-input id="google_issuer_id" name="google_issuer_id" inputmode="numeric" class="mt-1 block w-full font-mono" :value="old('google_issuer_id', $settings->google_issuer_id)" required />
                            <x-input-error :messages="$errors->get('google_issuer_id')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="google_json" value="Clave JSON de la cuenta de servicio" />
                            <input id="google_json" name="google_json" type="file" accept=".json,application/json" required class="mt-1 block w-full text-sm">
                            <x-input-error :messages="$errors->get('google_json')" class="mt-1" />
                        </div>
                    </div>
                    <x-primary-button>Guardar y comprobar con Google</x-primary-button>
                </form>
            </section>

            @if ($appleReady || $googleReady)
                <form method="POST" action="{{ route('platform.wallet.resync') }}">
                    @csrf
                    <button class="text-sm underline">Volver a sincronizar todas las tarjetas</button>
                </form>
            @endif
        </div>
    </div>
</x-app-layout>
