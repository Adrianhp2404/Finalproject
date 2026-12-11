<button {{ $attributes->merge(['type' => 'submit', 'class' => 'bp-btn']) }}>
    {{ $slot }}
</button>
