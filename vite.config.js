import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/domTransport/benchmark-page.js',
                'resources/js/domTransport/pos-page.js',
            ],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        tailwindcss(),
    ],
    // amCharts 的圖表引擎是動態載入；預先宣告可避免 dev server 第一次遇到時
    // 才重新打包依賴而讓第一張圖載入失敗（504 Outdated Optimize Dep）。
    optimizeDeps: {
        include: [
            'chart.js',
            'chartjs-adapter-date-fns',
            'chartjs-plugin-zoom',
            '@amcharts/amcharts5',
            '@amcharts/amcharts5/xy',
            '@amcharts/amcharts5/percent',
            '@amcharts/amcharts5/gantt',
            '@amcharts/amcharts5/plugins/exporting',
            '@amcharts/amcharts5/plugins/json',
            '@amcharts/amcharts5/themes/Animated',
            '@amcharts/amcharts5/themes/Dark',
            '@amcharts/amcharts5/themes/Responsive',
            '@amcharts/amcharts5/locales/zh_Hant',
            '@amcharts/amcharts5/locales/zh_Hans',
        ],
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
