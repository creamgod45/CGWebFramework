import { defineConfig } from 'vitepress';
import { withMermaid } from 'vitepress-plugin-mermaid';

const quickStart = [
    {
        text: '快速上手',
        items: [
            { text: '安裝與啟動', link: '/quick-start/' },
            { text: '第一個 Linker 元件', link: '/quick-start/first-component' },
            { text: '第一個 renderBlade 區塊', link: '/quick-start/render-blade' },
        ],
    },
    {
        text: '實作教學',
        items: [
            { text: '總覽', link: '/tutorials/' },
            { text: '可搜尋的客戶列表', link: '/tutorials/searchable-list' },
            { text: '多步驟精靈', link: '/tutorials/wizard' },
        ],
    },
];

const concepts = [
    {
        text: '核心觀念',
        items: [
            { text: '心智模型', link: '/guide/mental-model' },
        ],
    },
    {
        text: 'renderBlade',
        items: [
            { text: '概觀', link: '/render-blade/' },
            { text: '物件與允許清單', link: '/render-blade/objects' },
            { text: '客戶端狀態', link: '/render-blade/state' },
            { text: '宣告式綁定', link: '/render-blade/bindings' },
            { text: '向伺服器要片段', link: '/render-blade/fragments' },
            { text: '情境食譜', link: '/render-blade/recipes' },
            { text: '疑難排解', link: '/render-blade/troubleshooting' },
        ],
    },
    {
        text: 'Linker',
        items: [
            { text: '概觀', link: '/linker/' },
            { text: '模板屬性', link: '/linker/attributes' },
            { text: '回應與動作', link: '/linker/actions' },
            { text: 'Stateful 與 Stateless', link: '/linker/modes' },
            { text: '存取控制', link: '/linker/access-control' },
            { text: '錯誤處理', link: '/linker/errors' },
        ],
    },
];

export default withMermaid(defineConfig({
    // GitHub Pages 的專案站網址是 https://<user>.github.io/<repo>/，所以要有 base。
    // 本機 dev 不設 WIKI_BASE 就是 '/'；CI 會帶 /CGWebFramework/。
    base: process.env.WIKI_BASE || '/',
    lang: 'zh-TW',
    title: 'CG Web Framework',
    description: 'renderBlade + Linker 使用教學',
    cleanUrls: true,
    lastUpdated: true,

    themeConfig: {
        nav: [
            { text: '快速上手', link: '/quick-start/', activeMatch: '^/(quick-start|tutorials)/' },
            { text: '介紹', link: '/intro/', activeMatch: '^/intro/' },
            { text: '學習概念', link: '/guide/mental-model', activeMatch: '^/(guide|render-blade|linker)/' },
            { text: '比較其他框架', link: '/compare/', activeMatch: '^/compare/' },
            { text: '安全實踐', link: '/security/', activeMatch: '^/security/' },
            { text: '進階', link: '/advanced/', activeMatch: '^/advanced/' },
        ],

        sidebar: {
            '/quick-start/': quickStart,
            '/tutorials/': quickStart,
            '/intro/': [
                {
                    text: '介紹',
                    items: [
                        { text: '這是什麼', link: '/intro/' },
                        { text: '已知的取捨', link: '/intro/tradeoffs' },
                    ],
                },
            ],
            '/guide/': concepts,
            '/render-blade/': concepts,
            '/linker/': concepts,
            '/compare/': [
                {
                    text: '比較其他框架',
                    items: [
                        { text: '總覽', link: '/compare/' },
                        { text: 'vs Livewire', link: '/compare/livewire' },
                        { text: 'vs htmx / Hotwire', link: '/compare/htmx-hotwire' },
                        { text: 'vs Inertia / SPA + API', link: '/compare/spa' },
                    ],
                },
            ],
            '/security/': [
                {
                    text: '安全實踐',
                    items: [
                        { text: '信任邊界', link: '/security/' },
                        { text: '伺服器端把關', link: '/security/server' },
                        { text: '前端與 XSS', link: '/security/client' },
                        { text: '部署與營運', link: '/security/deployment' },
                        { text: '審查檢查表', link: '/security/checklist' },
                    ],
                },
            ],
            '/advanced/': [
                {
                    text: '進階篇幅',
                    items: [
                        { text: '總覽', link: '/advanced/' },
                        { text: 'Table：隱藏模板與重複結構', link: '/advanced/table-repeat' },
                        { text: '動作監聽與觸發', link: '/advanced/triggers' },
                        { text: '圖表（amCharts）', link: '/advanced/chart' },
                        { text: '指令操作', link: '/advanced/commands' },
                        { text: 'Action 控管', link: '/advanced/actions' },
                        { text: '時序執行方式', link: '/advanced/timing' },
                    ],
                },
                {
                    text: '附錄',
                    items: [
                        { text: '屬性速查表', link: '/advanced/reference' },
                    ],
                },
            ],
        },

        outline: { level: [2, 3], label: '本頁目錄' },
        docFooter: { prev: '上一頁', next: '下一頁' },
        lastUpdatedText: '最後更新',
        search: { provider: 'local' },
        socialLinks: [
            { icon: 'github', link: 'https://github.com/creamgod45/CGWebFramework' },
        ],
    },

    mermaid: {},
}));
