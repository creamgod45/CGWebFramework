# CG 元件框架架構

這層建立在既有 `renderBlade + Linker + state` 上，不取代它們。元件負責宣告 UI，既有三套系統仍各自負責 HTML 運輸、業務往返與客戶端狀態。

## 組合模型

```text
Cluster
└── Page (0..n)
    └── Schema (0..n)
        ├── Form
        ├── Actions
        └── Entries
            └── Component (0..n)
                └── Card / Tabs / Input / ...
```

每層有執行期型別邊界：`Schema` 只收 `Component`、`Page` 只收 `Schema`、`Cluster` 只收 `Page`。同一集合內有具名節點時，`key` 不可重複。這使組合錯誤在伺服器渲染期就失敗，而不是到瀏覽器後才出現無反應的 DOM。

## 最小範例

```php
use App\Cluster\Cluster;
use App\Component\Card\Card;
use App\Page\Page;
use App\Schema\Actions;
use App\Schema\Form;

$page = Page::make('客戶管理')
    ->key('customers')
    ->url('/customer/index')
    ->schemas([
        Form::make([
            Card::make('客戶資料')
                ->description('建立或修改客戶')
                ->actions(Actions::make([
                    // Button::make('儲存') 將在後續元件批次加入
                ])),
        ])->key('customer-form'),
    ]);

$cluster = Cluster::make('CRM')->pages([$page]);
```

所有節點都實作 `Htmlable`，可在 Blade 直接輸出：

```blade
{{ $page }}
```

一般字串預設會 HTML escape；只有明確傳入 `HtmlString` 或另一個元件節點才視為可信 HTML。

## Component 能力

`App\Component\Component` 是最小節點基底，提供：

- `view()`：替換共置或一般 Laravel view。
- `key()`：穩定識別與同層重複檢查。
- `visible()` / `hidden()`：條件顯示，支援 Closure。
- `attributes()` / `class()`：根節點屬性。
- `linker()`：掛載已註冊的 Stateful Linker。
- `stateless()`：掛載已註冊的 Stateless Linker。
- `renderObject()` / `renderBlade()`：使用既有 state 與 HTML transport。

互動能力全部是 opt-in。`Card::make('標題')` 本身不建立 Cache instance、不發請求，也不要求登入。

## Card 的共置結構

```text
app/Component/Card/
├── Card.php             # UI 定義與 fluent API
├── CardView.blade.php   # Blade view
├── CardLinker.php       # 可選 Stateful 業務互動
└── CardController.php   # 可選 renderBlade adapter
```

普通收合使用 `collapsible()`，只走客戶端 state；只有收合必須由伺服器掌控時才用 `serverCollapsible()`。這個差異避免每一張靜態 Card 都建立 Linker instance。

## 下一批元件順序

建議不要一次產生全部空殼，依依賴方向加入：

1. ✅ 基礎呈現：`Icon`、`Heading`、`Image`、`Badge`、`Separator`、`Stack`。
2. ✅ 基礎動作：`Button`、`Link`、`ButtonGroup` 與 `ActionComponent` 契約。
3. ✅ 複合動作：`DropdownMenu`、`Modal`、`Drawer`。
4. ✅ 表單欄位：`Label`、`TextInput`、`TextArea`、`Checkbox`、`RadioButton`、`Select`、`FileUpload`。
5. ✅ 複合資料：`Tabs`、`Accordion`、`Table`、`Pagination`、`TreeView`。
6. ✅ 回饋與 floating overlay：`Alert`、`Callout`、`Toast`、`Tooltip`、`Popover`。
7. ✅ 導航與進階輸入：`Breadcrumbs`、`Navigation`、`SearchInput`、`Combobox`。
8. ✅ 進階欄位：`Toggle`、`Slider`、`Rating`、`ColorPicker`、`SegmentedControl`。
9. ✅ 狀態與流程呈現：`ProgressBar`、`ProgressIndicator`、`Spinner`、`Skeleton`、`Stepper`。
10. ✅ 內容與媒體：`Avatar`、`ItemList`、`Quote`、`Carousel`、`Video`。
11. ✅ 結構與可及性：`Header`、`Footer`、`Hero`、`FieldSet`、`SkipLink`、`VisuallyHidden`。
12. ✅ 日期與內容輸入：`DateInput`、`DatePicker`、`RichTextEditor`。
13. ✅ 檔案與音訊呈現：`File`、`Sound`。
14. ✅ 框架產品化：Component Catalog、整合示範頁、擴充註冊機制與套件邊界文件。
15. ✅ 獨立套件化：Composer／npm artifact、資產入口、相容性矩陣、完整性 manifest 與升級指南。
16. ✅ 開發者體驗：`make:component` scaffold、Catalog lint、API snapshot 與視覺回歸基線。
17. ◐ 瀏覽器品質層：Playwright 像素基線、互動情境與可搜尋的元件文件站。

