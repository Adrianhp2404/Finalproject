@props(['shop' => null, 'title' => null, 'manifest' => null])
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="referrer" content="strict-origin-when-cross-origin">
    <title>{{ $title ?? ($shop?->name ?? config('app.name')) }}</title>
    @if ($shop)
        <meta name="theme-color" content="{{ $shop->bg_color }}">
        <link rel="icon" type="image/png" href="{{ route('brand.icon', ['barbershop' => $shop, 'size' => 192, 'v' => $shop->updated_at?->timestamp]) }}">
        <link rel="apple-touch-icon" href="{{ route('brand.icon', ['barbershop' => $shop, 'size' => 180, 'v' => $shop->updated_at?->timestamp]) }}">
    @endif
    @if ($manifest)
        <link rel="manifest" href="{{ $manifest }}">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/public.js'])
</head>
<body class="pb-body min-h-dvh bg-stone-100 text-stone-900 antialiased font-sans"
      @if ($shop) style="--shop-bg: {{ $shop->bg_color }}; --shop-fg: {{ $shop->fg_color }}; --shop-accent: {{ $shop->accent_color }}; background: linear-gradient(180deg, {{ $shop->bg_color }} 0 220px, #f5f5f4 220px);" @endif>
    <main class="pb-stagger mx-auto w-full max-w-md px-4 pb-10 pt-[max(1.5rem,env(safe-area-inset-top))]">
        @if ($errors->has('session'))
            <div class="bp-flash mb-4 rounded-xl bg-amber-50 p-3 text-sm text-amber-900" role="alert">{{ $errors->first('session') }}</div>
        @endif
        {{ $slot }}
    </main>
    <footer class="pb-6 text-center text-xs text-stone-400">
        <a href="{{ route('privacy') }}" class="underline">Privacidad</a> · Tarjeta digital por {{ config('app.name') }}
    </footer>
</body>
</html>
