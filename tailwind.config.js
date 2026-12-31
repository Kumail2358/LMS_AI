import containerQueries from '@tailwindcss/container-queries';
import forms from '@tailwindcss/forms';

// Version 3, because the pages were designed with it. Version 4 changes borders, rings and shadows.
/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './resources/views/**/*.blade.php',
        './resources/js/**/*.js',
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/tailwind.blade.php',
    ],
    // Pages build some class names from a colour, as in "text-{{ $color }}-700", which a search of the files can't see.
    safelist: [
        {
            pattern: /^(bg|text|border)-(slate|red|orange|amber|emerald|teal|blue|violet)-(50|100|200|600|700)$/,
            variants: ['hover'],
        },
        { pattern: /^ring-(red|amber|emerald|blue|violet)-500$/, variants: ['focus'] },
    ],
    theme: {
        extend: {
            colors: {
                primary: '#1A365D',
                'primary-light': '#2C5282',
                'primary-dark': '#102040',
                charcoal: '#2D2D2D',
                'bg-page': '#F3F4F6',
                surface: '#FFFFFF',
            },
            fontFamily: { display: ['Lexend', 'sans-serif'] },
        },
    },
    plugins: [forms, containerQueries],
};
