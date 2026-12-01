@php
    $docs = config('cg-starter.docs_url');
    $github = config('cg-starter.github_url');
    $version = \Composer\InstalledVersions::getPrettyVersion('cg/component-framework') ?? 'dev';

    $features = [
        ['icon' => 'transport', 'title' => 'renderBlade', 'tag' => 'HTML 運輸',
         'text' => '向伺服器要一段 Blade 片段，整段換進畫面。沒有 diff 演算法，也就沒有 diff 要除錯。',
         'href' => $docs.'/render-blade/'],
        ['icon' => 'state', 'title' => 'state', 'tag' => '客戶端記憶',
         'text' => '展開、勾選、分頁這類操作狀態住在記憶體裡，用 data-state-* 宣告式上畫。',
         'href' => $docs.'/render-blade/state'],
        ['icon' => 'linker', 'title' => 'Linker', 'tag' => '業務往返',
         'text' => '狀態留在伺服器，前端只拿 uuid。只有標了 #[Computable] 的方法會被呼叫。',
         'href' => $docs.'/linker/'],
        ['icon' => 'component', 'title' => 'Component', 'tag' => '宣告式 UI',
         'text' => 'Component → Schema → Page → Cluster，用 PHP 組出整頁，每個節點都是 Htmlable。',
         'href' => $docs.'/quick-start/first-component'],
        ['icon' => 'shield', 'title' => '安全預設', 'tag' => '沒有 eval',
         'text' => '伺服器只能叫瀏覽器做具名動作，CSP 不需要 unsafe-eval，一個檔案看得完全部能力。',
         'href' => $docs.'/security/'],
        ['icon' => 'compare', 'title' => '取捨透明', 'tag' => '決策紀錄',
         'text' => '和 Livewire、htmx／Hotwire、SPA 的差異與代價都寫成文件，先看完再決定。',
         'href' => $docs.'/compare/'],
    ];

    $terminal = [
        ['$ cp .env.example .env', 'cmd'],
        ['$ php artisan key:generate', 'cmd'],
        ['   INFO  Application key set successfully.', 'ok'],
        ['$ php artisan serve', 'cmd'],
        ['   INFO  Server running on [http://127.0.0.1:8000].', 'ok'],
    ];

    $docLinks = [
        ['快速上手', '十分鐘做出第一個互動頁面', $docs.'/quick-start/'],
        ['介紹', '這個框架想證明什麼', $docs.'/intro/'],
        ['學習概念', '心智模型與資料流', $docs.'/guide/mental-model'],
        ['教學', '可搜尋列表、多步驟精靈', $docs.'/tutorials/'],
        ['安全實踐', '伺服器、客戶端與部署檢查表', $docs.'/security/'],
        ['進階', '動作、觸發、時序與參考', $docs.'/advanced/'],
    ];

    $icons = [
        'transport' => '<path d="M4 7h11m0 0-3-3m3 3-3 3M20 17H9m0 0 3-3m-3 3 3 3"/>',
        'state' => '<rect x="4" y="4" width="16" height="16" rx="3"/><path d="M8 9h8M8 12h5M8 15h6"/>',
        'linker' => '<path d="M10 14a4 4 0 0 0 5.66 0l3-3a4 4 0 0 0-5.66-5.66l-1 1"/><path d="M14 10a4 4 0 0 0-5.66 0l-3 3a4 4 0 0 0 5.66 5.66l1-1"/>',
        'component' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><path d="M14 17.5h7M17.5 14v7"/>',
        'shield' => '<path d="M12 3 4.5 6v5.5c0 4.6 3.2 8.4 7.5 9.5 4.3-1.1 7.5-4.9 7.5-9.5V6L12 3Z"/><path d="m9 12 2 2 4-4"/>',
        'compare' => '<path d="M12 3v18M5 7h4M5 11h4M15 13h4M15 17h4"/><circle cx="7" cy="17" r="2"/><circle cx="17" cy="7" r="2"/>',
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark" @cgEndpoints>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="app-debug" content="{{ config('app.debug') ? '1' : '0' }}">
    @cgRuntime
    <meta name="description" content="CG Web Framework：狀態留在伺服器、不做 DOM diff 的 Laravel 框架。">
    <meta name="theme-color" content="#05070d">
    <title>{{ config('app.name') }} · CG Web Framework</title>
    {{-- 先標記 JS 可用，捲動進場的區塊才會預先藏起來 --}}
    <script>document.documentElement.classList.add('lp-js')</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="cg-landing" data-landing>
    {{-- 背景：節點網路（canvas）、透視網格、極光光暈。純裝飾，螢幕閱讀器略過 --}}
    <canvas class="lp-net" data-landing-net aria-hidden="true"></canvas>
    <div class="lp-backdrop" aria-hidden="true">
        <div class="lp-aurora lp-aurora--a"></div>
        <div class="lp-aurora lp-aurora--b"></div>
        <div class="lp-grid"></div>
        <div class="lp-noise"></div>
    </div>

    <a class="lp-skip" href="#main">跳到主要內容</a>

    <header class="lp-nav">
        <a class="lp-brand" href="{{ url('/') }}" aria-label="CG Web Framework 首頁">
            <svg class="lp-logo" viewBox="0 0 40 40" aria-hidden="true">
                <defs>
                    <linearGradient id="lp-logo-g" x1="0" y1="0" x2="1" y2="1">
                        <stop offset="0" stop-color="#22d3ee"/><stop offset="1" stop-color="#a78bfa"/>
                    </linearGradient>
                </defs>
                <path class="lp-logo-hex" d="M20 2.5 35.2 11.25v17.5L20 37.5 4.8 28.75v-17.5Z"/>
                <path class="lp-logo-link" d="M20 11v8m0 0-7 5m7-5 7 5"/>
                <circle cx="20" cy="11" r="2.6"/><circle cx="13" cy="24" r="2.6"/><circle cx="27" cy="24" r="2.6"/><circle cx="20" cy="19" r="1.8"/>
            </svg>
            <span>CG<span class="lp-brand-thin">Web</span></span>
        </a>
        <nav class="lp-links" aria-label="主要">
            <a href="{{ $docs }}/quick-start/">快速上手</a>
            <a href="{{ $docs }}/guide/mental-model">概念</a>
            <a href="{{ $docs }}/tutorials/">教學</a>
            <a href="{{ $github }}" rel="noopener">GitHub</a>
        </nav>
        <a class="lp-btn lp-btn--sm lp-btn--glow" href="{{ $docs }}/">
            <span>官方文件</span>
        </a>
    </header>

    <main id="main">
        {{-- Hero --------------------------------------------------------- --}}
        <section class="lp-hero">
            <div class="lp-hero-copy">
                <p class="lp-pill" data-reveal="load">
                    <span class="lp-pill-dot"></span>
                    cg/component-framework {{ $version }} · 空白專案已就緒
                </p>

                <h1 class="lp-title" data-reveal="load" style="--d: 80ms">
                    狀態留在伺服器，<br>
                    <span class="lp-title-glow" data-text="畫面交給元件。">畫面交給元件。</span>
                </h1>

                <p class="lp-lead" data-reveal="load" style="--d: 160ms">
                    CG Web Framework 是蓋在 Laravel 上的實驗性框架：前端只拿一個不透明的 uuid，
                    更新畫面直接換掉整段 HTML —— 沒有 snapshot 往返、沒有 DOM diff，模組端 JavaScript 零行。
                </p>

                <div class="lp-cta" data-reveal="load" style="--d: 240ms">
                    <a class="lp-btn lp-btn--primary" href="{{ $docs }}/">
                        閱讀官方文件
                        <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M4 10h11m0 0-4-4m4 4-4 4"/></svg>
                    </a>
                    <a class="lp-btn lp-btn--ghost" href="{{ $docs }}/quick-start/">快速上手</a>
                    <a class="lp-textlink" href="{{ $github }}" rel="noopener">GitHub 原始碼 →</a>
                </div>

                <dl class="lp-stats" data-reveal="load" style="--d: 320ms">
                    <div><dt>模組端 JS</dt><dd><span data-count="0">0</span><small>行</small></dd></div>
                    <div><dt>失敗形狀</dt><dd><span data-count="6">0</span><small>種</small></dd></div>
                    <div><dt>內建元件</dt><dd><span data-count="61">0</span><small>個</small></dd></div>
                </dl>
            </div>

            {{-- 組合流程圖：Component → Schema → Page → Cluster，線上有封包流動 --}}
            <div class="lp-hero-art" data-reveal="load" style="--d: 200ms" aria-hidden="true">
                <div class="lp-orbit lp-orbit--1"></div>
                <div class="lp-orbit lp-orbit--2"></div>
                <div class="lp-orbit lp-orbit--3"></div>

                <svg class="lp-flow" viewBox="0 0 420 420">
                    <defs>
                        <linearGradient id="lp-flow-g" x1="0" y1="0" x2="1" y2="1">
                            <stop offset="0" stop-color="#22d3ee"/><stop offset="1" stop-color="#a78bfa"/>
                        </linearGradient>
                        <filter id="lp-glow" x="-50%" y="-50%" width="200%" height="200%">
                            <feGaussianBlur stdDeviation="4" result="b"/>
                            <feMerge><feMergeNode in="b"/><feMergeNode in="SourceGraphic"/></feMerge>
                        </filter>
                        <path id="lp-p1" d="M110 92 C 200 92, 220 160, 300 168"/>
                        <path id="lp-p2" d="M300 168 C 220 190, 160 220, 120 262"/>
                        <path id="lp-p3" d="M120 262 C 200 300, 250 320, 306 336"/>
                    </defs>

                    <g class="lp-flow-rails">
                        <use href="#lp-p1"/><use href="#lp-p2"/><use href="#lp-p3"/>
                    </g>
                    <g class="lp-flow-lines">
                        <use href="#lp-p1"/><use href="#lp-p2" style="--o: .6s"/><use href="#lp-p3" style="--o: 1.2s"/>
                    </g>

                    <g filter="url(#lp-glow)">
                        <circle class="lp-packet" r="4"><animateMotion dur="3.2s" repeatCount="indefinite" rotate="auto"><mpath href="#lp-p1"/></animateMotion></circle>
                        <circle class="lp-packet" r="4"><animateMotion dur="3.2s" begin="1.06s" repeatCount="indefinite"><mpath href="#lp-p2"/></animateMotion></circle>
                        <circle class="lp-packet" r="4"><animateMotion dur="3.2s" begin="2.13s" repeatCount="indefinite"><mpath href="#lp-p3"/></animateMotion></circle>
                    </g>

                    @foreach ([
                        ['Component', '61 個積木', 110, 92],
                        ['Schema', 'Form · Entries', 300, 168],
                        ['Page', '一頁 = 一張圖', 120, 262],
                        ['Cluster', '頁面群組', 306, 336],
                    ] as $i => [$name, $hint, $x, $y])
                        <g transform="translate({{ $x }} {{ $y }})"><g class="lp-node" style="--i: {{ $i }}">
                            <circle class="lp-node-pulse" r="30"/>
                            <rect class="lp-node-box" x="-62" y="-24" width="124" height="48" rx="12"/>
                            <text class="lp-node-name" y="-2" text-anchor="middle">{{ $name }}</text>
                            <text class="lp-node-hint" y="14" text-anchor="middle">{{ $hint }}</text>
                        </g></g>
                    @endforeach
                </svg>
            </div>
        </section>

        {{-- Terminal --------------------------------------------------------- --}}
        <section class="lp-section lp-terminal-wrap" aria-labelledby="lp-start-title">
            <div class="lp-section-head" data-reveal>
                <p class="lp-kicker">// 01 · 開始</p>
                <h2 id="lp-start-title">三行指令，網站就跑起來</h2>
                <p>框架已經裝在 <code>vendor/cg/component-framework</code>，前端也建置好了，不用連網。</p>
            </div>

            <div class="lp-terminal" data-reveal style="--d: 120ms">
                <div class="lp-terminal-bar">
                    <span></span><span></span><span></span>
                    <p>~/cg-starter — zsh</p>
                </div>
                <pre class="lp-terminal-body" data-typing="{{ json_encode($terminal) }}"><noscript>$ cp .env.example .env
$ php artisan key:generate
$ php artisan serve</noscript></pre>
            </div>
        </section>

        {{-- Features ---------------------------------------------------------- --}}
        <section class="lp-section" aria-labelledby="lp-core-title">
            <div class="lp-section-head" data-reveal>
                <p class="lp-kicker">// 02 · 核心子系統</p>
                <h2 id="lp-core-title">每個子系統只做一件事</h2>
                <p>三個核心模組都不掛 <code>window</code>；「哪一塊 DOM 被允許做什麼」寫在模板上，看一眼就知道。</p>
            </div>

            <div class="lp-cards" data-spotlight>
                @foreach ($features as $i => $feature)
                    <a class="lp-card" href="{{ $feature['href'] }}" data-reveal style="--d: {{ $i * 70 }}ms">
                        <span class="lp-card-icon">
                            <svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons[$feature['icon']] !!}</svg>
                        </span>
                        <span class="lp-card-tag">{{ $feature['tag'] }}</span>
                        <h3>{{ $feature['title'] }}</h3>
                        <p>{{ $feature['text'] }}</p>
                        <span class="lp-card-more">閱讀文件 <span aria-hidden="true">→</span></span>
                    </a>
                @endforeach
            </div>
        </section>

        {{-- Compare ----------------------------------------------------------- --}}
        <section class="lp-section" aria-labelledby="lp-compare-title">
            <div class="lp-section-head" data-reveal>
                <p class="lp-kicker">// 03 · 差在哪裡</p>
                <h2 id="lp-compare-title">同樣是伺服器驅動，做法不一樣</h2>
            </div>

            <div class="lp-compare" data-reveal style="--d: 100ms">
                <div class="lp-compare-row lp-compare-row--head">
                    <span></span><span>Livewire</span><span>CG Web Framework</span>
                </div>
                @foreach ([
                    ['狀態放哪', '隨每次請求往返，snapshot + HMAC 簽章', '只在伺服器，前端拿 uuid'],
                    ['暴露面', '所有 public 方法與屬性', '只有標了 #[Computable] 的方法'],
                    ['更新畫面', '算出差異再 morph', '整段替換 innerHTML'],
                    ['伺服器叫瀏覽器做事', '$this->js()，等同 eval', '具名動作表，CSP 不需要 unsafe-eval'],
                ] as $i => [$label, $theirs, $ours])
                    <div class="lp-compare-row" style="--i: {{ $i }}">
                        <span>{{ $label }}</span>
                        <span class="lp-compare-theirs">{{ $theirs }}</span>
                        <span class="lp-compare-ours">{{ $ours }}</span>
                    </div>
                @endforeach
                <a class="lp-textlink lp-compare-more" href="{{ $docs }}/compare/livewire">完整比較與代價 →</a>
            </div>
        </section>

        {{-- Docs CTA ---------------------------------------------------------- --}}
        <section class="lp-section" aria-labelledby="lp-docs-title">
            <div class="lp-docs" data-reveal>
                <div class="lp-docs-scan" aria-hidden="true"></div>
                <div class="lp-docs-head">
                    <p class="lp-kicker">// 04 · 官方文件</p>
                    <h2 id="lp-docs-title">從這裡開始讀</h2>
                    <p>中文與英文版本，涵蓋入門、概念、教學、安全與進階參考。</p>
                    <div class="lp-cta">
                        <a class="lp-btn lp-btn--primary" href="{{ $docs }}/">前往官方文件</a>
                        <a class="lp-btn lp-btn--ghost" href="{{ $docs }}/en/">English docs</a>
                    </div>
                </div>
                <ul class="lp-docs-links">
                    @foreach ($docLinks as $i => [$title, $desc, $href])
                        <li data-reveal style="--d: {{ 80 + $i * 60 }}ms">
                            <a href="{{ $href }}">
                                <span class="lp-docs-index">{{ str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT) }}</span>
                                <span class="lp-docs-text"><strong>{{ $title }}</strong><small>{{ $desc }}</small></span>
                                <span class="lp-docs-arrow" aria-hidden="true">↗</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    </main>

    <footer class="lp-footer">
        <p>CG Web Framework · 實驗性框架，API 仍在調整</p>
        <p>
            <a href="{{ $docs }}/">文件</a>
            <a href="{{ $github }}" rel="noopener">GitHub</a>
            <a href="{{ $docs }}/tutorials/">教學</a>
            <span>Laravel {{ app()->version() }}</span>
        </p>
    </footer>
</body>
</html>
