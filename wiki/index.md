---
layout: home

hero:
  name: CG Web Framework
  text: renderBlade + Linker
  tagline: 用 PHP 與 Blade 寫互動。狀態不往返、不做 DOM diff，模組端的 JavaScript 是零行。
  actions:
    - theme: brand
      text: 快速上手
      link: /quick-start/
    - theme: alt
      text: 這是什麼
      link: /intro/

features:
  - icon: 🚀
    title: 快速上手
    details: 五分鐘跑起來，寫出第一個 Linker 元件與第一個 renderBlade 區塊，再跟著兩篇實作教學做完整模組。
    link: /quick-start/
  - icon: 🧭
    title: 介紹
    details: 兩個主張：狀態不往返、不做 DOM diff。它解決什麼、刻意不做什麼。
    link: /intro/
  - icon: 🧠
    title: 學習概念
    details: 心智模型、render 物件、客戶端狀態、宣告式綁定、Linker 屬性與回應、兩種模式。
    link: /guide/mental-model
  - icon: 🧱
    title: 元件
    details: 61 個內建元件的說明、可用選項與可直接複製的範例，從按鈕、表單欄位到表格、圖表與對話框。
    link: /components/
  - icon: ⚖️
    title: 比較其他框架
    details: 與 Livewire、htmx / Hotwire、Inertia / SPA + API 的差異與各自適合的場景。
    link: /compare/
  - icon: 🛡️
    title: 安全實踐
    details: 信任邊界、伺服器端把關、XSS 防線、部署設定與 code review 檢查表。
    link: /security/
  - icon: 🧩
    title: 進階篇幅
    details: Table 隱藏模板與 dom.repeat、動作監聽觸發、amCharts 圖表、指令操作、Action 控管、時序執行。
    link: /advanced/
---

::: warning 實驗性框架
這不是一個可以裝的套件。它活在這個應用裡面，API 還在動，沒有發版、沒有向後相容承諾。
:::
