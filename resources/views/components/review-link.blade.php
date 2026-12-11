@props(['shop'])
{{-- Invitación a dejar una reseña positiva. Solo aparece si la barbería ha puesto su enlace. --}}
@if ($shop->review_url)
    <section {{ $attributes->merge(['class' => 'rounded-2xl bg-white p-5 shadow-sm']) }}>
        <h2 class="font-semibold">¿Te gusta {{ $shop->name }}?</h2>
        <p class="mt-1 text-sm text-stone-600">Tu reseña nos ayuda muchísimo. ¡Solo te lleva un minuto!</p>
        <a href="{{ $shop->review_url }}" rel="noopener noreferrer nofollow" target="_blank"
           class="mt-3 flex w-full items-center justify-center gap-2 rounded-xl px-4 py-3 font-semibold shadow"
           style="background: {{ $shop->accent_color }}; color: {{ $shop->bg_color }};">
            <span aria-hidden="true">★★★★★</span> Déjanos tu reseña
        </a>
    </section>
@endif
