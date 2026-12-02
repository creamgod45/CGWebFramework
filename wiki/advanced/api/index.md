# API 字典

cg-components 全部公開類別與方法的完整清單：參數型別、預設值、回傳型別、可用選項值與繼承關係。內容直接從原始碼反射產生，和程式永遠一致。

## 怎麼讀

- **方法簽名**照 PHP 寫法：`color(string $color)`。有預設值的參數可以省略。
- 回傳 `static` 的方法可以串接（fluent），例如 `Button::make('儲存')->color('primary')->size('lg')`。
- **常數**列出某個方法接受的值，例如 `COLORS` 就是 `color()` 可以傳的值；傳其他值會丟 `InvalidArgumentException`。
- 型別裡的 `Closure` 表示可以傳一個函式，渲染時才求值。
- 標示「不可繼承」的是 `final` 類別：不能用子類別覆寫，請改用 config 或它提供的註冊方法擴充。
- 命名空間以套件為準（`Cg\ComponentFramework\`）；在本 repo 原始碼裡是 `App\`。

## 分頁

| 頁面 | 內容 |
|---|---|
| [核心類別](./core) | 18 個：基底、契約、Schema／Page／Cluster、Catalog、圖表驅動 |
| [元件類別](./components) | 61 個 Catalog 公開元件 |
| [輔助節點](./helpers) | 16 個輔助節點（Column、Tab、Step…） |
| [方法索引](./methods) | 447 個方法名稱 A–Z |

## 類別索引 A–Z

| 類別 | 種類 | 所在頁面 |
|---|---|---|
| [`Accordion`](./components#accordion) | 類別 | 元件類別 |
| [`AccordionItem`](./helpers#accordionitem) | 類別 | 輔助節點 |
| [`Action`](./core#action) | 抽象類別 | 核心類別 |
| [`ActionComponent`](./core#actioncomponent) | 介面 | 核心類別 |
| [`Actions`](./core#actions) | final 類別 | 核心類別 |
| [`Alert`](./components#alert) | 類別 | 元件類別 |
| [`Avatar`](./components#avatar) | 類別 | 元件類別 |
| [`Badge`](./components#badge) | 類別 | 元件類別 |
| [`BreadcrumbItem`](./helpers#breadcrumbitem) | 類別 | 輔助節點 |
| [`Breadcrumbs`](./components#breadcrumbs) | 類別 | 元件類別 |
| [`Button`](./components#button) | 類別 | 元件類別 |
| [`ButtonGroup`](./components#buttongroup) | 類別 | 元件類別 |
| [`Callout`](./components#callout) | 類別 | 元件類別 |
| [`Card`](./components#card) | 類別 | 元件類別 |
| [`Carousel`](./components#carousel) | 類別 | 元件類別 |
| [`CarouselSlide`](./helpers#carouselslide) | 類別 | 輔助節點 |
| [`Chart`](./components#chart) | 類別 | 元件類別 |
| [`ChartDriverManager`](./core#chartdrivermanager) | final 類別 | 核心類別 |
| [`ChartSeries`](./helpers#chartseries) | final 類別 | 輔助節點 |
| [`Checkbox`](./components#checkbox) | 類別 | 元件類別 |
| [`Cluster`](./core#cluster) | 類別 | 核心類別 |
| [`ColorPicker`](./components#colorpicker) | 類別 | 元件類別 |
| [`Column`](./helpers#column) | 類別 | 輔助節點 |
| [`ColumnGroup`](./helpers#columngroup) | 類別 | 輔助節點 |
| [`Combobox`](./components#combobox) | 類別 | 元件類別 |
| [`ComboboxOption`](./helpers#comboboxoption) | 類別 | 輔助節點 |
| [`Component`](./core#component) | 抽象類別 | 核心類別 |
| [`ComponentCatalog`](./core#componentcatalog) | final 類別 | 核心類別 |
| [`ComponentCategory`](./core#componentcategory) | 列舉 | 核心類別 |
| [`ComponentDefinition`](./core#componentdefinition) | final 類別 | 核心類別 |
| [`DateInput`](./components#dateinput) | 類別 | 元件類別 |
| [`DatePicker`](./components#datepicker) | 類別 | 元件類別 |
| [`Drawer`](./components#drawer) | 類別 | 元件類別 |
| [`DropdownMenu`](./components#dropdownmenu) | 類別 | 元件類別 |
| [`Entries`](./core#entries) | final 類別 | 核心類別 |
| [`Field`](./core#field) | 抽象類別 | 核心類別 |
| [`FieldComponent`](./core#fieldcomponent) | 介面 | 核心類別 |
| [`FieldSet`](./components#fieldset) | 類別 | 元件類別 |
| [`File`](./components#file) | 類別 | 元件類別 |
| [`FileUpload`](./components#fileupload) | 類別 | 元件類別 |
| [`Footer`](./components#footer) | 類別 | 元件類別 |
| [`Form`](./core#form) | final 類別 | 核心類別 |
| [`Header`](./components#header) | 類別 | 元件類別 |
| [`Heading`](./components#heading) | 類別 | 元件類別 |
| [`Hero`](./components#hero) | 類別 | 元件類別 |
| [`Icon`](./components#icon) | 類別 | 元件類別 |
| [`Image`](./components#image) | 類別 | 元件類別 |
| [`ItemList`](./components#itemlist) | 類別 | 元件類別 |
| [`Label`](./components#label) | 類別 | 元件類別 |
| [`Link`](./components#link) | 類別 | 元件類別 |
| [`ListItem`](./helpers#listitem) | 類別 | 輔助節點 |
| [`Modal`](./components#modal) | 類別 | 元件類別 |
| [`Navigation`](./components#navigation) | 類別 | 元件類別 |
| [`NavigationItem`](./helpers#navigationitem) | 類別 | 輔助節點 |
| [`Node`](./core#node) | 抽象類別 | 核心類別 |
| [`Page`](./core#page) | 類別 | 核心類別 |
| [`Pagination`](./components#pagination) | 類別 | 元件類別 |
| [`Popover`](./components#popover) | 類別 | 元件類別 |
| [`ProgressBar`](./components#progressbar) | 類別 | 元件類別 |
| [`ProgressIndicator`](./components#progressindicator) | 類別 | 元件類別 |
| [`Quote`](./components#quote) | 類別 | 元件類別 |
| [`RadioButton`](./components#radiobutton) | 類別 | 元件類別 |
| [`Rating`](./components#rating) | 類別 | 元件類別 |
| [`RenderableNode`](./core#renderablenode) | 介面 | 核心類別 |
| [`RequiresMultipart`](./core#requiresmultipart) | 介面 | 核心類別 |
| [`RichTextEditor`](./components#richtexteditor) | 類別 | 元件類別 |
| [`Schema`](./core#schema) | 類別 | 核心類別 |
| [`SearchInput`](./components#searchinput) | 類別 | 元件類別 |
| [`SegmentedControl`](./components#segmentedcontrol) | 類別 | 元件類別 |
| [`Select`](./components#select) | 類別 | 元件類別 |
| [`Separator`](./components#separator) | 類別 | 元件類別 |
| [`Skeleton`](./components#skeleton) | 類別 | 元件類別 |
| [`SkipLink`](./components#skiplink) | 類別 | 元件類別 |
| [`Slider`](./components#slider) | 類別 | 元件類別 |
| [`Sound`](./components#sound) | 類別 | 元件類別 |
| [`SoundSource`](./helpers#soundsource) | 類別 | 輔助節點 |
| [`SoundTrack`](./helpers#soundtrack) | 類別 | 輔助節點 |
| [`Spinner`](./components#spinner) | 類別 | 元件類別 |
| [`Stack`](./components#stack) | 類別 | 元件類別 |
| [`Step`](./helpers#step) | 類別 | 輔助節點 |
| [`Stepper`](./components#stepper) | 類別 | 元件類別 |
| [`Tab`](./helpers#tab) | 類別 | 輔助節點 |
| [`Table`](./components#table) | 類別 | 元件類別 |
| [`Tabs`](./components#tabs) | 類別 | 元件類別 |
| [`TextArea`](./components#textarea) | 類別 | 元件類別 |
| [`TextInput`](./components#textinput) | 類別 | 元件類別 |
| [`Toast`](./components#toast) | 類別 | 元件類別 |
| [`Toggle`](./components#toggle) | 類別 | 元件類別 |
| [`Tooltip`](./components#tooltip) | 類別 | 元件類別 |
| [`TreeNode`](./helpers#treenode) | 類別 | 輔助節點 |
| [`TreeView`](./components#treeview) | 類別 | 元件類別 |
| [`Video`](./components#video) | 類別 | 元件類別 |
| [`VideoSource`](./helpers#videosource) | 類別 | 輔助節點 |
| [`VideoTrack`](./helpers#videotrack) | 類別 | 輔助節點 |
| [`VisuallyHidden`](./components#visuallyhidden) | 類別 | 元件類別 |

---

<small>這一頁由 `scripts/wiki-components/generate.php` 從原始碼反射產生，請勿手動修改。</small>
