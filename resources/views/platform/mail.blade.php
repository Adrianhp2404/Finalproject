<x-app-layout>
    <x-slot name="title">Correo (SMTP)</x-slot>
    <x-slot name="header">
        <h2>Correo (SMTP)</h2>
    </x-slot>

    <div class="py-6">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            @include('platform._mail-warning')

            @if ($unreadable)
                <div class="rounded-md border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900" role="alert">
                    <strong>La contraseña guardada no se puede leer</strong> (la clave de cifrado del servidor ha cambiado). Escríbela de nuevo.
                </div>
            @endif

            <section class="bp-panel p-5">
                <h3 class="bp-h">Servidor de correo saliente</h3>
                <p class="mt-2 text-sm text-chrome-600">
                    <strong>IONOS:</strong> servidor <code>smtp.ionos.es</code>, puerto <code>587</code>, cifrado TLS, usuario = la dirección completa del buzón que crees en IONOS (p. ej. <code>no-reply@tarjetas.example.com</code>).
                    La contraseña se guarda cifrada y no se vuelve a mostrar. Guía: <code>docs/CORREO.md</code>.
                </p>

                <form method="POST" action="{{ route('platform.mail.update') }}" class="mt-4 space-y-4" autocomplete="off">
                    @csrf @method('PUT')
                    <div class="grid gap-4 sm:grid-cols-3">
                        <div class="sm:col-span-2">
                            <x-input-label for="mail_host" value="Servidor SMTP" />
                            <x-text-input id="mail_host" name="mail_host" type="text" class="mt-1 block w-full font-mono" :value="old('mail_host', $settings->mail_host)" required maxlength="253" inputmode="url" autocapitalize="none" spellcheck="false" placeholder="smtp.ionos.es" pattern="[A-Za-z0-9]([A-Za-z0-9\-]*[A-Za-z0-9])?(\.[A-Za-z0-9]([A-Za-z0-9\-]*[A-Za-z0-9])?)+" title="Nombre de servidor, p. ej. smtp.ionos.es" />
                            <x-input-error :messages="$errors->get('mail_host')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="mail_port" value="Puerto" />
                            <x-text-input id="mail_port" name="mail_port" type="number" min="1" max="65535" step="1" inputmode="numeric" class="mt-1 block w-full font-mono" :value="old('mail_port', $settings->mail_port ?? 587)" required />
                            <x-input-error :messages="$errors->get('mail_port')" class="mt-1" />
                        </div>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <x-input-label for="mail_username" value="Usuario (dirección completa del buzón)" />
                            <x-text-input id="mail_username" name="mail_username" type="text" class="mt-1 block w-full" :value="old('mail_username', $settings->mail_username)" required maxlength="254" autocomplete="off" autocapitalize="none" spellcheck="false" />
                            <x-input-error :messages="$errors->get('mail_username')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="mail_password" value="Contraseña del buzón" />
                            <x-text-input id="mail_password" name="mail_password" type="password" class="mt-1 block w-full" maxlength="255" autocomplete="new-password" :required="! $hasPassword" placeholder="{{ $hasPassword ? '•••••••• (déjala en blanco para conservarla)' : '' }}" />
                            <x-input-error :messages="$errors->get('mail_password')" class="mt-1" />
                        </div>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-3">
                        <div>
                            <x-input-label for="mail_encryption" value="Cifrado" />
                            <select id="mail_encryption" name="mail_encryption" class="mt-1 block w-full rounded-md border-chrome-300 text-sm" required>
                                <option value="tls" @selected(old('mail_encryption', $settings->mail_encryption ?? 'tls') === 'tls')>TLS (STARTTLS, puerto 587)</option>
                                <option value="ssl" @selected(old('mail_encryption', $settings->mail_encryption) === 'ssl')>SSL (puerto 465)</option>
                            </select>
                            <x-input-error :messages="$errors->get('mail_encryption')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="mail_from_address" value="Remitente (email)" />
                            <x-text-input id="mail_from_address" name="mail_from_address" type="email" class="mt-1 block w-full" :value="old('mail_from_address', $settings->mail_from_address)" required maxlength="254" autocomplete="off" inputmode="email" placeholder="no-reply@tarjetas.example.com" />
                            <x-input-error :messages="$errors->get('mail_from_address')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="mail_from_name" value="Remitente (nombre)" />
                            <x-text-input id="mail_from_name" name="mail_from_name" type="text" class="mt-1 block w-full" :value="old('mail_from_name', $settings->mail_from_name ?? 'BarberPass')" maxlength="100" autocomplete="off" />
                            <x-input-error :messages="$errors->get('mail_from_name')" class="mt-1" />
                        </div>
                    </div>
                    <x-primary-button>Guardar</x-primary-button>
                </form>
            </section>

            <section class="bp-panel p-5">
                <h3 class="bp-h">Probar el envío</h3>
                <p class="mt-2 text-sm text-chrome-600">Envía un correo de prueba a tu dirección ({{ auth()->user()->email }}) con la configuración guardada.</p>
                <form method="POST" action="{{ route('platform.mail.test') }}" class="mt-3">
                    @csrf
                    <button class="rounded-md bg-white px-3 py-1.5 text-sm font-semibold ring-1 ring-chrome-300">Enviar correo de prueba</button>
                </form>
            </section>

            <section class="bp-panel p-5">
                <h3 class="bp-h">Recordatorios de citas (disparador)</h3>
                <p class="mt-2 text-sm text-chrome-600">
                    Los recordatorios del día antes se lanzan solos cuando alguien visita la web (cada ~10 min). Para que salgan aunque no haya visitas,
                    guarda este token como secreto <code>CRON_TOKEN</code> en GitHub (ver <code>docs/CORREO.md</code>).
                </p>
                <div class="mt-3 flex flex-wrap items-center gap-2" x-data="{ token: @js($cronToken), copied: false }">
                    <code class="rounded bg-chrome-100 px-2 py-1 text-sm">{{ substr($cronToken, 0, 4) }}••••••••••••••••</code>
                    <button type="button" class="rounded-md bg-white px-3 py-1.5 text-sm font-semibold ring-1 ring-chrome-300"
                            x-on:click="navigator.clipboard.writeText(token); copied = true; setTimeout(() => copied = false, 2000)">
                        <span x-show="!copied">Copiar token</span><span x-show="copied" x-cloak>¡Copiado!</span>
                    </button>
                </div>
                <form method="POST" action="{{ route('platform.mail.cron-token') }}" class="mt-3" onsubmit="return confirm('¿Regenerar el token? El anterior dejará de funcionar.')">
                    @csrf
                    <button class="rounded-md bg-white px-3 py-1.5 text-sm font-semibold ring-1 ring-chrome-300">Regenerar</button>
                </form>
            </section>
        </div>
    </div>
</x-app-layout>
