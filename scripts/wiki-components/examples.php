<?php

/*
 * wiki「元件」章節的資料來源：每個內建元件一段說明與一段可直接複製的範例。
 *
 * - uses：範例用到的類別（相對 Cg\ComponentFramework\，產生器自動補上 use 區塊）。
 * - code：範例本體，最後一行 `return` 回傳一個元件節點。文件顯示時會拿掉 `return`。
 * - setup：只在驗證時執行、不會出現在文件裡的前置程式（例如假的分頁資料）。
 *
 * 產生器（generate.php）會在本 repo 實際渲染每一段範例，任何一段失敗就不寫檔；
 * tests/Feature/Component/WikiComponentExamplesTest.php 也會在 CI 跑同一份檢查。
 */

return [
    /* ---------------------------------------------------------------- primitive */
    'icon' => [
        'zh' => '內建 SVG 圖示。沒有 label 時視為裝飾，螢幕閱讀器會略過。',
        'en' => 'Built-in SVG icon. Without a label it is treated as decorative and hidden from screen readers.',
        'uses' => ['Component\Icon\Icon'],
        'code' => "return Icon::make('check')->size('lg')->label('完成');",
    ],
    'heading' => [
        'zh' => '標題文字，語意層級（h1–h6）與視覺大小分開設定。',
        'en' => 'Heading text; the semantic level (h1–h6) and the visual size are set independently.',
        'uses' => ['Component\Heading\Heading'],
        'code' => "return Heading::make('季度報告')\n    ->level(2)\n    ->size('xl')\n    ->description('2026 Q4 營運摘要');",
    ],
    'image' => [
        'zh' => '圖片，必須提供替代文字；可設定尺寸、裁切方式與是否立即載入。',
        'en' => 'Image with required alt text; supports dimensions, object-fit and eager loading.',
        'uses' => ['Component\Image\Image'],
        'code' => "return Image::make('/images/cover.jpg', '產品封面')\n    ->dimensions(960, 540)\n    ->fit('cover');",
    ],
    'badge' => [
        'zh' => '小型狀態標籤，用來標示分類、狀態或數量。',
        'en' => 'Small status label for categories, states or counts.',
        'uses' => ['Component\Badge\Badge'],
        'code' => "return Badge::make('已上線')->color('success')->icon('check');",
    ],
    'label' => [
        'zh' => '表單標籤，可綁定欄位 id、標示必填，或只給螢幕閱讀器看。',
        'en' => 'Form label; binds to a field id, marks required fields, or can be visually hidden.',
        'uses' => ['Component\Label\Label'],
        'code' => "return Label::make('電子郵件', 'email')->required();",
    ],
    'separator' => [
        'zh' => '分隔線，可加上中間的文字，支援水平與垂直。',
        'en' => 'Divider line with an optional centered label; horizontal or vertical.',
        'uses' => ['Component\Separator\Separator'],
        'code' => "return Separator::make('或');",
    ],
    'stack' => [
        'zh' => '排版容器，把子元件依方向、間距與對齊排列。',
        'en' => 'Layout container that arranges children by direction, gap and alignment.',
        'uses' => ['Component\Stack\Stack', 'Component\Badge\Badge'],
        'code' => "return Stack::make([\n    Badge::make('PHP'),\n    Badge::make('Laravel')->color('primary'),\n])->direction('row')->gap('sm')->wrap();",
    ],

    /* ------------------------------------------------------------------- action */
    'button' => [
        'zh' => '按鈕。可送出表單、切換前端狀態、開關 Modal，或呼叫 Linker 方法。',
        'en' => 'Button. Submits forms, toggles client state, opens/closes modals, or calls a Linker method.',
        'uses' => ['Component\Button\Button'],
        'code' => "return Button::make('儲存')\n    ->type('submit')\n    ->color('primary')\n    ->icon('check');",
    ],
    'button-group' => [
        'zh' => '把多個按鈕或連結組成一組，可相連顯示。',
        'en' => 'Groups several buttons or links, optionally attached together.',
        'uses' => ['Component\ButtonGroup\ButtonGroup', 'Component\Button\Button'],
        'code' => "return ButtonGroup::make([\n    Button::make('日'),\n    Button::make('週'),\n    Button::make('月'),\n])->attached()->label('檢視範圍');",
    ],
    'dropdown-menu' => [
        'zh' => '下拉選單，把次要動作收進一個按鈕裡。',
        'en' => 'Dropdown menu that tucks secondary actions behind one button.',
        'uses' => ['Component\DropdownMenu\DropdownMenu', 'Component\Link\Link', 'Component\Button\Button'],
        'code' => "return DropdownMenu::make('更多動作', [\n    Link::make('編輯', '/posts/1/edit'),\n    Button::make('刪除')->color('danger'),\n])->placement('end')->variant('outline');",
    ],
    'link' => [
        'zh' => '連結，外觀可以和按鈕一致；支援新分頁、下載與 rel。',
        'en' => 'Link that can look like a button; supports new tab, download and rel.',
        'uses' => ['Component\Link\Link'],
        'code' => "return Link::make('查看文件', 'https://example.com/docs')\n    ->newTab()\n    ->icon('chevron-right', 'after');",
    ],

    /* -------------------------------------------------------------------- field */
    'checkbox' => [
        'zh' => '核取方塊，可設定勾選與未勾選時送出的值。',
        'en' => 'Checkbox with configurable checked and unchecked values.',
        'uses' => ['Component\Checkbox\Checkbox'],
        'code' => "return Checkbox::make('terms', '我同意服務條款')->required();",
    ],
    'color-picker' => [
        'zh' => '顏色選擇器，可提供預設色票。',
        'en' => 'Color picker with optional preset swatches.',
        'uses' => ['Component\ColorPicker\ColorPicker'],
        'code' => "return ColorPicker::make('brand_color', '品牌色')\n    ->value('#6366f1')\n    ->presets(['#6366f1', '#22d3ee', '#f59e0b']);",
    ],
    'combobox' => [
        'zh' => '可輸入搜尋的下拉選單，適合選項很多的情況。',
        'en' => 'Searchable select, suited to long option lists.',
        'uses' => ['Component\Combobox\Combobox'],
        'code' => "return Combobox::make('city', '城市')\n    ->options(['tpe' => '台北', 'tch' => '台中', 'khh' => '高雄'])\n    ->placeholder('輸入搜尋')\n    ->clearable();",
    ],
    'date-input' => [
        'zh' => '瀏覽器原生的日期／時間欄位（date、datetime-local、time、month、week）。',
        'en' => 'Native browser date/time field (date, datetime-local, time, month, week).',
        'uses' => ['Component\DateInput\DateInput'],
        'code' => "return DateInput::make('due_at', '截止時間')\n    ->mode('datetime-local')\n    ->min('2026-01-01T00:00');",
    ],
    'date-picker' => [
        'zh' => '自訂樣式的日曆選擇器，可設定顯示格式與週起始日。',
        'en' => 'Custom calendar picker with display format and first day of week.',
        'uses' => ['Component\DatePicker\DatePicker'],
        'code' => "return DatePicker::make('birthday', '生日')\n    ->displayFormat('Y/m/d')\n    ->max('2026-12-31')\n    ->clearable();",
    ],
    'file-upload' => [
        'zh' => '檔案上傳欄位，可限制類型、大小與數量。放進 Form 會自動改成 multipart。',
        'en' => 'File upload field with type, size and count limits. Makes its Form multipart automatically.',
        'uses' => ['Component\FileUpload\FileUpload'],
        'code' => "return FileUpload::make('avatar', '頭像')\n    ->imageOnly()\n    ->maxSize(2048);",
    ],
    'radio-button' => [
        'zh' => '單選按鈕。同一組使用相同的 name，各自給不同的 value。',
        'en' => 'Radio button. Share one name across the group and give each a different value.',
        'uses' => ['Component\RadioButton\RadioButton', 'Component\Stack\Stack'],
        'code' => "return Stack::make([\n    RadioButton::make('plan', 'free', '免費方案')->checked(),\n    RadioButton::make('plan', 'pro', '專業方案'),\n])->gap('sm');",
    ],
    'rating' => [
        'zh' => '星等評分欄位。',
        'en' => 'Star rating field.',
        'uses' => ['Component\Rating\Rating'],
        'code' => "return Rating::make('score', '評分')\n    ->max(5)\n    ->value(4)\n    ->showValue();",
    ],
    'rich-text-editor' => [
        'zh' => '所見即所得編輯器，送出的 HTML 會在伺服器端過濾。',
        'en' => 'WYSIWYG editor; submitted HTML is sanitized on the server.',
        'uses' => ['Component\RichTextEditor\RichTextEditor'],
        'code' => "return RichTextEditor::make('content', '內文')\n    ->tools(['bold', 'italic', 'bulletList', 'undo', 'redo'])\n    ->height('md')\n    ->maxLength(5000);",
    ],
    'search-input' => [
        'zh' => '搜尋框，可附清除按鈕與送出按鈕。',
        'en' => 'Search box with optional clear and submit buttons.',
        'uses' => ['Component\SearchInput\SearchInput'],
        'code' => "return SearchInput::make('q', '搜尋')\n    ->placeholder('輸入關鍵字')\n    ->clearable()\n    ->submitButton('搜尋');",
    ],
    'segmented-control' => [
        'zh' => '分段切換，少量互斥選項並排顯示。',
        'en' => 'Segmented control for a few mutually exclusive options shown side by side.',
        'uses' => ['Component\SegmentedControl\SegmentedControl'],
        'code' => "return SegmentedControl::make('view', '檢視方式')\n    ->options(['list' => '列表', 'grid' => '格狀'])\n    ->selected('list');",
    ],
    'select' => [
        'zh' => '原生下拉選單。選項陣列的值若是陣列，會變成選項群組（optgroup）。',
        'en' => 'Native select. A nested array in the options becomes an option group (optgroup).',
        'uses' => ['Component\Select\Select'],
        'code' => "return Select::make('country', '國家')\n    ->options([\n        'tw' => '台灣',\n        'jp' => '日本',\n        '歐洲' => ['fr' => '法國', 'de' => '德國'],\n    ])\n    ->placeholder('請選擇');",
    ],
    'slider' => [
        'zh' => '滑桿，設定範圍、間隔與單位。',
        'en' => 'Range slider with min/max, step and unit.',
        'uses' => ['Component\Slider\Slider'],
        'code' => "return Slider::make('volume', '音量')\n    ->range(0, 100)\n    ->step(5)\n    ->value(60)\n    ->unit('%');",
    ],
    'text-area' => [
        'zh' => '多行文字欄位。',
        'en' => 'Multi-line text field.',
        'uses' => ['Component\TextArea\TextArea'],
        'code' => "return TextArea::make('bio', '自我介紹')\n    ->rows(4)\n    ->maxLength(500)\n    ->placeholder('簡單介紹自己');",
    ],
    'text-input' => [
        'zh' => '單行輸入欄位，支援 email、password、number 等 HTML 類型。',
        'en' => 'Single-line input supporting HTML types such as email, password and number.',
        'uses' => ['Component\TextInput\TextInput'],
        'code' => "return TextInput::make('email', '電子郵件')\n    ->type('email')\n    ->autocomplete('email')\n    ->required();",
    ],
    'toggle' => [
        'zh' => '開關，語意上是核取方塊，適合「立即生效」的設定。',
        'en' => 'Switch; semantically a checkbox, suited to settings that apply immediately.',
        'uses' => ['Component\Toggle\Toggle'],
        'code' => "return Toggle::make('notifications', '接收通知')\n    ->checked()\n    ->color('success');",
    ],

    /* --------------------------------------------------------------------- data */
    'chart' => [
        'zh' => '圖表（預設 amCharts），支援折線、長條、圓餅、甘特圖等。詳細設定見「進階 → 圖表」。',
        'en' => 'Chart (amCharts by default): line, bar, pie, Gantt and more. See Advanced → Charts for details.',
        'uses' => ['Component\Chart\Chart', 'Component\Chart\ChartSeries'],
        'code' => "return Chart::make('monthly-revenue')\n    ->column()\n    ->title('月營收')\n    ->categoryField('month')\n    ->series([ChartSeries::make('revenue', '營收')])\n    ->data([\n        ['month' => '1 月', 'revenue' => 120],\n        ['month' => '2 月', 'revenue' => 168],\n        ['month' => '3 月', 'revenue' => 142],\n    ]);",
    ],
    'accordion' => [
        'zh' => '摺疊面板。single() 讓同時只展開一個。',
        'en' => 'Accordion. single() keeps only one panel open at a time.',
        'uses' => ['Component\Accordion\Accordion', 'Component\Accordion\AccordionItem'],
        'code' => "return Accordion::make([\n    AccordionItem::make('shipping', '運送方式')\n        ->content('下單後 2 個工作天內出貨。')\n        ->open(),\n    AccordionItem::make('refund', '退貨政策')\n        ->content('到貨 7 天內可申請退貨。'),\n])->single();",
    ],
    'item-list' => [
        'zh' => '項目清單，每列可有說明、附註、圖示與連結。',
        'en' => 'List of items, each with optional description, meta, icon and link.',
        'uses' => ['Component\ItemList\ItemList', 'Component\ItemList\ListItem'],
        'code' => "return ItemList::make([\n    ListItem::make('inbox', '收件匣')->meta('12')->url('/mail/inbox')->current(),\n    ListItem::make('sent', '寄件備份')->url('/mail/sent'),\n])->divided();",
    ],
    'table' => [
        'zh' => '資料表格（Filament 風格）：資料源可直接接 Eloquent、Query Builder、Collection、array 或 Paginator；支援搜尋、篩選、排序、分組、彙總、類 Excel 公式、欄位群組、可切換／可摺疊欄位與窄螢幕堆疊。完整說明見[進階：Table 資料表](../advanced/table)。',
        'en' => 'Filament-style data table: feed it Eloquent, Query Builder, a Collection, an array or a Paginator; supports search, filters, sorting, grouping, summaries, Excel-like formulas, column groups, toggleable/collapsible columns and stacking on narrow screens. See [Advanced: Tables](../advanced/table).',
        'uses' => ['Component\Table\Table', 'Component\Table\Column', 'Component\Table\ColumnGroup', 'Component\Table\Filters\SelectFilter', 'Component\Table\Summaries\Sum'],
        'code' => 'return Table::make([
    Column::make(\'number\', \'單號\')->searchable()->sortable()->copyable(),
    Column::make(\'customer\', \'客戶\')->searchable(),
    Column::make(\'status\', \'狀態\')->badge([\'paid\' => \'success\', \'pending\' => \'warning\']),
    ColumnGroup::make(\'金額\', [
        Column::make(\'price\', \'單價\')->numeric()->align(\'end\'),
        Column::make(\'qty\', \'數量\')->align(\'end\'),
        Column::make(\'subtotal\', \'小計\')->formula(\'=price * qty\')->numeric()->align(\'end\')
            ->summarize(Sum::make()),
    ])->key(\'amount\'),
    Column::make(\'note\', \'備註\')->collapsible()->placeholder(\'—\'),
])
    ->records([
        [\'number\' => \'SO-1001\', \'customer\' => \'王小明\', \'status\' => \'paid\', \'price\' => 120, \'qty\' => 3, \'note\' => null],
        [\'number\' => \'SO-1002\', \'customer\' => \'陳美玲\', \'status\' => \'pending\', \'price\' => 980, \'qty\' => 1, \'note\' => \'需要發票\'],
    ])
    ->rowKey(\'number\')
    ->filters([
        SelectFilter::make(\'status\', \'狀態\')->options([\'paid\' => \'已付款\', \'pending\' => \'待付款\']),
    ])
    ->paginate(25, [10, 25, 50])
    ->stackOn(\'md\')
    ->striped();',
    ],
    'tabs' => [
        'zh' => '分頁標籤，切換是純前端狀態、不發請求。',
        'en' => 'Tabs; switching is client-side state and makes no request.',
        'uses' => ['Component\Tabs\Tabs', 'Component\Tabs\Tab'],
        'code' => "return Tabs::make([\n    Tab::make('profile', '個人資料')->content('姓名、頭像與自我介紹。'),\n    Tab::make('security', '安全性')->content('密碼與兩步驟驗證。'),\n])->active('profile');",
    ],
    'tree-view' => [
        'zh' => '樹狀結構，支援展開、單選或多選。',
        'en' => 'Tree with expandable nodes and single or multiple selection.',
        'uses' => ['Component\TreeView\TreeView', 'Component\TreeView\TreeNode'],
        'code' => "return TreeView::make([\n    TreeNode::make('src', 'src')\n        ->children([\n            TreeNode::make('app', 'app'),\n            TreeNode::make('routes', 'routes'),\n        ])\n        ->expanded(),\n    TreeNode::make('readme', 'README.md'),\n])->selection('single');",
    ],

    /* ----------------------------------------------------------------- feedback */
    'alert' => [
        'zh' => '頁面上的提示訊息，可關閉、可附動作按鈕。',
        'en' => 'Inline alert message; can be dismissible and carry action buttons.',
        'uses' => ['Component\Alert\Alert'],
        'code' => "return Alert::make('資料已儲存。')\n    ->title('完成')\n    ->success()\n    ->dismissible();",
    ],
    'callout' => [
        'zh' => '強調區塊，用來放說明、注意事項或提醒。',
        'en' => 'Highlighted block for notes, caveats or reminders.',
        'uses' => ['Component\Callout\Callout'],
        'code' => "return Callout::make('這個功能還在測試，資料可能被重置。')\n    ->title('Beta')\n    ->warning();",
    ],
    'toast' => [
        'zh' => '浮動通知，數秒後自動消失。',
        'en' => 'Floating notification that disappears after a few seconds.',
        'uses' => ['Component\Toast\Toast'],
        'code' => "return Toast::make('已複製到剪貼簿')\n    ->success()\n    ->timeout(3000);",
    ],

    /* --------------------------------------------------------------- navigation */
    'breadcrumbs' => [
        'zh' => '麵包屑導覽，最後一項用 current() 標示目前頁面。',
        'en' => 'Breadcrumb trail; mark the last item with current().',
        'uses' => ['Component\Breadcrumbs\Breadcrumbs', 'Component\Breadcrumbs\BreadcrumbItem'],
        'code' => "return Breadcrumbs::make([\n    BreadcrumbItem::make('home', '首頁')->url('/'),\n    BreadcrumbItem::make('orders', '訂單')->url('/orders'),\n    BreadcrumbItem::make('detail', '#1024')->current(),\n]);",
    ],
    'navigation' => [
        'zh' => '導覽選單，支援巢狀項目、徽章與水平／垂直排列。',
        'en' => 'Navigation menu with nested items, badges and horizontal/vertical layout.',
        'uses' => ['Component\Navigation\Navigation', 'Component\Navigation\NavigationItem'],
        'code' => "return Navigation::make([\n    NavigationItem::make('dashboard', '儀表板')->url('/dashboard')->current(),\n    NavigationItem::make('settings', '設定')->children([\n        NavigationItem::make('profile', '個人資料')->url('/settings/profile'),\n        NavigationItem::make('billing', '帳單')->url('/settings/billing'),\n    ]),\n])->orientation('vertical');",
    ],
    'pagination' => [
        'zh' => '分頁導覽，直接吃 Laravel 的 Paginator。',
        'en' => 'Pagination that takes a Laravel paginator directly.',
        'uses' => ['Component\Pagination\Pagination'],
        'code' => "return Pagination::make(User::query()->paginate(15))\n    ->onEachSide(1)\n    ->showSummary();",
        'setup' => "\$paginator = new \\Illuminate\\Pagination\\LengthAwarePaginator(range(1, 15), 120, 15, 2, ['path' => '/users']);",
        'verify' => "return Pagination::make(\$paginator)->onEachSide(1)->showSummary();",
    ],

    /* ------------------------------------------------------------------- status */
    'progress-bar' => [
        'zh' => '進度條，可顯示數值與單位。',
        'en' => 'Progress bar with optional value and unit.',
        'uses' => ['Component\ProgressBar\ProgressBar'],
        'code' => "return ProgressBar::make('上傳進度')\n    ->value(72)\n    ->showValue()\n    ->color('success');",
    ],
    'progress-indicator' => [
        'zh' => '環形進度指示，可自訂範圍。',
        'en' => 'Circular progress indicator with a custom range.',
        'uses' => ['Component\ProgressIndicator\ProgressIndicator'],
        'code' => "return ProgressIndicator::make('完成度')\n    ->range(0, 5)\n    ->value(3)\n    ->showValue()\n    ->size('lg');",
    ],
    'skeleton' => [
        'zh' => '載入中的佔位骨架。',
        'en' => 'Loading placeholder skeleton.',
        'uses' => ['Component\Skeleton\Skeleton'],
        'code' => "return Skeleton::make('載入文章')\n    ->lines(3)\n    ->animation('wave');",
    ],
    'spinner' => [
        'zh' => '旋轉的載入指示。',
        'en' => 'Spinning loading indicator.',
        'uses' => ['Component\Spinner\Spinner'],
        'code' => "return Spinner::make('儲存中')->size('sm')->color('primary');",
    ],
    'stepper' => [
        'zh' => '步驟指示，顯示流程進行到哪一步。',
        'en' => 'Step indicator showing progress through a flow.',
        'uses' => ['Component\Stepper\Stepper', 'Component\Stepper\Step'],
        'code' => "return Stepper::make([\n    Step::make('cart', '購物車')->complete(),\n    Step::make('pay', '付款')->current(),\n    Step::make('done', '完成'),\n]);",
    ],

    /* ------------------------------------------------------------------ content */
    'avatar' => [
        'zh' => '頭像。沒有圖片時自動顯示名字縮寫，可加上線上狀態。',
        'en' => 'Avatar. Falls back to initials without an image; supports a presence status.',
        'uses' => ['Component\Avatar\Avatar'],
        'code' => "return Avatar::make('王小明')\n    ->size('lg')\n    ->status('online');",
    ],
    'card' => [
        'zh' => '卡片，最常用的內容容器；可放標題、說明、內容、動作與圖片。',
        'en' => 'Card, the most common content container: title, description, body, actions and image.',
        'uses' => ['Component\Card\Card', 'Component\Badge\Badge', 'Component\Button\Button'],
        'code' => "return Card::make('方案升級')\n    ->description('解鎖進階報表與團隊協作')\n    ->color('primary')\n    ->body(Badge::make('NT$ 299 / 月'))\n    ->actions([\n        Button::make('立即升級')->color('primary'),\n    ]);",
    ],
    'carousel' => [
        'zh' => '輪播，支援自動播放、循環與淡入淡出。',
        'en' => 'Carousel with autoplay, looping and fade effect.',
        'uses' => ['Component\Carousel\Carousel', 'Component\Carousel\CarouselSlide', 'Component\Image\Image'],
        'code' => "return Carousel::make([\n    CarouselSlide::make('spring', Image::make('/images/spring.jpg', '春季新品'))\n        ->caption('春季新品'),\n    CarouselSlide::make('summer', Image::make('/images/summer.jpg', '夏日特賣'))\n        ->caption('夏日特賣'),\n])->aspect('video')->autoplay(5)->loop();",
    ],
    'file' => [
        'zh' => '檔案下載卡，顯示檔名、大小、類型與修改時間。',
        'en' => 'File download card showing name, size, type and modified time.',
        'uses' => ['Component\File\File'],
        'code' => "return File::make('2026 年報.pdf', '/files/annual-report.pdf')\n    ->sizeBytes(2_400_000)\n    ->mimeType('application/pdf')\n    ->download();",
    ],
    'quote' => [
        'zh' => '引言，可標註作者與出處。',
        'en' => 'Quotation with author and source.',
        'uses' => ['Component\Quote\Quote'],
        'code' => "return Quote::make('簡單是可靠的先決條件。')\n    ->author('Edsger W. Dijkstra')\n    ->align('center');",
    ],
    'sound' => [
        'zh' => '音訊播放器，可加多個來源、字幕軌與逐字稿。',
        'en' => 'Audio player with multiple sources, text tracks and a transcript.',
        'uses' => ['Component\Sound\Sound'],
        'code' => "return Sound::make('/audio/intro.mp3', '節目片頭')\n    ->preload('metadata');",
    ],
    'video' => [
        'zh' => '影片播放器，可設定封面、字幕軌與播放選項。',
        'en' => 'Video player with poster, text tracks and playback options.',
        'uses' => ['Component\Video\Video'],
        'code' => "return Video::make('/video/demo.mp4', '產品示範')\n    ->poster('/images/demo-poster.jpg')\n    ->dimensions(1280, 720)\n    ->playsInline();",
    ],

    /* ------------------------------------------------------------------ overlay */
    'drawer' => [
        'zh' => '側邊抽屜。用 openButton() 產生開啟按鈕，抽屜本身也要放進頁面。',
        'en' => 'Side drawer. openButton() creates the trigger; the drawer itself must also be on the page.',
        'uses' => ['Component\Drawer\Drawer', 'Component\Stack\Stack', 'Component\Select\Select', 'Component\Button\Button'],
        'code' => "\$drawer = Drawer::make('filters', '篩選條件', 'right')\n    ->body(Select::make('status', '狀態')->options(['open' => '進行中', 'done' => '已完成']))\n    ->footer([\n        Button::make('套用')->color('primary')->closesModal('filters'),\n    ]);\n\nreturn Stack::make([\$drawer->openButton('開啟篩選'), \$drawer]);",
    ],
    'modal' => [
        'zh' => '對話框。開關是純前端狀態、不發請求；用 openButton() 產生開啟按鈕。',
        'en' => 'Dialog. Opening is client-side state with no request; openButton() creates the trigger.',
        'uses' => ['Component\Modal\Modal', 'Component\Stack\Stack', 'Component\Button\Button'],
        'code' => "\$modal = Modal::make('confirm-delete', '確定要刪除？')\n    ->description('刪除後無法復原。')\n    ->footer([\n        Button::make('取消')->variant('ghost')->closesModal('confirm-delete'),\n        Button::make('刪除')->color('danger'),\n    ]);\n\nreturn Stack::make([\$modal->openButton('刪除'), \$modal]);",
    ],
    'popover' => [
        'zh' => '點擊後出現的浮動內容，可放任何元件。',
        'en' => 'Floating content shown on click; can hold any component.',
        'uses' => ['Component\Popover\Popover', 'Component\Button\Button'],
        'code' => "return Popover::make(\n    Button::make('說明')->variant('ghost'),\n    '這個欄位會顯示在公開頁面。',\n)->title('提示')->placement('bottom');",
    ],
    'tooltip' => [
        'zh' => '滑過或聚焦時出現的簡短提示文字。',
        'en' => 'Short hint text shown on hover or focus.',
        'uses' => ['Component\Tooltip\Tooltip', 'Component\Button\Button'],
        'code' => "return Tooltip::make(\n    Button::make('複製')->icon('file'),\n    '複製分享連結',\n)->placement('top');",
    ],

    /* ---------------------------------------------------------------- structure */
    'field-set' => [
        'zh' => '欄位群組（fieldset），把相關欄位放在同一個標題下，可分欄。',
        'en' => 'Field group (fieldset) that puts related fields under one legend, optionally in columns.',
        'uses' => ['Component\FieldSet\FieldSet', 'Component\TextInput\TextInput'],
        'code' => "return FieldSet::make('聯絡資訊', [\n    TextInput::make('name', '姓名'),\n    TextInput::make('phone', '電話')->type('tel'),\n])->description('只會在出貨時聯絡你')->columns(2);",
    ],
    'footer' => [
        'zh' => '頁尾，放版權、連結與動作。',
        'en' => 'Page footer for copyright, links and actions.',
        'uses' => ['Component\Footer\Footer', 'Component\Link\Link'],
        'code' => "return Footer::make('© 2026 Acme Inc.')\n    ->columns([\n        Link::make('隱私權政策', '/privacy'),\n        Link::make('服務條款', '/terms'),\n    ])\n    ->variant('muted');",
    ],
    'header' => [
        'zh' => '頁首，放品牌、導覽與右側動作，可固定在頂端。',
        'en' => 'Page header with brand, navigation and actions; can be sticky.',
        'uses' => ['Component\Header\Header', 'Component\Link\Link'],
        'code' => "return Header::make()\n    ->brand('Acme', '/')\n    ->content([\n        Link::make('產品', '/products')->variant('ghost'),\n        Link::make('價格', '/pricing')->variant('ghost'),\n    ])\n    ->actions([Link::make('登入', '/login')])\n    ->sticky();",
    ],
    'hero' => [
        'zh' => '頁面主視覺區塊：大標題、說明、圖片與主要行動按鈕。',
        'en' => 'Hero section: large title, description, media and primary call to action.',
        'uses' => ['Component\Hero\Hero', 'Component\Link\Link'],
        'code' => "return Hero::make('讓團隊更快交付')\n    ->eyebrow('新功能')\n    ->description('一個地方管理需求、進度與上線。')\n    ->actions([\n        Link::make('免費開始', '/register')->variant('solid')->color('primary'),\n    ])\n    ->align('center');",
    ],

    /* ------------------------------------------------------------ accessibility */
    'skip-link' => [
        'zh' => '「跳到主要內容」連結，只在鍵盤聚焦時出現。',
        'en' => '"Skip to main content" link, visible only on keyboard focus.',
        'uses' => ['Component\SkipLink\SkipLink'],
        'code' => "return SkipLink::make('#main');",
    ],
    'visually-hidden' => [
        'zh' => '畫面上隱藏、但螢幕閱讀器讀得到的文字。',
        'en' => 'Text hidden on screen but read by screen readers.',
        'uses' => ['Component\VisuallyHidden\VisuallyHidden'],
        'code' => "return VisuallyHidden::make('開啟主選單');",
    ],
];
