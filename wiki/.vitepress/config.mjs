import { defineConfig } from 'vitepress';
import { withMermaid } from 'vitepress-plugin-mermaid';

/*
 * 兩個語系共用同一份結構：路徑相同，英文版放在 /en/ 底下。
 * 新增頁面時兩邊都要加，標題各自寫在 zh / en 欄位。
 */
const structure = {
    quickStart: [
        {
            zh: '快速上手', en: 'Quick Start',
            items: [
                ['quick-start/', '安裝與啟動', 'Install & Run'],
                ['quick-start/first-component', '第一個 Linker 元件', 'Your First Linker Component'],
                ['quick-start/render-blade', '第一個 renderBlade 區塊', 'Your First renderBlade Block'],
            ],
        },
        {
            zh: '實作教學', en: 'Tutorials',
            items: [
                ['tutorials/', '總覽', 'Overview'],
                ['tutorials/searchable-list', '可搜尋的客戶列表', 'Searchable Customer List'],
                ['tutorials/wizard', '多步驟精靈', 'Multi-step Wizard'],
            ],
        },
    ],
    intro: [
        {
            zh: '介紹', en: 'Introduction',
            items: [
                ['intro/', '這是什麼', 'What Is This'],
                ['intro/tradeoffs', '已知的取捨', 'Known Trade-offs'],
            ],
        },
    ],
    concepts: [
        {
            zh: '核心觀念', en: 'Core Ideas',
            items: [
                ['guide/mental-model', '心智模型', 'Mental Model'],
            ],
        },
        {
            zh: 'renderBlade', en: 'renderBlade',
            items: [
                ['render-blade/', '概觀', 'Overview'],
                ['render-blade/objects', '物件與允許清單', 'Objects & Allow Lists'],
                ['render-blade/state', '客戶端狀態', 'Client State'],
                ['render-blade/bindings', '宣告式綁定', 'Declarative Bindings'],
                ['render-blade/fragments', '向伺服器要片段', 'Fetching Fragments'],
                ['render-blade/recipes', '情境食譜', 'Recipes'],
                ['render-blade/troubleshooting', '疑難排解', 'Troubleshooting'],
            ],
        },
        {
            zh: 'Linker', en: 'Linker',
            items: [
                ['linker/', '概觀', 'Overview'],
                ['linker/attributes', '模板屬性', 'Template Attributes'],
                ['linker/actions', '回應與動作', 'Responses & Actions'],
                ['linker/modes', 'Stateful 與 Stateless', 'Stateful vs Stateless'],
                ['linker/access-control', '存取控制', 'Access Control'],
                ['linker/errors', '錯誤處理', 'Error Handling'],
            ],
        },
    ],
    // components/ 底下的頁面由 scripts/wiki-components/generate.php 產生，不要手改
    components: [
        {
            zh: '元件', en: 'Components',
            items: [
                ['components/', '元件總覽', 'Overview'],
            ],
        },
        {
            zh: '分類', en: 'Categories',
            items: [
                ['components/primitive', '基礎呈現', 'Primitives'],
                ['components/action', '動作', 'Actions'],
                ['components/field', '輸入欄位', 'Form Fields'],
                ['components/data', '資料組合', 'Data'],
                ['components/feedback', '回饋', 'Feedback'],
                ['components/navigation', '導覽', 'Navigation'],
                ['components/status', '狀態與流程', 'Status & Progress'],
                ['components/content', '內容與媒體', 'Content & Media'],
                ['components/overlay', '浮動介面', 'Overlays'],
                ['components/structure', '頁面結構', 'Page Structure'],
                ['components/accessibility', '可及性', 'Accessibility'],
            ],
        },
    ],
    compare: [
        {
            zh: '比較其他框架', en: 'Comparisons',
            items: [
                ['compare/', '總覽', 'Overview'],
                ['compare/livewire', 'vs Livewire', 'vs Livewire'],
                ['compare/htmx-hotwire', 'vs htmx / Hotwire', 'vs htmx / Hotwire'],
                ['compare/spa', 'vs Inertia / SPA + API', 'vs Inertia / SPA + API'],
            ],
        },
    ],
    security: [
        {
            zh: '安全實踐', en: 'Security Practices',
            items: [
                ['security/', '信任邊界', 'Trust Boundaries'],
                ['security/server', '伺服器端把關', 'Server-side Checks'],
                ['security/client', '前端與 XSS', 'Front End & XSS'],
                ['security/deployment', '部署與營運', 'Deployment & Operations'],
                ['security/checklist', '審查檢查表', 'Review Checklist'],
            ],
        },
    ],
    advanced: [
        {
            zh: '進階篇幅', en: 'Advanced',
            items: [
                ['advanced/', '總覽', 'Overview'],
                ['advanced/table', 'Table 資料表（篩選、分組、彙總、公式）', 'Tables (filters, groups, summaries, formulas)'],
                ['advanced/table-repeat', 'Table：隱藏模板與重複結構', 'Tables: Hidden Templates & Repeats'],
                ['advanced/triggers', '動作監聽與觸發', 'Triggers & Listeners'],
                ['advanced/chart', '圖表（amCharts）', 'Charts (amCharts)'],
                ['advanced/commands', '指令操作', 'Artisan Commands'],
                ['advanced/actions', 'Action 控管', 'Governing Actions'],
                ['advanced/timing', '時序執行方式', 'Execution Order'],
            ],
        },
        {
            // advanced/api/ 底下的頁面由 scripts/wiki-components/generate.php 產生，不要手改
            zh: 'cg-components API 字典', en: 'cg-components API Dictionary',
            items: [
                ['advanced/api/', '字典總覽與類別索引', 'Overview & Class Index'],
                ['advanced/api/core', '核心類別', 'Core Classes'],
                ['advanced/api/components', '元件類別', 'Component Classes'],
                ['advanced/api/helpers', '輔助節點', 'Helper Nodes'],
                ['advanced/api/methods', '方法索引', 'Method Index'],
            ],
        },
        {
            zh: '附錄', en: 'Appendix',
            items: [
                ['advanced/reference', '屬性速查表', 'Attribute Cheat Sheet'],
            ],
        },
    ],
};

