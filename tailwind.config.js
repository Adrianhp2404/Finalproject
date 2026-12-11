import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.js',
    ],

    theme: {
        extend: {
            // Fuentes del sistema: sin peticiones a terceros (RGPD) y carga instantánea.
            // Fuentes autoalojadas (resources/fonts): sin peticiones a terceros (RGPD).
            fontFamily: {
                sans: ['Figtree', 'ui-sans-serif', 'system-ui', '-apple-system', 'Segoe UI', ...defaultTheme.fontFamily.sans],
                display: ['"Big Shoulders Display"', 'Impact', 'sans-serif'],
            },
            // Mundo "sillón de barbero": vinilo granate, cromo, pespunte marfil y reposapiés negro.
            colors: {
                vinyl: {
                    50: '#FBF3F4',
                    100: '#F4E1E4',
                    200: '#E6BCC3',
                    300: '#CF8794',
                    400: '#A8485A',
                    500: '#8A2236',
                    600: '#6B1626',
                    700: '#561120',
                    800: '#4A0F1A',
                    900: '#2E0910',
                },
                chrome: {
                    50: '#F7F8F9',
                    100: '#ECEEF0',
                    200: '#D9DDE1',
                    300: '#BCC2C8',
                    400: '#8E969E',
                    500: '#646C74',
                    600: '#4A5158',
                },
                stitch: '#EADFCB',
                pedal: '#140B0D',
                // Fondo de trabajo de los paneles: gris cálido muy claro.
                floor: '#F3F1EF',
            },
        },
    },

    plugins: [forms],
};
