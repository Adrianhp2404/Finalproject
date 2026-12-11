@php
    // Tarjeta de muestra (no se guarda): así la verán los clientes de cualquier barbería.
    $sample = (new \App\Models\Barbershop)->forceFill([
        'name' => 'Tu barbería',
        'bg_color' => '#140B0D',
        'fg_color' => '#F3EBDD',
        'accent_color' => '#D9DDE1',
        'stamps_required' => 10,
        'reward_text' => 'Corte gratis',
    ]);
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#561120">
    <meta name="description" content="Tarjeta de fidelidad digital para barberías: tus clientes la guardan en el móvil y tú la sellas acercando el teléfono. Apple Wallet, Google Wallet y web.">
    <title>BarberPass · La tarjeta de sellos para barberías</title>
    @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/landing.js'])
</head>
<body class="bg-pedal font-sans text-pedal antialiased">

{{-- RESPALDO: primera pantalla --}}
<header class="bp-upholstery on-vinyl relative overflow-hidden">
    <nav class="mx-auto flex max-w-6xl items-center justify-between px-5 pt-[max(1.25rem,env(safe-area-inset-top))] sm:px-8">
        <a href="{{ route('home') }}" aria-label="BarberPass, inicio"><x-wordmark /></a>
        <div class="flex items-center gap-5 text-sm font-semibold text-vinyl-100">
            <a href="#como-funciona" class="hidden hover:text-white sm:inline">Cómo funciona</a>
            <a href="#panel" class="hidden hover:text-white sm:inline">El panel</a>
            <a href="{{ route('login') }}" class="rounded-md px-3 py-1.5 ring-1 ring-stitch/40 hover:bg-white/10 hover:ring-stitch/70">Entrar</a>
        </div>
    </nav>

    <div class="mx-auto grid max-w-6xl items-center gap-12 px-5 pb-20 pt-12 sm:px-8 md:pt-16 lg:grid-cols-[1.15fr_1fr] lg:gap-16 lg:pb-28">
        <div>
            <h1 class="font-display text-[3.4rem] font-extrabold uppercase leading-[.86] tracking-[-.01em] text-white sm:text-7xl lg:text-[6rem]">
                La tarjeta de sellos que no&nbsp;se&nbsp;pierde
            </h1>
            <p class="mt-6 max-w-[34rem] text-lg leading-relaxed text-vinyl-100">
                Tarjeta de fidelidad digital con el logo y los colores de tu barbería. Tus clientes la guardan en el móvil en diez segundos, sin instalar nada, y tu barbero la sella acercando su teléfono.
            </p>
            <div class="mt-9 flex flex-wrap items-center gap-x-6 gap-y-4">
                <a href="#solicitud" class="bp-plate">Quiero BarberPass <x-icon name="arrow" class="h-5 w-5" /></a>
                <a href="{{ route('login') }}" class="text-base font-semibold text-stitch underline decoration-stitch/40 decoration-dashed underline-offset-[6px] hover:decoration-stitch">Ya tengo cuenta: entrar al panel</a>
            </div>
            <ul class="mt-10 flex flex-wrap gap-x-6 gap-y-2 text-sm text-vinyl-200">
                <li class="flex items-center gap-2"><x-icon name="check" class="h-4 w-4 text-stitch" /> Apple Wallet y Google Wallet</li>
                <li class="flex items-center gap-2"><x-icon name="check" class="h-4 w-4 text-stitch" /> Sello escaneando un QR</li>
                <li class="flex items-center gap-2"><x-icon name="check" class="h-4 w-4 text-stitch" /> Sin apps que descargar</li>
            </ul>
        </div>

        {{-- La prueba: la tarjeta real del producto, sellable aquí mismo --}}
        <div class="relative" data-demo>
            <div class="bp-stitch rounded-[1.6rem] p-3 sm:p-4">
                <x-loyalty-card :shop="$sample" customer-name="Tu cliente" class="!max-w-none" />
            </div>
            <div class="mt-5 flex items-center justify-between gap-4 px-1">
                <p class="text-sm text-vinyl-100" data-demo-status aria-live="polite">Pruébalo: así sella tu barbero.</p>
                <button type="button" data-demo-stamp class="bp-plate !px-5 !py-2 !text-base">
                    <x-icon name="scan" class="h-5 w-5" /> <span data-demo-label>Sellar</span>
                </button>
            </div>
        </div>
    </div>
</header>