每個元件先完成「PHP API、 Blade view → accessibility → interaction opt-in → tests」，再進下一個，避免 API 在大量元件間同步重寫。

## 基礎呈現元件

```php
use App\Component\Badge\Badge;
use App\Component\Heading\Heading;
use App\Component\Icon\Icon;
use App\Component\Image\Image;
use App\Component\Separator\Separator;
use App\Component\Stack\Stack;

$summary = Stack::make([
    Heading::make('訂單摘要')->level(2),
    Image::make('/images/order.png', '訂單商品')->dimensions(640, 360),
    Badge::make('已付款')->color('success')->icon('check'),
    Separator::make('配送資訊'),
])->gap('lg');
```

- `Icon` 只能使用 `IconRegistry` 中的名稱；不接受任意 SVG markup。
- `Heading` 的 HTML level 與視覺 size 分開，避免為了字級破壞文件大綱。
- `Image` 與 Card 圖片拒絕 `javascript:`、`data:`、控制字元與反斜線網址。
- `Separator` 依 variant 輸出 `hr` 或帶 `aria-orientation` 的 separator。
- `Stack` 只接受 Component，方向、間距、對齊都使用有限設計 token。

## Action 元件

`Actions` 是有型別邊界的 Schema，只接受實作 `ActionComponent` 的節點。目前包含 `Button`、`Link` 與可巢狀組合的 `ButtonGroup`；Card 等純呈現元件無法誤放進動作列。

```php
use App\Component\Button\Button;
use App\Component\ButtonGroup\ButtonGroup;
use App\Component\Link\Link;
use App\Schema\Actions;

$actions = Actions::make([
    Button::make('儲存')
        ->type('submit')
        ->icon('check')
        ->linkerCall('save', args: 'form'),

    ButtonGroup::make([
        Link::make('取消', '/orders')->variant('ghost')->color('neutral'),
        Button::make('刪除')
            ->color('danger')
            ->linkerCall('remove', confirm: '確定刪除？'),
    ])->label('訂單動作'),
]);
```

- `linkerCall()` 直接沿用現有 `LinkerAttributes` 驗證，不引入另一套 RPC 格式。
- `stateSet()` / `stateToggle()` 使用既有宣告式 state，不需要業務 JavaScript。
- `renderBlade()` 仍由所有 Node 共用，可直接掛在 Button 或 Link。
- `target="_blank"` 自動補 `noopener noreferrer`。
- disabled Link 會輸出無 `href` 的 `role="link"`，並移除 Linker/state 綁定。

## 複合動作與 Overlay

```php
use App\Component\Button\Button;
use App\Component\Drawer\Drawer;
use App\Component\DropdownMenu\DropdownMenu;
use App\Component\Link\Link;
use App\Component\Modal\Modal;
use App\Component\Stack\Stack;

$modal = Modal::make('editOrder', '編輯訂單')
    ->description('修改後請儲存')
    ->body($orderForm)
    ->footer([
        Button::make('取消')->closesModal('editOrder')->variant('ghost'),
        Button::make('儲存')->linkerCall('save', args: 'form'),
    ]);

$ui = Stack::make([
    DropdownMenu::make('更多', [
        Link::make('活動紀錄', '/orders/1/activity'),
        Button::make('封存')->linkerCall('archive'),
    ]),
    $modal->openButton('編輯'),
    $modal,
    Drawer::make('filters', '篩選條件', 'right')->body($filters),
])->renderObject('orderPage', ['state:read', 'state:write']);
```

- Dropdown 使用原生 `details` / `summary` disclosure，不新增全域 JavaScript。
- Modal 與 Drawer 復用既有 `ModalAttributes`、`modal.js`、state scope、焦點鎖與退場動畫。
- Drawer 是 Modal 的側邊 variant，不維護第二套 overlay 生命週期。
- `opensModal()` / `closesModal()` 最終仍是 `data-state-set`，開關不發 request。
- Modal 強制要求 title 或 accessible label，並自動連接 description 的 ARIA ID。
- Modal body 有穩定的 `bodyId()`，可以直接作為 renderBlade fragment target。

## Form 與欄位元件

