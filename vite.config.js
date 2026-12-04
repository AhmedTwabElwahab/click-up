import path from 'node:path';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

function frappeGanttCssPlugin() {
    const compiledCss = path.resolve(process.cwd(), 'node_modules/frappe-gantt/dist/frappe-gantt.css');

    return {
        name: 'frappe-gantt-css-redirect',
        enforce: 'pre',
        resolveId(source, importer) {
            if (source === './gantt.scss' && importer && importer.includes('frappe-gantt')) {
                return compiledCss;
            }
            return null;
        },
    };
}

export default defineConfig({
    plugins: [
        frappeGanttCssPlugin(),
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
    ],
    build: {
        rollupOptions: {
            output: {
                manualChunks(id) {
                    if (id.includes('node_modules/pdfjs-dist')) return 'vendor-pdfjs';
                    if (id.includes('node_modules/@fullcalendar')) return 'vendor-fullcalendar';
                    if (id.includes('node_modules/frappe-gantt')) return 'vendor-gantt';
                    if (id.includes('node_modules/sortablejs')) return 'vendor-sortable';
                    if (id.includes('node_modules/pusher-js') || id.includes('node_modules/laravel-echo')) return 'vendor-realtime';
                    if (id.includes('node_modules/alpinejs')) return 'vendor-alpine';
                    return undefined;
                },
            },
        },
    },
});
