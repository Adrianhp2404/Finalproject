@props(['active'])
<a {{ $attributes->merge(['class' => 'block rounded-md px-3 py-2.5 text-base font-semibold '.(($active ?? false) ? 'bg-white/10 text-white' : 'text-vinyl-100 hover:bg-white/5')]) }} @if ($active ?? false) aria-current="page" @endif>
    {{ $slot }}
</a>