所有輸入元件都繼承 `Field` 並實作 `FieldComponent`，共用穩定 ID、label、required、disabled、readonly、helper、Laravel error bag、old input 與 Linker live binding。一般 attributes 會套在實際的 input、textarea 或 select，而不是外層容器。

```php
use App\Component\Checkbox\Checkbox;
use App\Component\FileUpload\FileUpload;
use App\Component\Select\Select;
use App\Component\TextArea\TextArea;
use App\Component\TextInput\TextInput;
use App\Schema\Form;

$form = Form::make([
    TextInput::make('email', '電子郵件')
        ->type('email')
        ->autocomplete('email')
        ->required()
        ->helperText('作為登入帳號')
        ->state('account.email')
        ->live('validateEmail'),
    TextArea::make('profile.bio', '簡介')->rows(6)->maxLength(500),
    Select::make('roles', '角色')
        ->options(['admin' => '管理員', 'editor' => '編輯者'])
        ->multiple(),
    Checkbox::make('terms', '我同意使用條款')->required(),
    FileUpload::make('avatar', '頭像')
        ->imageOnly()
        ->maxSize(2048),
])->method('PATCH')->action('/profile');
```

- `PUT`、`PATCH`、`DELETE` 自動輸出 Laravel method spoofing，實際 HTML method 為 POST。
- 非 GET Form 預設輸出 CSRF token；可用 `csrf(false)` 明確停用。
- Form 看到直接子層的 `FileUpload` 會自動使用 multipart；也可用 `multipart()` 明確控制。
- `novalidate()` 控制瀏覽器原生驗證。
- password 不從 old input 回填，避免敏感值意外重現。
- Checkbox 自動輸出 unchecked hidden value；Select 的 multiple 模式自動使用 `name[]`。
- FileUpload 是原生同步上傳欄位；既有的大檔分塊上傳仍使用獨立的 FileDrop 元件。

## Tabs 與 Accordion

```php
use App\Component\Accordion\Accordion;
use App\Component\Accordion\AccordionItem;
use App\Component\Tabs\Tab;
use App\Component\Tabs\Tabs;

$tabs = Tabs::make([
    Tab::make('overview', '總覽')->content($summary),
    Tab::make('activity', '活動')->content($activity),
    Tab::make('audit', '稽核')->content($audit)->disabled(),
])->key('account-tabs')->active('overview');

$accordion = Accordion::make([
    AccordionItem::make('shipping', '配送')->content($shipping)->open(),
    AccordionItem::make('billing', '付款')->content($billing),
])->single();
```

- Tabs 使用 WAI-ARIA tablist/tab/tabpanel 關係，並支援方向鍵、Home、End、Enter、Space 與 roving tabindex。
- `activation('automatic')` 在方向鍵移動時立即切換；`manual` 只移動焦點，按 Enter 或 Space 才切換。
- Tabs 狀態存進既有的短生命週期 state store；renderBlade 替換片段後仍能接回目前頁籤。
- Accordion 使用原生 `details` / `summary`，沒有 JavaScript 時仍可完整操作。
- `single()` 使用原生 details `name` 群組，同一時間只展開一項。
- Tab 與 AccordionItem 都要求穩定 key；同一集合中的 key 不可重複。

## Table 與 Pagination

```php
use App\Component\Badge\Badge;
use App\Component\Pagination\Pagination as PaginationComponent;
use App\Component\Table\Column;
use App\Component\Table\Table;

$table = Table::make([
    Column::make('id', '#')->align('end')->wrap(false),
    Column::make('customer.name', '客戶'),
    Column::make('status', '狀態')->formatStateUsing(
        fn (string $state) => Badge::make($state),
    ),
    Column::make('created_at', '建立時間')
        ->sortable(fn ($column, $direction) => request()->fullUrlWithQuery([
            'sort' => $column->key(),
            'direction' => $direction,
        ]))
        ->sortDirection('desc'),
])->records($orders)->rowKey('id')->striped();

$table->pagination(
    PaginationComponent::make($orders)
        ->renderPagesWith(OrderController::class, '#order-results'),
);
```

- Column 預設以 `data_get()` 讀取巢狀 array 或 object，也可用 `stateUsing()` 自訂讀取。
- 普通 cell 值一律 escape；只有 Component、HtmlString 等明確 Htmlable 內容會當作可信 HTML。
- `formatStateUsing()` 可回傳 Badge、Actions 或其他元件，建立顯示與動作欄位。
- `rowKey()` 必須產生唯一的非空字串或整數，避免局部更新時列身份漂移。
- 排序可使用真實 `sortUrl()`，或以 `linkerSort()` 傳送 column 與下一個 direction。
- Pagination 同時支援 LengthAwarePaginator 與 simple Paginator；真實 href 永遠保留，無 JavaScript 仍能導頁。
- `renderPagesWith()` 可局部替換結果區；`linkerPaginate()` 則交由 Stateful 或 Stateless Linker 處理。
- 資料源（Eloquent、Query Builder、Relation、Collection、array、Paginator）、搜尋、篩選器、可切換與可摺疊欄位見 [Table 文件](table.md)。

