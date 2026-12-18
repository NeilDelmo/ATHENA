import defaultTheme from 'tailwindcss/defaultTheme';
import colors from 'tailwindcss/colors';
import forms from '@tailwindcss/forms';

// Existing views use the light steps of both accent scales for outlines,
// badges and dark-mode labels. Keep those surfaces neutral across roles.
const neutralTints = {
    50: colors.slate[50],
    100: colors.slate[100],
    200: colors.slate[200],
    300: colors.slate[300],
};

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: 'class',

    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/research-assistant-markdown.js',
        './resources/js/proposal-conflict-recovery.js',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Plus Jakarta Sans', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                red: neutralTints,
                rose: { ...neutralTints, 400: colors.slate[300], 500: colors.red[600] },
                brand: {
                    DEFAULT: '#7A0019',
                    soft: '#9F1239',
                    wash: '#E8EDF3',
                },
            },
            boxShadowColor: { red: colors.slate },
            boxShadow: {
                bubble: '0 24px 48px -28px rgba(15, 23, 42, 0.22)',
                'bubble-sm': '0 12px 28px -18px rgba(15, 23, 42, 0.18)',
                'bubble-lg': '0 32px 64px -32px rgba(15, 23, 42, 0.24)',
            },
            keyframes: {
                'pop-in': {
                    '0%': { transform: 'scale(0.92)', opacity: '0.4' },
                    '100%': { transform: 'scale(1)', opacity: '1' },
                },
            },
            animation: {
                'pop-in': 'pop-in 0.25s ease-out',
            },
        },
    },

    plugins: [forms],
};