{{-- CÓMO FUNCIONA: la fila de huecos es la regla de la página --}}
<section id="como-funciona" class="bg-pedal py-20 text-stitch sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
        <h2 class="max-w-3xl font-display text-5xl font-extrabold uppercase leading-[.9] text-white sm:text-6xl">Del mostrador al bolsillo del cliente</h2>
        <p class="mt-5 max-w-2xl text-lg text-stitch/80">Lo mismo que la tarjeta de cartón, con la diferencia de que nadie se la olvida en casa.</p>

        @php
            $steps = [
                ['qr', 'Escanea en el local', 'Imprime tu QR y ponlo en el mostrador. El cliente lo escanea con la cámara y crea su tarjeta o ve la suya.'],
                ['form', 'Nombre y contacto', 'Sin registrarse ni descargar nada: diez segundos y ya tiene su tarjeta.'],
                ['wallet', 'La guarda en el móvil', 'En Apple Wallet, Google Wallet o en la pantalla de inicio, según su teléfono.'],
                ['scan', 'Sello en un segundo', 'El barbero escanea el QR del cliente, que cambia cada 30 segundos para que no se pueda copiar.'],
                ['gift', 'Premio al completar', 'Tú decides cuántos sellos y qué regalas. Al completarla, se canjea desde el panel.'],
            ];
        @endphp
        <ol class="relative mt-16 grid gap-10 md:grid-cols-5 md:gap-6">
            <li aria-hidden="true" class="bp-stitch-x absolute left-[28px] right-[calc(20%-4px)] top-[27px] hidden md:block"></li>
            @foreach ($steps as $i => [$icon, $title, $text])
                <li class="relative flex gap-5 md:block">
                    <span @class([
                        'relative z-10 grid h-14 w-14 shrink-0 place-items-center rounded-full border-2',
                        'border-chrome-200 bg-chrome-200 text-pedal' => $i === 4,
                        'border-stitch/50 bg-pedal text-stitch' => $i !== 4,
                    ])><x-icon :name="$icon" /></span>
                    <div class="md:mt-6">
                        <h3 class="font-display text-2xl font-bold uppercase leading-none text-white">{{ $title }}</h3>
                        <p class="mt-2 text-[0.95rem] leading-relaxed text-stitch/75">{{ $text }}</p>
                    </div>
                </li>
            @endforeach
        </ol>
    </div>
</section>

{{-- EL PANEL --}}
<section id="panel" class="bg-floor py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
        <div class="grid gap-14 lg:grid-cols-2 lg:gap-20">
            <div>
                <h2 class="font-display text-5xl font-extrabold uppercase leading-[.9] sm:text-6xl">Para el que corta</h2>
                <p class="mt-4 max-w-md text-lg text-chrome-600">Pensado para sellar entre cliente y cliente, con las manos ocupadas.</p>
                <ul class="mt-8 divide-y divide-dashed divide-chrome-300 border-y border-dashed border-chrome-300">
                    @foreach ([
                        ['scan', 'Escáner con la cámara', 'Desde cualquier móvil o tablet: apunta al QR del cliente y listo.'],
                        ['clock', 'Sin trampas', 'Un sello por visita y tiempo mínimo entre sellos, configurable por barbería.'],
                    ] as [$icon, $title, $text])
                        <li class="flex gap-4 py-5">
                            <x-icon :name="$icon" class="mt-0.5 h-6 w-6 shrink-0 text-vinyl-600" />
                            <div><p class="font-semibold">{{ $title }}</p><p class="mt-1 text-chrome-600">{{ $text }}</p></div>
                        </li>
                    @endforeach
                </ul>
            </div>
            <div>
                <h2 class="font-display text-5xl font-extrabold uppercase leading-[.9] sm:text-6xl">Para el que lleva el negocio</h2>
                <p class="mt-4 max-w-md text-lg text-chrome-600">Un panel propio para cada barbería, en el móvil o en el ordenador.</p>
                <ul class="mt-8 divide-y divide-dashed divide-chrome-300 border-y border-dashed border-chrome-300">
                    @foreach ([
                        ['palette', 'Tu marca en la tarjeta', 'Logo, colores, número de sellos y premio, con vista previa en directo.'],
                        ['bell', 'Promociones y recordatorios', 'Un mensaje llega a la tarjeta de todos tus clientes, y quien lleva tiempo sin venir recibe un aviso.'],
                        ['users', 'Clientes y equipo', 'Historial de cada cliente, sumar o quitar sellos, y accesos para tus barberos.'],
                        ['gift', 'Invita a un amigo', 'Cada cliente tiene su código: el amigo empieza con sellos de regalo y quien invita gana cuando el amigo viene.'],
                    ] as [$icon, $title, $text])
                        <li class="flex gap-4 py-5">
                            <x-icon :name="$icon" class="mt-0.5 h-6 w-6 shrink-0 text-vinyl-600" />
                            <div><p class="font-semibold">{{ $title }}</p><p class="mt-1 text-chrome-600">{{ $text }}</p></div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>

        <div class="mt-20 grid gap-8 rounded-2xl bg-white p-7 ring-1 ring-black/5 sm:p-10 md:grid-cols-[1fr_2fr] md:items-center">
            <h2 class="font-display text-4xl font-extrabold uppercase leading-[.9]">En cualquier móvil</h2>
            <dl class="grid gap-6 sm:grid-cols-3">
                <div><dt class="font-semibold">Apple Wallet</dt><dd class="mt-1 text-sm text-chrome-600">En iPhone, con avisos en la pantalla de bloqueo al acercarse a la barbería.</dd></div>
                <div><dt class="font-semibold">Google Wallet</dt><dd class="mt-1 text-sm text-chrome-600">En Android, se actualiza sola con cada sello.</dd></div>
                <div><dt class="font-semibold">Tarjeta web</dt><dd class="mt-1 text-sm text-chrome-600">Siempre disponible, también sin Wallet: se añade a la pantalla de inicio.</dd></div>
            </dl>
        </div>
    </div>