## TreeView

```php
use App\Component\TreeView\TreeNode;
use App\Component\TreeView\TreeView;

$tree = TreeView::make([
    TreeNode::make('projects', '專案')->icon('info')->children([
        TreeNode::make('framework', 'Framework')->children([
            TreeNode::make('components', '元件')->url('/components')->selected(),
        ]),
        TreeNode::make('website', '網站')->url('/website'),
    ]),
    TreeNode::make('archive', '封存')->disabled(),
])->key('project-navigation')->label('專案導覽');
```

- TreeNode children 具有遞迴型別邊界；TreeView 會偵測循環參照與全樹重複 key。
- 支援 `none`、`single`、`multiple` selection，multiple 會輸出 `aria-multiselectable`。
- selected node 的祖先會自動展開，避免目前選項藏在收合分支中。
- Arrow Up/Down 巡覽可見節點，Arrow Right/Left 展開、收合或移動父子層，另支援 Home、End、`*`、Enter、Space 與文字快速定位。
- expanded 與 selected 使用既有 state store，因此 renderBlade 局部更新後可以恢復操作狀態。
- URL 保留真正連結；disabled node 會移除 href 並停止選取或展開。

## Alert、Callout 與 Toast

```php
use App\Component\Alert\Alert;
use App\Component\Button\Button;
use App\Component\Callout\Callout;
use App\Component\Toast\Toast;

$alert = Alert::make('資料驗證失敗')
    ->title('無法儲存')
    ->danger()
    ->dismissible()
    ->actions([Button::make('重試')->linkerCall('retry')]);

$callout = Callout::make('維護期間仍可查詢資料')->warning();

$toast = Toast::make('資料已更新')
    ->id('profile-saved')
    ->success()
    ->timeout(4500);
```

- danger 使用 assertive alert；其餘型別使用 polite status，並全部設定 `aria-atomic`。
- Alert 與 Callout 的 dismiss 走現有 client state，不發 request；未啟用 dismiss 時完全不建立 state scope。
- Actions 仍受 `ActionComponent` 型別邊界限制，可放 Button、Link、ButtonGroup 或 DropdownMenu。
- Toast 直接接入既有 notify stack、進退場動畫與 timeout runtime，renderBlade 新增的 Toast 也會自動掛載。
- Toast action 可使用既有 Linker、state 或 renderBlade helper；真實業務行為不綁死在通知元件內。

## Tooltip 與 Popover

```php
use App\Component\Button\Button;
use App\Component\Card\Card;
use App\Component\Popover\Popover;
use App\Component\Tooltip\Tooltip;

$tooltip = Tooltip::make(Button::make('說明')->icon('info'), '顯示帳號規則')
    ->id('account-help')
    ->placement('right');

$popover = Popover::make(
    Button::make('篩選'),
    Card::make('進階條件')->body($filterForm),
)
    ->key('order-filters')
    ->title('篩選條件')
    ->placement('bottom', 'end')
    ->stateKey('filtersOpen');
```

- Tooltip 是純文字、非互動說明；使用 `aria-describedby` 連接 trigger，不宣告 `aria-expanded`。
- Popover 是非模態 dialog，可容納任意可渲染內容；需要 title 或 accessible label。
- 兩者共用 viewport-aware 定位，空間不足時會翻轉方向，並限制在可視範圍內。
- Popover 的開關存入既有 state store；外部點擊、Escape 與關閉按鈕都可收合。
- Modal 負責需要焦點鎖與背景 inert 的任務；Popover 適合短暫補充內容，不取代 Modal。

## Breadcrumbs 與 Navigation

```php
use App\Component\Breadcrumbs\BreadcrumbItem;
use App\Component\Breadcrumbs\Breadcrumbs;
use App\Component\Navigation\Navigation;
use App\Component\Navigation\NavigationItem;

$breadcrumbs = Breadcrumbs::make([
    BreadcrumbItem::make('home', '首頁')->url('/'),
    BreadcrumbItem::make('orders', '訂單')->url('/orders'),
    BreadcrumbItem::make('detail', '訂單 #42'),
]);

$navigation = Navigation::make([
    NavigationItem::make('dashboard', '總覽')->url('/dashboard')->icon('menu'),
    NavigationItem::make('orders', '訂單')->children([
        NavigationItem::make('pending', '待處理')->url('/orders/pending')->current(),
        NavigationItem::make('history', '歷史')->url('/orders/history'),
    ]),
])->key('admin-navigation')->single();
```

