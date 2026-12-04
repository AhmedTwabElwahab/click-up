/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './resources/**/*.blade.php',
        './resources/**/*.js',
        './app/Domains/**/*.php',
    ],
    theme: {
        extend: {
            fontFamily: {
                sans: ['Inter', 'ui-sans-serif', 'system-ui', '-apple-system', 'sans-serif'],
            },
            colors: {
                brand: {
                    50: '#EEF0FF',
                    100: '#E0E3FF',
                    200: '#DCDFFC',
                    500: '#6366F1',
                    600: '#5B5CE6',
                    700: '#4A4BD4',
                },
                surface: {
                    DEFAULT: '#FFFFFF',
                    sidebar: '#FAFAFC',
                    subtle: '#F8F9FB',
                    muted: '#F4F5F8',
                    hover: '#F2F3F7',
                },
                line: {
                    DEFAULT: '#ECEEF2',
                    strong: '#E2E5EC',
                    subtle: '#F1F2F6',
                },
                ink: {
                    primary: '#111827',
                    secondary: '#374151',
                    muted: '#6B7280',
                    faint: '#8B92A5',
                },
                status: {
                    todoBg: '#F1F2F6',
                    todoText: '#4B5565',
                    todoDot: '#8B92A5',
                    progressBg: '#EEF0FF',
                    progressText: '#4F46E5',
                    progressDot: '#5B5CE6',
                    completeBg: '#E8F8F0',
                    completeText: '#059669',
                    completeDot: '#10B981',
                },
                priority: {
                    urgent: '#DC2626',
                    high: '#C2610C',
                    normal: '#64748B',
                    low: '#94A3B8',
                },
                tag: {
                    designBg: '#F3EFFF',
                    designText: '#6D4AFF',
                    engBg: '#F1F3F6',
                    engText: '#475467',
                    contentBg: '#E6F7F1',
                    contentText: '#0F766E',
                },
                proofing: {
                    canvas: '#161B29',
                    bar: '#111622',
                    control: '#22293A',
                    border: '#2E374C',
                },
            },
            fontSize: {
                '2xs': ['0.6875rem', { lineHeight: '1rem' }],
                13: ['0.8125rem', { lineHeight: '1.25rem' }],
                '13.5': ['0.84375rem', { lineHeight: '1.25rem' }],
                'page-title': ['1.5rem', { lineHeight: '2rem', letterSpacing: '-0.02em', fontWeight: '600' }],
            },
            spacing: {
                sidebar: '15.25rem',
                topbar: '3.25rem',
            },
            borderRadius: {
                card: '0.625rem',
            },
            boxShadow: {
                card: '0 1px 2px 0 rgba(16, 24, 40, 0.04)',
                pill: '0 1px 2px 0 rgba(16, 24, 40, 0.05)',
                modal: '0 24px 56px -12px rgba(15, 23, 42, 0.24)',
            },
        },
    },
    plugins: [],
};
