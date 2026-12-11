@props(['title' => 'Instala la app', 'text' => 'Tu tarjeta en la pantalla de inicio, como una app.'])
{{-- Botón «Instalar app» (PWA). Lo muestra el JS solo si se puede instalar o si es iPhone/iPad. --}}
<div {{ $attributes->merge(['class' => 'hidden rounded-2xl bg-white p-4 shadow-sm']) }} data-install-app>
    <div class="flex items-center justify-between gap-3">
        <div>
            <p class="font-semibold">{{ $title }}</p>
            <p class="text-xs text-stone-500">{{ $text }}</p>
        </div>
        <button type="button" data-install-button class="shrink-0 rounded-xl bg-stone-900 px-4 py-2 text-sm font-semibold text-white">Instalar</button>
    </div>
    <ol data-install-ios class="mt-3 hidden list-decimal space-y-1 pl-5 text-sm text-stone-700">
        <li>Abre esta página en <strong>Safari</strong>.</li>
        <li>Pulsa el botón <strong>Compartir</strong> (el cuadrado con la flecha hacia arriba).</li>
        <li>Elige <strong>«Añadir a pantalla de inicio»</strong> y pulsa <strong>Añadir</strong>.</li>
    </ol>
    <p data-install-other class="mt-3 hidden text-sm text-stone-700">
        En el menú del navegador (⋮) elige <strong>«Instalar aplicación»</strong> o <strong>«Añadir a pantalla de inicio»</strong>.
    </p>
</div>