</section>

{{-- SOLICITUD: cierre sobre el tapizado --}}
<section id="solicitud" class="bp-upholstery on-vinyl py-20 sm:py-28">
    <div class="mx-auto grid max-w-6xl gap-12 px-5 sm:px-8 lg:grid-cols-[1fr_1.1fr] lg:gap-20">
        <div>
            <h2 class="font-display text-5xl font-extrabold uppercase leading-[.9] text-white sm:text-6xl">Ponlo en tu barbería</h2>
            <p class="mt-5 max-w-md text-lg leading-relaxed text-vinyl-100">Déjanos tus datos y te escribimos para darte de alta. Recibirás un enlace para entrar a tu panel, poner tu logo y empezar a sellar.</p>
        </div>

        <div class="rounded-2xl bg-white p-6 text-pedal shadow-[0_24px_60px_-24px_rgba(0,0,0,.6)] sm:p-8">
            @if (session('requested'))
                <div class="flex gap-4" role="status">
                    <span class="grid h-12 w-12 shrink-0 place-items-center rounded-full bg-vinyl-600 text-white"><x-icon name="check" /></span>
                    <div>
                        <p class="font-display text-3xl font-extrabold uppercase leading-none">Recibido</p>
                        <p class="mt-2 text-chrome-600">Te contactaremos en el teléfono o email que nos has dejado.</p>
                    </div>
                </div>
            @else
                <form method="POST" action="{{ route('access-request.store') }}" class="grid gap-4 sm:grid-cols-2" novalidate>
                    @csrf
                    <div class="hidden" aria-hidden="true"><label>Web <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
                    <div>
                        <label for="r-name" class="text-sm font-semibold">Tu nombre</label>
                        <input id="r-name" name="name" required maxlength="80" autocomplete="name" value="{{ old('name') }}" class="bp-input mt-1 block w-full">
                        <x-input-error :messages="$errors->get('name')" class="mt-1" />
                    </div>
                    <div>
                        <label for="r-shop" class="text-sm font-semibold">Barbería</label>
                        <input id="r-shop" name="shop_name" required maxlength="80" autocomplete="organization" value="{{ old('shop_name') }}" class="bp-input mt-1 block w-full">
                        <x-input-error :messages="$errors->get('shop_name')" class="mt-1" />
                    </div>
                    <div>
                        <label for="r-contact" class="text-sm font-semibold">Teléfono o email</label>
                        <input id="r-contact" name="contact" required maxlength="120" autocomplete="tel" value="{{ old('contact') }}" class="bp-input mt-1 block w-full">
                        <x-input-error :messages="$errors->get('contact')" class="mt-1" />
                    </div>
                    <div>
                        <label for="r-city" class="text-sm font-semibold">Ciudad <span class="font-normal text-chrome-500">(opcional)</span></label>
                        <input id="r-city" name="city" maxlength="80" autocomplete="address-level2" value="{{ old('city') }}" class="bp-input mt-1 block w-full">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="r-msg" class="text-sm font-semibold">¿Algo que debamos saber? <span class="font-normal text-chrome-500">(opcional)</span></label>
                        <textarea id="r-msg" name="message" rows="3" maxlength="500" class="bp-input mt-1 block w-full">{{ old('message') }}</textarea>
                    </div>
                    <label class="flex items-start gap-2.5 text-sm text-chrome-600 sm:col-span-2">
                        <input type="checkbox" name="consent" value="1" @checked(old('consent')) class="mt-0.5 rounded border-chrome-300 text-vinyl-600 focus:ring-vinyl-500">
                        <span>Acepto que BarberPass use estos datos solo para contactarme sobre el alta (<a href="{{ route('privacy') }}" class="underline">privacidad</a>).</span>
                    </label>
                    <x-input-error :messages="$errors->get('consent')" class="sm:col-span-2" />
                    <button class="bp-btn !py-3 !text-base sm:col-span-2">Enviar solicitud</button>
                </form>
            @endif
        </div>
    </div>
</section>

<footer class="bg-pedal py-10 text-sm text-stitch/60">
    <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-5 sm:px-8">
        <x-wordmark size="sm" />
        <nav class="flex gap-6">
            <a href="{{ route('privacy') }}" class="hover:text-stitch">Privacidad</a>
            <a href="{{ route('login') }}" class="hover:text-stitch">Entrar al panel</a>
        </nav>
    </div>
</footer>
</body>
</html>
