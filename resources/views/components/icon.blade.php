@props(['name'])
{{-- Iconos de trazo propio, mismo grosor en todo el producto. --}}
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" {{ $attributes->merge(['class' => 'h-6 w-6']) }}>
@switch($name)
    @case('qr')<path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4z"/><path d="M14 14h2.5v2.5H14zM17.5 17.5H20V20h-2.5zM14 20h2M20 14v2"/>@break
    @case('form')<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h3"/>@break
    @case('wallet')<rect x="3" y="6" width="18" height="13" rx="2.5"/><path d="M3 10h18M7 3.5h10"/><circle cx="16.5" cy="14.5" r="1.2" fill="currentColor"/>@break
    @case('stamp')<path d="M9 3h6v5l2 3H7l2-3z"/><path d="M5 11h14v4H5zM7 19h10"/>@break
    @case('palette')<path d="M12 3a9 9 0 1 0 0 18c1.2 0 1.8-.8 1.8-1.7 0-1.3-1-1.6-1-2.7 0-1 .8-1.6 1.8-1.6H17a4 4 0 0 0 4-4C21 6.6 17 3 12 3z"/><circle cx="7.5" cy="11" r="1" fill="currentColor"/><circle cx="10" cy="7" r="1" fill="currentColor"/><circle cx="15" cy="7.5" r="1" fill="currentColor"/>@break
    @case('users')<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.4 3.4-5.5 6.5-5.5s5.7 2.1 6.5 5.5M16 4.8a3.4 3.4 0 0 1 0 6.4M18.5 14.8c1.5.9 2.6 2.6 3 5.2"/>@break
    @case('bell')<path d="M6 16V11a6 6 0 1 1 12 0v5l1.5 2h-15z"/><path d="M10 20.5a2 2 0 0 0 4 0"/>@break
    @case('gift')<rect x="3.5" y="9" width="17" height="4" rx="1"/><path d="M5 13v7.5h14V13M12 9v11.5M12 9c-1.5-3.5-5.5-4.5-5.5-2 0 1.6 2.5 2 5.5 2zm0 0c1.5-3.5 5.5-4.5 5.5-2 0 1.6-2.5 2-5.5 2z"/>@break
    @case('clock')<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>@break
    @case('shield')<path d="M12 3l7.5 3v5.5c0 4.6-3.2 8.2-7.5 9.5-4.3-1.3-7.5-4.9-7.5-9.5V6z"/><path d="M9 12l2 2 4-4"/>@break
    @case('scan')<path d="M4 8V5.5A1.5 1.5 0 0 1 5.5 4H8M16 4h2.5A1.5 1.5 0 0 1 20 5.5V8M20 16v2.5a1.5 1.5 0 0 1-1.5 1.5H16M8 20H5.5A1.5 1.5 0 0 1 4 18.5V16M4 12h16"/>@break
    @case('chart')<path d="M4 20h16M7 16v-5M12 16V7M17 16v-8"/>@break
    @case('arrow')<path d="M5 12h14M13 6l6 6-6 6"/>@break
    @case('check')<path d="M5 12.5l4.5 4.5L19 7.5"/>@break
    @case('store')<path d="M4 9.5V20h16V9.5M3 9.5l2-5.5h14l2 5.5c0 1.4-1.2 2.5-2.6 2.5-1.4 0-2.4-1.1-2.4-2.5 0 1.4-1.1 2.5-2.5 2.5S11 10.9 11 9.5c0 1.4-1.1 2.5-2.5 2.5S6 10.9 6 9.5c0 1.4-1.1 2.5-2.5 2.5"/><path d="M10 20v-5h4v5"/>@break
    @case('home')<path d="M4 11l8-7 8 7M6 9.5V20h12V9.5"/>@break
    @case('key')<circle cx="8" cy="15" r="4"/><path d="M11 12l8.5-8.5M16 7l2.5 2.5M14 9l2 2"/>@break
    @case('logout')<path d="M14 4h4.5A1.5 1.5 0 0 1 20 5.5v13a1.5 1.5 0 0 1-1.5 1.5H14M10 16l-4-4 4-4M6 12h10"/>@break
    @case('menu')<path d="M4 7h16M4 12h16M4 17h16"/>@break
    @case('close')<path d="M6 6l12 12M18 6L6 18"/>@break
    @case('mail')<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3.5 6.5l8.5 6.5 8.5-6.5"/>@break
    @case('copy')<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5.5A1.5 1.5 0 0 0 14.5 4h-9A1.5 1.5 0 0 0 4 5.5v9A1.5 1.5 0 0 0 5.5 16H8"/>@break
    @case('phone')<path d="M5 4h3.5l1.5 4-2 1.5a11 11 0 0 0 6.5 6.5l1.5-2 4 1.5V19a1.5 1.5 0 0 1-1.6 1.5C10.6 20 4 13.4 3.5 5.6A1.5 1.5 0 0 1 5 4z"/>@break
    @case('pin')<path d="M12 21s-6.5-5.6-6.5-11a6.5 6.5 0 0 1 13 0c0 5.4-6.5 11-6.5 11z"/><circle cx="12" cy="10" r="2.3"/>@break
    @case('plus')<path d="M12 5v14M5 12h14"/>@break
@endswitch
</svg>