- Breadcrumbs 自動把最後一項設成 `aria-current="page"`，且只允許最後一項為 current。
- Navigation 使用原生 `details` / `summary` 建立巢狀 disclosure，沒有 JavaScript 仍可操作。
- current item 的祖先分組會自動展開；全樹會檢查循環參照與重複 key。
- branch 專責展開子導覽，不能同時具有 URL、current 或 disabled 語意。
- 所有 URL 仍通過 SafeUrl 白名單；一般 label、description、badge 預設 escape。

## SearchInput 與 Combobox

```php
use App\Component\Combobox\Combobox;
use App\Component\Combobox\ComboboxOption;
use App\Component\SearchInput\SearchInput;

$search = SearchInput::make('query', '搜尋訂單')
    ->placeholder('編號或客戶名稱')
    ->clearable()
    ->submitButton('搜尋')
    ->live('search', debounce: 300);

$country = Combobox::make('country', '國家')
    ->options([
        ComboboxOption::make('tw', '台灣')->keywords(['Taiwan', 'Taipei']),
        ComboboxOption::make('jp', '日本'),
    ])
    ->placeholder('搜尋國家')
    ->state('filters.country');
```

- SearchInput 是固定 `type="search"` 的 Field，保留原生 Form submit，清除時會送出 input/change 事件。
- Combobox 顯示欄位只搜尋 label；真正提交、state 與 Linker 綁定都落在 hidden value 欄位。
- Combobox 是 strict selection：輸入文字不會直接成為提交值，必須選取清單中的 option。
- 支援方向鍵、Home、End、Enter、Escape、滑鼠選取、disabled option 與空結果提示。
- old input 優先於 configured selected，與其他 Field 的 Laravel 回填語意一致。

## Toggle、Slider、Rating 與 ColorPicker

```php
use App\Component\ColorPicker\ColorPicker;
use App\Component\Rating\Rating;
use App\Component\Slider\Slider;
use App\Component\Toggle\Toggle;

$enabled = Toggle::make('enabled', '啟用通知')
    ->checked()
    ->value('yes')
    ->uncheckedValue('no');

$volume = Slider::make('volume', '音量')
    ->range(0, 100)
    ->step(5)
    ->value(75)
    ->unit('%');

$quality = Rating::make('quality', '品質評分')
    ->max(5)
    ->value(4)
    ->clearable();

$brandColor = ColorPicker::make('brand_color', '品牌色彩')
    ->value('#4F46E5')
    ->presets(['#4F46E5', '#059669', '#E11D48']);
```

- Toggle 使用原生 checkbox 與 `role="switch"`，保留 checked／unchecked 提交值及鍵盤能力。
- Slider 使用原生 range；output、ARIA value text 與軌道進度會隨 input 和 state 更新。
- Rating 是原生 radio group，支援 1–10 級、required、清除、old input 與 readonly 提交。
- ColorPicker 以 hidden input 作為唯一 canonical value，色彩控制、文字輸入與 presets 都同步到同一值。
- ColorPicker 接受 `#RGB` 或 `#RRGGBB`，渲染前正規化；任意 CSS 色彩字串不會進入 style。
- 四種欄位都延續 Field 的 helper、error bag、state、Linker live binding 與 renderBlade 能力。

## Progress、Loading 與 Stepper

```php
use App\Component\ProgressBar\ProgressBar;
use App\Component\ProgressIndicator\ProgressIndicator;
use App\Component\Skeleton\Skeleton;
use App\Component\Spinner\Spinner;
use App\Component\Stepper\Step;
use App\Component\Stepper\Stepper;

$upload = ProgressBar::make('上傳進度')
    ->range(0, 200)
    ->value(75)
    ->unit(' MB')
    ->showLabel()
    ->showValue();

$health = ProgressIndicator::make('設定完成度')
    ->value(80)
    ->showValue()
    ->color('success');

$loading = Skeleton::make('訂單載入中')->lines(4)->animation('wave');
$spinner = Spinner::make('正在儲存')->size('sm');

$checkout = Stepper::make([
    Step::make('cart', '購物車')->url('/checkout/cart'),
    Step::make('shipping', '配送資料')->url('/checkout/shipping'),
    Step::make('payment', '付款'),
])->active('shipping')->label('結帳流程');
```