function sidebarFor(lang, prefix) {
    const build = (groups) => groups.map((group) => ({
        text: group[lang],
        items: group.items.map(([path, zh, en]) => ({
            text: lang === 'zh' ? zh : en,
            link: prefix + path,
        })),
    }));

    const quickStart = build(structure.quickStart);
    const concepts = build(structure.concepts);

    return {
        [prefix + 'quick-start/']: quickStart,
        [prefix + 'tutorials/']: quickStart,
        [prefix + 'intro/']: build(structure.intro),
        [prefix + 'guide/']: concepts,
        [prefix + 'render-blade/']: concepts,
        [prefix + 'linker/']: concepts,
        [prefix + 'components/']: build(structure.components),
        [prefix + 'compare/']: build(structure.compare),
        [prefix + 'security/']: build(structure.security),
        [prefix + 'advanced/']: build(structure.advanced),
    };
}

function navFor(lang, prefix) {
    const t = (zh, en) => (lang === 'zh' ? zh : en);
    const p = prefix.replace(/\/$/, '');

    return [
        { text: t('快速上手', 'Quick Start'), link: prefix + 'quick-start/', activeMatch: `^${p}/(quick-start|tutorials)/` },
        { text: t('介紹', 'Introduction'), link: prefix + 'intro/', activeMatch: `^${p}/intro/` },
        { text: t('學習概念', 'Concepts'), link: prefix + 'guide/mental-model', activeMatch: `^${p}/(guide|render-blade|linker)/` },
        { text: t('元件', 'Components'), link: prefix + 'components/', activeMatch: `^${p}/components/` },
        { text: t('比較其他框架', 'Comparisons'), link: prefix + 'compare/', activeMatch: `^${p}/compare/` },
        { text: t('安全實踐', 'Security'), link: prefix + 'security/', activeMatch: `^${p}/security/` },
        { text: t('進階', 'Advanced'), link: prefix + 'advanced/', activeMatch: `^${p}/advanced/` },
    ];
}

export default withMermaid(defineConfig({
    // GitHub Pages 的專案站網址是 https://<user>.github.io/<repo>/，所以要有 base。
    // 本機 dev 不設 WIKI_BASE 就是 '/'；CI 會帶 /CGWebFramework/。
    base: process.env.WIKI_BASE || '/',
    title: 'CG Web Framework',
    cleanUrls: true,
    lastUpdated: true,

    locales: {
        root: {
            label: '繁體中文',
            lang: 'zh-TW',
            description: 'renderBlade + Linker 使用教學',
            themeConfig: {
                nav: navFor('zh', '/'),
                sidebar: sidebarFor('zh', '/'),
                outline: { level: [2, 3], label: '本頁目錄' },
                docFooter: { prev: '上一頁', next: '下一頁' },
                lastUpdatedText: '最後更新',
                langMenuLabel: '切換語言',
                returnToTopLabel: '回到頂端',
                sidebarMenuLabel: '選單',
                darkModeSwitchLabel: '外觀',
            },
        },
        en: {
            label: 'English',
            lang: 'en-US',
            link: '/en/',
            description: 'A guide to renderBlade + Linker',
            themeConfig: {
                nav: navFor('en', '/en/'),
                sidebar: sidebarFor('en', '/en/'),
                outline: { level: [2, 3], label: 'On this page' },
                docFooter: { prev: 'Previous', next: 'Next' },
                lastUpdatedText: 'Last updated',
            },
        },
    },

    themeConfig: {
        search: {
            provider: 'local',
            options: {
                locales: {
                    root: {
                        translations: {
                            button: { buttonText: '搜尋', buttonAriaLabel: '搜尋' },
                            modal: {
                                noResultsText: '找不到結果',
                                resetButtonTitle: '清除',
                                footer: { selectText: '選擇', navigateText: '切換', closeText: '關閉' },
                            },
                        },
                    },
                },
            },
        },
        socialLinks: [
            { icon: 'github', link: 'https://github.com/creamgod45/CGWebFramework' },
        ],
    },

    mermaid: {},
}));
