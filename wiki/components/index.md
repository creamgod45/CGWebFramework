# 元件總覽

框架內建 **61 個元件**，全部用 PHP 組合、在伺服器渲染成 HTML。每個元件都實作 `Htmlable`，可以直接在 Blade 輸出，也可以放進 Schema、Page、Cluster 組成整頁。

## 三十秒上手

在 controller 或頁面類別裡組出節點：

```php
use Cg\ComponentFramework\Component\Button\Button;
use Cg\ComponentFramework\Component\Card\Card;
use Cg\ComponentFramework\Component\TextInput\TextInput;
use Cg\ComponentFramework\Page\Page;
use Cg\ComponentFramework\Schema\Form;

$page = Page::make('聯絡我們')
    ->key('contact')
    ->schemas([
        Form::make([
            Card::make('留下訊息')->body([
                TextInput::make('email', 'Email')->type('email')->required(),
                Button::make('送出')->type('submit')->color('primary'),
            ]),
        ])->action('/contact'),
    ]);

return view('page', ['page' => $page]);
```

在 Blade 裡輸出：

```blade
{{ $page }}
```

::: tip 命名空間
本頁範例使用套件命名空間 `Cg\ComponentFramework\`（空白專案、Composer 安裝）。如果你直接在這個 repo 的原始碼裡開發，命名空間是 `App\`，例如 `App\Component\Card\Card`。
:::

## 組合方式

| 層級 | 類別 | 用途 |
|---|---|---|
| Component | `Card`、`Button`… | 單一介面元件 |
| Schema | `Form`、`Entries`、`Actions` | 一組元件：表單（會輸出 `<form>`）、一般內容、動作列 |
| Page | `Page` | 一頁，由多個 Schema 組成 |
| Cluster | `Cluster` | 多個 Page 的群組（例如同一功能的多個分頁） |

字串預設會被 HTML escape；只有傳入 `HtmlString` 或另一個元件時才視為可信的 HTML。

## 全部元件

### [基礎呈現](./primitive)

最小的呈現單位：圖示、標題、圖片、標籤與排版容器。

| 元件 | ID | 說明 |
|---|---|---|
| [Icon](./primitive#icon) | `icon` | 內建 SVG 圖示。沒有 label 時視為裝飾，螢幕閱讀器會略過。 |
| [Heading](./primitive#heading) | `heading` | 標題文字，語意層級（h1–h6）與視覺大小分開設定。 |
| [Image](./primitive#image) | `image` | 圖片，必須提供替代文字；可設定尺寸、裁切方式與是否立即載入。 |
| [Badge](./primitive#badge) | `badge` | 小型狀態標籤，用來標示分類、狀態或數量。 |
| [Label](./primitive#label) | `label` | 表單標籤，可綁定欄位 id、標示必填，或只給螢幕閱讀器看。 |
| [Separator](./primitive#separator) | `separator` | 分隔線，可加上中間的文字，支援水平與垂直。 |
| [Stack](./primitive#stack) | `stack` | 排版容器，把子元件依方向、間距與對齊排列。 |

### [動作](./action)

使用者按下去會發生事情的元件。全部共用「動作元件」的方法（顏色、大小、圖示、開關 Modal、呼叫 Linker）。

| 元件 | ID | 說明 |
|---|---|---|
| [Button](./action#button) | `button` | 按鈕。可送出表單、切換前端狀態、開關 Modal，或呼叫 Linker 方法。 |
| [ButtonGroup](./action#buttongroup) | `button-group` | 把多個按鈕或連結組成一組，可相連顯示。 |
| [DropdownMenu](./action#dropdownmenu) | `dropdown-menu` | 下拉選單，把次要動作收進一個按鈕裡。 |
| [Link](./action#link) | `link` | 連結，外觀可以和按鈕一致；支援新分頁、下載與 rel。 |

### [輸入欄位](./field)

表單輸入。全部共用「欄位元件」的方法（標籤、說明、錯誤、必填、停用、綁定前端狀態）。

| 元件 | ID | 說明 |
|---|---|---|
| [Checkbox](./field#checkbox) | `checkbox` | 核取方塊，可設定勾選與未勾選時送出的值。 |
| [ColorPicker](./field#colorpicker) | `color-picker` | 顏色選擇器，可提供預設色票。 |
| [Combobox](./field#combobox) | `combobox` | 可輸入搜尋的下拉選單，適合選項很多的情況。 |
| [DateInput](./field#dateinput) | `date-input` | 瀏覽器原生的日期／時間欄位（date、datetime-local、time、month、week）。 |
| [DatePicker](./field#datepicker) | `date-picker` | 自訂樣式的日曆選擇器，可設定顯示格式與週起始日。 |
| [FileUpload](./field#fileupload) | `file-upload` | 檔案上傳欄位，可限制類型、大小與數量。放進 Form 會自動改成 multipart。 |
| [RadioButton](./field#radiobutton) | `radio-button` | 單選按鈕。同一組使用相同的 name，各自給不同的 value。 |
| [Rating](./field#rating) | `rating` | 星等評分欄位。 |
| [RichTextEditor](./field#richtexteditor) | `rich-text-editor` | 所見即所得編輯器，送出的 HTML 會在伺服器端過濾。 |
| [SearchInput](./field#searchinput) | `search-input` | 搜尋框，可附清除按鈕與送出按鈕。 |
| [SegmentedControl](./field#segmentedcontrol) | `segmented-control` | 分段切換，少量互斥選項並排顯示。 |
| [Select](./field#select) | `select` | 原生下拉選單。選項陣列的值若是陣列，會變成選項群組（optgroup）。 |
| [Slider](./field#slider) | `slider` | 滑桿，設定範圍、間隔與單位。 |
| [TextArea](./field#textarea) | `text-area` | 多行文字欄位。 |
| [TextInput](./field#textinput) | `text-input` | 單行輸入欄位，支援 email、password、number 等 HTML 類型。 |
| [Toggle](./field#toggle) | `toggle` | 開關，語意上是核取方塊，適合「立即生效」的設定。 |

### [資料組合](./data)

呈現結構化資料：表格、圖表、分頁標籤、摺疊面板、清單與樹狀結構。

| 元件 | ID | 說明 |
|---|---|---|
| [Chart](./data#chart) | `chart` | 圖表（預設 amCharts），支援折線、長條、圓餅、甘特圖等。詳細設定見「進階 → 圖表」。 |
| [Accordion](./data#accordion) | `accordion` | 摺疊面板。single() 讓同時只展開一個。 |
| [ItemList](./data#itemlist) | `item-list` | 項目清單，每列可有說明、附註、圖示與連結。 |
| [Table](./data#table) | `table` | 資料表格（Filament 風格）：資料源可直接接 Eloquent、Query Builder、Collection、array 或 Paginator；支援搜尋、篩選、排序、分組、彙總、類 Excel 公式、欄位群組、可切換／可摺疊欄位與窄螢幕堆疊。完整說明見[進階：Table 資料表](../advanced/table)。 |
| [Tabs](./data#tabs) | `tabs` | 分頁標籤，切換是純前端狀態、不發請求。 |
| [TreeView](./data#treeview) | `tree-view` | 樹狀結構，支援展開、單選或多選。 |

### [回饋](./feedback)

告訴使用者發生了什麼事：提示、強調區塊與浮動通知。

| 元件 | ID | 說明 |
|---|---|---|
| [Alert](./feedback#alert) | `alert` | 頁面上的提示訊息，可關閉、可附動作按鈕。 |
| [Callout](./feedback#callout) | `callout` | 強調區塊，用來放說明、注意事項或提醒。 |
| [Toast](./feedback#toast) | `toast` | 浮動通知，數秒後自動消失。 |

### [導覽](./navigation)

在頁面之間移動：麵包屑、導覽選單與分頁。

| 元件 | ID | 說明 |
|---|---|---|
| [Breadcrumbs](./navigation#breadcrumbs) | `breadcrumbs` | 麵包屑導覽，最後一項用 current() 標示目前頁面。 |
| [Navigation](./navigation#navigation) | `navigation` | 導覽選單，支援巢狀項目、徽章與水平／垂直排列。 |
| [Pagination](./navigation#pagination) | `pagination` | 分頁導覽，直接吃 Laravel 的 Paginator。 |

### [狀態與流程](./status)

進度與載入狀態。

| 元件 | ID | 說明 |
|---|---|---|
| [ProgressBar](./status#progressbar) | `progress-bar` | 進度條，可顯示數值與單位。 |
| [ProgressIndicator](./status#progressindicator) | `progress-indicator` | 環形進度指示，可自訂範圍。 |
| [Skeleton](./status#skeleton) | `skeleton` | 載入中的佔位骨架。 |
| [Spinner](./status#spinner) | `spinner` | 旋轉的載入指示。 |
| [Stepper](./status#stepper) | `stepper` | 步驟指示，顯示流程進行到哪一步。 |

### [內容與媒體](./content)

內容與媒體：卡片、頭像、輪播、檔案、引言、音訊與影片。

| 元件 | ID | 說明 |
|---|---|---|
| [Avatar](./content#avatar) | `avatar` | 頭像。沒有圖片時自動顯示名字縮寫，可加上線上狀態。 |
| [Card](./content#card) | `card` | 卡片，最常用的內容容器；可放標題、說明、內容、動作與圖片。 |
| [Carousel](./content#carousel) | `carousel` | 輪播，支援自動播放、循環與淡入淡出。 |
| [File](./content#file) | `file` | 檔案下載卡，顯示檔名、大小、類型與修改時間。 |
| [Quote](./content#quote) | `quote` | 引言，可標註作者與出處。 |
| [Sound](./content#sound) | `sound` | 音訊播放器，可加多個來源、字幕軌與逐字稿。 |
| [Video](./content#video) | `video` | 影片播放器，可設定封面、字幕軌與播放選項。 |

### [浮動介面](./overlay)

浮在頁面上的介面：對話框、抽屜、浮動內容與提示文字。

| 元件 | ID | 說明 |
|---|---|---|
| [Drawer](./overlay#drawer) | `drawer` | 側邊抽屜。用 openButton() 產生開啟按鈕，抽屜本身也要放進頁面。 |
| [Modal](./overlay#modal) | `modal` | 對話框。開關是純前端狀態、不發請求；用 openButton() 產生開啟按鈕。 |
| [Popover](./overlay#popover) | `popover` | 點擊後出現的浮動內容，可放任何元件。 |
| [Tooltip](./overlay#tooltip) | `tooltip` | 滑過或聚焦時出現的簡短提示文字。 |

### [頁面結構](./structure)

頁面骨架：頁首、頁尾、主視覺與欄位群組。

| 元件 | ID | 說明 |
|---|---|---|
| [FieldSet](./structure#fieldset) | `field-set` | 欄位群組（fieldset），把相關欄位放在同一個標題下，可分欄。 |
| [Footer](./structure#footer) | `footer` | 頁尾，放版權、連結與動作。 |
| [Header](./structure#header) | `header` | 頁首，放品牌、導覽與右側動作，可固定在頂端。 |
| [Hero](./structure#hero) | `hero` | 頁面主視覺區塊：大標題、說明、圖片與主要行動按鈕。 |

### [可及性](./accessibility)

無障礙輔助元件。

| 元件 | ID | 說明 |
|---|---|---|
| [SkipLink](./accessibility#skiplink) | `skip-link` | 「跳到主要內容」連結，只在鍵盤聚焦時出現。 |
| [VisuallyHidden](./accessibility#visuallyhidden) | `visually-hidden` | 畫面上隱藏、但螢幕閱讀器讀得到的文字。 |

## 所有元件共用方法

- `key(?string $key = null)`：穩定識別碼；同一層不可重複，Modal、Tabs 等元件靠它對應前端狀態。
- `visible(Closure|bool $condition = true)`：條件顯示，可傳 Closure。
- `hidden(Closure|bool $condition = true)`：visible 的反向。
- `class(array|string $classes)`：加上根節點的 CSS class。
- `attributes(array $attributes)`：設定根節點的 HTML 屬性。
- `view(string $view)`：換成自己的 Blade view（覆寫單一元件的 HTML）。
- `renderObject(string $name, array $allow = ['render'])`：把這個節點標成 renderBlade 物件並授權能力（例如 state:read）。
- `linker(string $alias, array $params = [])`：把這個節點綁到 Linker 元件。

::: details 其餘方法
- `attribute(string $name, mixed $value = true)`
- `renderAuto(string $controller, string $method = 'components', array $params = [], array $extra = [])`
- `renderBlade(string $controller, string $method = 'components', array $params = [], ?string $target = null, array $extra = [])`
- `stateless(string $alias)`
:::

## 動作元件共用方法

適用：Button、Link、DropdownMenu。

- `color(string $color)`：顏色：neutral · primary · success · warning · danger · info。
- `size(string $size)`：大小：sm · md · lg。
- `variant(string $variant)`：樣式：solid · outline · ghost。
- `icon(Icon|Closure|string|null $icon, string $position = 'before')`：圖示，position 可為 before 或 after。
- `iconOnly(?string $accessibleLabel = null)`：只顯示圖示，文字改給螢幕閱讀器。
- `disabled(Closure|bool $condition = true)`：停用。
- `opensModal(string $key)`：按下時開啟指定 key 的 Modal／Drawer。
- `closesModal(string $key)`：按下時關閉指定 key 的 Modal／Drawer。
- `stateSet(string $key, mixed $value)`：按下時寫入前端狀態。
- `stateToggle(string $key)`：按下時切換布林前端狀態。
- `linkerCall(string $method, array|string|null $args = null, array $extra = [], array|string|null $confirm = null, string $on = 'click', ?int $debounce = null, bool $prevent = true)`：按下時呼叫 Linker 方法（可帶參數、確認對話框、防抖）。

## 欄位元件共用方法

適用：所有「輸入欄位」分類的元件。第一個參數 `name` 就是送出的欄位名稱。

- `label(Htmlable|Closure|string|null $label)`：欄位標籤。
- `helperText(Closure|string|null $text)`：欄位下方的說明文字。
- `error(Closure|string|null $message, string $bag = 'default')`：錯誤訊息；預設會自動讀取 Laravel 驗證錯誤。
- `required(Closure|bool $condition = true)`：必填。
- `disabled(Closure|bool $condition = true)`：停用（不會送出）。
- `readOnly(Closure|bool $condition = true)`：唯讀（會送出）。
- `id(?string $id)`：自訂 id；預設由 name 產生。
- `state(string $key)`：把值綁到前端狀態 key（renderBlade state）。
- `live(string $method, array|string|null $args = null, ?int $debounce = 300, array $extra = [])`：值改變時呼叫 Linker 方法（預設防抖 300ms）。

::: details 其餘方法
- `errorBag(string $bag)`
- `linkerCall(string $method, array|string|null $args = null, array $extra = [], array|string|null $confirm = null, string $on = 'click', ?int $debounce = null, bool $prevent = true)`
:::

## 相關指令

```bash
php artisan component:list
php artisan component:list --json
```

要新增自己的元件或覆寫內建元件，見空白專案 README 的「覆寫框架」。

---

<small>這一頁由 `scripts/wiki-components/generate.php` 依原始碼產生，範例都經過實際渲染驗證。</small>