- ProgressBar 與圓形 ProgressIndicator 共用 min、max、value 與顯示單位契約；value 為 `null` 時進入 indeterminate，不偽造 `aria-valuenow`。
- 進度值先限制在宣告範圍內，再轉成百分比與 SVG dash offset；inline style 不接受外部 CSS 字串。
- Spinner 與 Skeleton 預設提供 loading status；若相鄰內容已經提供可存取名稱，可用 `decorative()` 避免重複播報。
- Skeleton 尺寸只接受正數或受限的 CSS length，文字骨架最多 20 行，circle 會維持等寬高。
- Stepper 只接受 Step，並檢查唯一 key、安全 URL、單一 current/error 與 disabled active 等不變條件。
- `active('key')` 會推導 complete/current/pending；不指定 active 時也可在 Step 上明確標記 `complete()`、`current()` 或 `error()`。
- Step 的真實 href 會保留漸進增強能力；disabled Step 改用 `aria-disabled` 的 span，且不掛載互動屬性。

## Avatar、ItemList、Quote、Carousel 與 Video

```php
use App\Component\Avatar\Avatar;
use App\Component\Carousel\Carousel;
use App\Component\Carousel\CarouselSlide;
use App\Component\Image\Image;
use App\Component\ItemList\ItemList;
use App\Component\ItemList\ListItem;
use App\Component\Quote\Quote;
use App\Component\Video\Video;
use App\Component\Video\VideoSource;
use App\Component\Video\VideoTrack;

$owner = Avatar::make('Ada Lovelace', '/people/ada.jpg')->status('online');

$settings = ItemList::make([
    ListItem::make('profile', '個人資料')->icon('user')->url('/settings/profile')->current(),
    ListItem::make('security', '安全性')->description('密碼與兩步驟驗證'),
])->divided()->label('設定項目');

$quote = Quote::make('簡單是可靠性的前提。')
    ->author('Edsger W. Dijkstra')
    ->source('Selected Writings');

$tour = Carousel::make([
    CarouselSlide::make('overview', Image::make('/slides/overview.jpg', '產品總覽')),
    CarouselSlide::make('workflow', Image::make('/slides/workflow.jpg', '工作流程')),
])->key('product-tour')->autoplay(5);

$video = Video::make(null, '產品操作示範')
    ->sources([
        VideoSource::make('/media/demo.webm', 'video/webm'),
        VideoSource::make('/media/demo.mp4', 'video/mp4'),
    ])
    ->tracks([
        VideoTrack::make('/media/zh-TW.vtt', 'captions', '繁體中文', 'zh-TW')->default(),
    ])
    ->poster('/media/demo-poster.jpg');
```

- Avatar 有圖片與 initials fallback，支援尺寸、形狀及 presence status；來源 URL 沿用媒體安全白名單。
- PHP 的 `list` 是保留語法，因此公開清單 API 命名為 `ItemList`；它只接受具唯一 key 的 ListItem。
- ItemList 保留 `ul`／`ol` 原生結構、start、current、disabled 與真實 href；一般文字 escape，Htmlable 才是可信內容。
- Quote 使用 `figure`、`blockquote`、`figcaption`、`cite` 語意，來源連結同樣通過 SafeUrl。
- Carousel 使用 ARIA carousel／slide 關係，支援控制鈕、indicators、方向鍵、Home、End 與短生命週期 active state。
- 自動輪播限制在 2–60 秒，使用者 hover、focus、切換背景頁或偏好 reduced motion 時會暫停，並永遠提供播放／暫停控制。
- Video 保留原生 controls，支援多格式 VideoSource、VideoTrack、poster、preload、尺寸與 CORS token。
- autoplay 會自動開啟 muted；若後續取消 muted 或移除 controls，渲染期會拒絕不安全的播放組合。

## Header、Footer、Hero、FieldSet 與可及性元件

