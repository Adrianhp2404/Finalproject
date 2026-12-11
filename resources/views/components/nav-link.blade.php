@props(['active'])
<a {{ $attributes->merge(['class' => 'relative inline-flex items-center px-3 text-sm font-semibold transition-colors '.(($active ?? false)
    ? 'text-white after:absolute after:inset-x-3 after:bottom-0 after:h-[3px] after:rounded-t after:bg-chrome-200'
    : 'text-vinyl-200 hover:text-white')]) }} @if ($active ?? false) aria-current="page" @endif>
    {{ $slot }}
</a>
