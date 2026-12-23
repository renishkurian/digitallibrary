import forms from '@tailwindcss/forms';

// Colours live as RGB triplets in resources/css/app.css so both themes share these names.
const token = (name) => `rgb(var(--${name}) / <alpha-value>)`;

/** @type {import('tailwindcss').Config} */
export default {
    content: ['./resources/views/**/*.blade.php', './resources/js/**/*.{js,jsx}'],
    theme: {
        extend: {
            colors: {
                page: token('page'),
                surface: token('surface'),
                sunk: token('sunk'),
                line: token('line'),
                ink: token('ink'),
                muted: token('muted'),
                brand: { DEFAULT: token('brand'), ink: token('brand-ink') },
                accent: token('accent'),
                ok: token('ok'),
            },
            fontFamily: {
                sans: ['"Anek Latin Variable"', '"Anek Malayalam Variable"', 'system-ui', 'sans-serif'],
            },
        },
    },
    plugins: [forms({ strategy: 'class' })],
};