```php
use App\Component\Button\Button;
use App\Component\FieldSet\FieldSet;
use App\Component\FileUpload\FileUpload;
use App\Component\Footer\Footer;
use App\Component\Header\Header;
use App\Component\Hero\Hero;
use App\Component\Image\Image;
use App\Component\SkipLink\SkipLink;
use App\Component\TextInput\TextInput;
use App\Component\VisuallyHidden\VisuallyHidden;
use App\Schema\Form;

$skip = SkipLink::make('main-content');

$header = Header::make('CG Framework')
    ->brand('CG Framework', '/')
    ->content([$primaryNavigation])
    ->actions([Button::make('登入')])
    ->sticky();

$hero = Hero::make('從 Component 組合成完整產品')
    ->eyebrow('Composable UI')
    ->description('保持型別邊界，同時保留 Blade 與 Linker 能力。')
    ->media(Image::make('/images/framework.jpg', '框架元件示意'))
    ->actions([Button::make('開始建立')]);

$form = Form::make([
    FieldSet::make('個人資料', [
        TextInput::make('name', '姓名'),
        FileUpload::make('avatar', '頭像'),
    ])->description('這些欄位會顯示在公開資料中')->columns(2),
]);

$footer = Footer::make('© 2026 CG Framework')->columns([$legalLinks]);
$screenReaderHint = VisuallyHidden::make('按 Escape 可關閉')->as('p');
```

- Header、Footer 使用原生 landmark，內部內容仍以 Component 集合和 Actions 型別邊界組合。
- Hero 的標題層級與視覺尺寸分離，支援 eyebrow、description、任意 body、typed actions 與單一 media Component。
- 一般結構文字預設 escape；Logo、標題或 copyright 只有明確傳入 Htmlable 時才保留 HTML。
- FieldSet 使用原生 `fieldset`／`legend`，description 會以 `aria-describedby` 連接，隱藏 legend 仍保留給輔助技術。
- `RequiresMultipart` 現在是可遞迴查詢的契約；FileUpload 即使位於 FieldSet 或 Stack 內，Form 仍會自動輸出 multipart。
- SkipLink 驗證目標 ID；啟動後會暫時讓不可聚焦的 landmark 接收焦點，blur 後恢復原有 tabindex。
- VisuallyHidden 支援 span、div、p，`focusable()` 可在鍵盤焦點進入時顯示內容。

## DateInput、DatePicker 與 RichTextEditor

```php
use App\Component\DateInput\DateInput;
use App\Component\DatePicker\DatePicker;
use App\Component\RichTextEditor\RichTextEditor;

$startsAt = DateInput::make('starts_at', '開始時間')
    ->mode('datetime-local')
    ->min('2026-09-01T00:00')
    ->max('2026-09-30T23:59')
    ->step(900);

$birthday = DatePicker::make('birthday', '生日')
    ->min('1900-01-01')
    ->max('2030-12-31')
    ->displayFormat('Y/m/d')
    ->weekStartsOn(1)
    ->clearable();

$body = RichTextEditor::make('body', '文章內容')
    ->tools(['bold', 'italic', 'heading2', 'bulletList', 'blockquote'])
    ->height('lg')
    ->maxLength(10000)
    ->state('article.body')
    ->live('preview');

// 寫入資料庫前可重用完全相同的伺服器白名單。
$safeHtml = RichTextEditor::sanitize($request->string('body')->toString());
```

- DateInput 支援 date、datetime-local、time、month、week，會嚴格檢查真實日期、min/max、step 與 old input。
- DatePicker 初始輸出仍是原生 `input[type=date]`；runtime 成功掛載後才切換成日曆 UI，因此沒有 JavaScript 仍可填寫。
- DatePicker 日曆支援方向鍵、Home、End、Page Up／Down、月份邊界、min/max、星期起始日及四種有限顯示格式。
- DateInput 與 DatePicker 的 canonical value 都固定為 ISO 格式，顯示格式不會改變 Form、state 或 Linker 收到的值。
- RichTextEditor 使用 contenteditable 作為操作介面、textarea 作為唯一提交值，old input 仍優先於 configured value。
- Rich text 在伺服器輸出前通過 Symfony HtmlSanitizer；script、事件屬性、style、iframe 與不安全 href 不會進入 DOM。
- 貼上內容預設轉成純文字；送出前仍應呼叫 `RichTextEditor::sanitize()`，因為任何客戶端驗證都不是信任邊界。
- required、readonly、disabled、helper、error bag、state、Linker live binding 與字數限制都沿用 Field 契約。

## File 與 Sound

```php
use App\Component\File\File;
use App\Component\Sound\Sound;
use App\Component\Sound\SoundSource;
use App\Component\Sound\SoundTrack;

$report = File::make('季度報告.pdf', '/files/report.pdf')
    ->description('財務與營運摘要')
    ->sizeBytes(1_572_864)
    ->mimeType('application/pdf')
    ->download('quarterly-report.pdf')
    ->newTab();

$interview = Sound::make(null, '產品訪談')
    ->sources([
        SoundSource::make('/audio/interview.opus', 'audio/ogg'),
        SoundSource::make('/audio/interview.mp3', 'audio/mpeg'),
    ])
    ->tracks([
        SoundTrack::make('/audio/zh-TW.vtt', 'captions', '繁體中文', 'zh-TW')->default(),
        SoundTrack::make('/audio/chapters.vtt', 'chapters', '章節'),
    ])
    ->transcript($transcriptComponents, '閱讀逐字稿')
    ->showLabel();
```

- File 負責既有檔案的呈現與下載，FileUpload 則負責表單上傳；兩者不共用含糊的狀態。
- File URL 通過 SafeUrl，下載檔名拒絕路徑分隔符與控制字元；disabled 狀態不輸出 href、download 或互動掛載資訊。
- 檔名與說明預設 escape，只有明確傳入 Htmlable 的內容視為可信 HTML；大小、MIME、修改時間與副檔名是可選 metadata。
- Sound 使用原生 audio controls 並刻意不提供 autoplay API，保留使用者對聲音播放的控制權。
- SoundSource 只接受安全 URL 與 `audio/*` MIME；SoundTrack 驗證 kind、語言需求，且一個音訊最多只能有一條 default track。
- Transcript 使用原生 details/summary，內容仍遵循 Component 集合的字串 escape 與 Htmlable 信任邊界。

## Component Catalog 與產品化入口

`ComponentCatalog` 是元件探索、文件產生器與外部擴充共用的單一事實來源。內建的 60 個頂層元件全部列在 `BuiltinComponents`，刻意不掃描目錄：新增 PHP 檔案不會在沒有 code review 註冊差異的情況下悄悄成為公開 API。

```php
use App\Component\Catalog\ComponentCatalog;

$catalog = app(ComponentCatalog::class);

$allFields = $catalog->all('field');
$media = $catalog->search('audio');
$buttonClass = $catalog->get('button')->componentClass();
```

應用程式或第三方套件可在 `config/cg-components.php` 的 `extensions` 顯式加入定義；每筆定義包含穩定 id、Component class、category、package 與 since。Catalog 會拒絕重複 id、重複 class、未知分類及非 Component 類別，批次註冊失敗時不會留下半套資料。

```bash
php artisan component:list
php artisan component:list --category=field
php artisan component:list --search=audio --json
```

開發展示頁位於 `/component-catalog`，由 `CG_COMPONENT_SHOWCASE` 控制；停用時固定回傳 404。它不是手寫假的 HTML，而是實際透過 Component → Schema → Page → Cluster 組成。Cluster 的 `activePage('key')` 可選定並渲染一個 Page，同一次 render 中 lazy page 只解析一次；未啟用 active page rendering 的既有 Cluster 仍維持純導覽行為。

`/shop-demo` 則是完整產品情境：6 項商品、分類、詳情、Session 購物車、POST 更新、結帳驗證及 Demo 訂單完成頁，全程重用同一套元件與組合邊界。實作與安全限制詳見 [shop-demo.md](shop-demo.md)。

套件抽離與 SemVer 邊界詳見 [package-boundary.md](package-boundary.md)。

## 開發者工具與變更閘門

新元件由 scaffold 建立共置 PHP class 與 Blade view，並在 `BuiltinComponents` 的固定 marker 前加入顯式 Catalog 定義。執行期仍只讀取明確註冊，不做目錄掃描。

```bash
php artisan make:component MetricCard --type=component --category=content --dry-run
php artisan make:component StatusSelect --type=field
php artisan make:component ExportButton --type=action
```

`--dry-run` 可先檢查路徑與註冊內容；既有檔案預設不覆寫，確認後才使用 `--force`。`--no-register` 適合建立共置 helper，但頂層公開元件仍應加入 Catalog。Field 與 Action scaffold 會固定使用對應 category，避免 class 契約與分類分歧。

提交前執行完整元件閘門：

```bash
composer test:components
npm run test:js
npm run build
```

其中 `component:lint` 比對 Catalog 與頂層元件目錄，並檢查 class、抽象狀態、`make()`、Field／Action 契約、共置 view 與 SemVer `since`。它只在開發期掃描，production Catalog 仍是顯式定義。

`component:snapshot --check` 比對公開 fluent API。簽章依 declaring type 去重，避免 60 個元件各自重複基底方法；確認是有意的公開 API 變更後，執行 `php artisan component:snapshot --force` 更新基線。

`component:visual-snapshot --check` 比對四個實際 showcase 的正規化 HTML 與 Component CSS checksum。這一層能攔截 DOM、ARIA、class 與樣式來源漂移，但不是瀏覽器像素截圖；像素與互動情境會由第 17 階段的瀏覽器品質層負責。
