# 輔助節點

只能放在特定元件裡的子節點，例如 Table 的 `Column`、Tabs 的 `Tab`。它們不在 Catalog 裡，也不能單獨使用。

### AccordionItem

<Badge type="info" text="類別" />

`Cg\ComponentFramework\Component\Accordion\AccordionItem`

**繼承**：[`Component`](./core#component) → [`Node`](./core#node) · **實作**：[`RenderableNode`](./core#renderablenode)、`Htmlable` · **View**：`cg-component::Accordion.AccordionItemView`

| 方法 | 回傳 |
|---|---|
| `content(mixed $content)` | `static` |
| `getContent()` | `NodeCollection` |
| `getIcon()` | `?Icon` |
| `getLabel()` | `Htmlable\|string` |
| `icon(Icon\|string\|null $icon)` | `static` |
| `isOpen()` | `bool` |
| `label(Htmlable\|Closure\|string $label)` | `static` |
| `static make(string $key, Htmlable\|Closure\|string $label)` | `static` |
| `open(Closure\|bool $condition = true)` | `static` |

::: details 繼承來的方法 (23)
來自 [`Node`](./core#node)：`attribute` `attributes` `attributesHtml` `attributeTokens` `class` `getAttribute` `getView` `hidden` `interactionAttributes` `isVisible` `key` `linker` `nodeType` `render` `renderAuto` `renderBlade` `renderObject` `stateless` `toHtml` `toView` `view` `visible` `withViewData`
:::

### BreadcrumbItem

<Badge type="info" text="類別" />

`Cg\ComponentFramework\Component\Breadcrumbs\BreadcrumbItem`

**繼承**：[`Component`](./core#component) → [`Node`](./core#node) · **實作**：[`RenderableNode`](./core#renderablenode)、`Htmlable` · **View**：`cg-component::Breadcrumbs.BreadcrumbItemView`

| 方法 | 回傳 |
|---|---|
| `current(Closure\|bool $condition = true)` | `static` |
| `icon(Icon\|string\|null $icon)` | `static` |
| `static make(string $key, Htmlable\|Closure\|string $label)` | `static` |
| `resolve()` | `array` |
| `url(Closure\|string\|null $url)` | `static` |

::: details 繼承來的方法 (23)
來自 [`Node`](./core#node)：`attribute` `attributes` `attributesHtml` `attributeTokens` `class` `getAttribute` `getView` `hidden` `interactionAttributes` `isVisible` `key` `linker` `nodeType` `render` `renderAuto` `renderBlade` `renderObject` `stateless` `toHtml` `toView` `view` `visible` `withViewData`
:::

### CarouselSlide

<Badge type="info" text="類別" />

`Cg\ComponentFramework\Component\Carousel\CarouselSlide`

**繼承**：[`Component`](./core#component) → [`Node`](./core#node) · **實作**：[`RenderableNode`](./core#renderablenode)、`Htmlable` · **View**：`cg-component::Carousel.CarouselSlideView`

| 方法 | 回傳 |
|---|---|
| `caption(Htmlable\|Closure\|string\|null $title, Htmlable\|Closure\|string\|null $description = null)` | `static` |
| `content(mixed $content)` | `static` |
| `label(Closure\|string\|null $label)` | `static` |
| `static make(string $key, mixed $content = null)` | `static` |
| `resolve()` | `array` |

::: details 繼承來的方法 (23)
來自 [`Node`](./core#node)：`attribute` `attributes` `attributesHtml` `attributeTokens` `class` `getAttribute` `getView` `hidden` `interactionAttributes` `isVisible` `key` `linker` `nodeType` `render` `renderAuto` `renderBlade` `renderObject` `stateless` `toHtml` `toView` `view` `visible` `withViewData`
:::

### ChartSeries

<Badge type="info" text="final 類別" /> <Badge type="warning" text="不可繼承" />

`Cg\ComponentFramework\Component\Chart\ChartSeries`

> Chart 的一條資料序列。純值物件：所有欄位在建構時驗證， 輸出成 Chart 規格（data-chart）的 series 項目。

**常數（可用選項值）**

- `TYPES`：`line` · `area` · `step` · `column` · `scatter`
- `LABEL_STYLES`：`plain` · `badge` · `pill`

| 方法 | 回傳 | 說明 |
|---|---|---|
| `axis(int $axis)` | `self` | 1 = 左側 Y1；2 = 右側 Y2（獨立刻度）。 |
| `color(string $color)` | `self` |  |
| `dashed(bool $condition = true)` | `self` |  |
| `static flushMacros()` | `—` | Flush the existing macros. |
| `static hasMacro($name)` | `—` | Checks if macro is registered. |
| `hidden(bool $condition = true)` | `self` |  |
| `key()` | `string` |  |
| `labels(int $angle = 0, string $style = 'plain', int $minGap = 36, ?string $format = null)` | `self` | 資料點標籤。minGap 是相鄰標籤的最小像素間距，過密時自動減少顯示。 |
| `lineWidth(int $width)` | `self` |  |
| `static macro($name, $macro)` | `—` | Register a custom macro. |
| `static make(string $key, ?string $name = null)` | `self` |  |
| `static mixin($mixin, $replace = true)` | `—` | Mix another object into the class. |
| `smooth(bool $condition = true)` | `self` |  |
| `stacked(bool $condition = true)` | `self` |  |
| `toArray()` | `array` |  |
| `tooltip(string $template)` | `self` | 自訂 tooltip 範本；中立佔位 {name} {category} {date} {value}，各驅動自行轉成原生語法。 |
| `type(string $type)` | `self` | 單條序列覆寫圖表型態，用來做折線＋柱狀混合圖。 |
| `y2()` | `self` |  |

### Column

<Badge type="info" text="類別" />

`Cg\ComponentFramework\Component\Table\Column`

**繼承**：[`Component`](./core#component) → [`Node`](./core#node) · **實作**：[`RenderableNode`](./core#renderablenode)、`Htmlable` · **View**：`cg-component::Table.ColumnView`

**常數（可用選項值）**

- `ALIGNS`：`start` · `center` · `end`
- `SORT_DIRECTIONS`：`asc` · `desc`

| 方法 | 回傳 |
|---|---|
| `align(string $align)` | `static` |
| `formatStateUsing(?Closure $formatter)` | `static` |
| `headingData()` | `array` |
| `label(Htmlable\|Closure\|string $label)` | `static` |
| `linkerSort(string $method, array $extra = [])` | `static` |
| `static make(string $key, Htmlable\|Closure\|string\|null $label = null)` | `static` |
| `placeholder(Htmlable\|Closure\|string\|null $placeholder)` | `static` |
| `resolveCell(mixed $record, string\|int $rowKey, int $rowIndex)` | `HtmlString` |
| `sortable(Closure\|string\|null $url = null)` | `static` |
| `sortDirection(?string $direction)` | `static` |
| `sortUrl(Closure\|string\|null $url)` | `static` |
| `stateUsing(?Closure $resolver)` | `static` |
| `wrap(bool $condition = true)` | `static` |

::: details 繼承來的方法 (23)
來自 [`Node`](./core#node)：`attribute` `attributes` `attributesHtml` `attributeTokens` `class` `getAttribute` `getView` `hidden` `interactionAttributes` `isVisible` `key` `linker` `nodeType` `render` `renderAuto` `renderBlade` `renderObject` `stateless` `toHtml` `toView` `view` `visible` `withViewData`
:::

### ComboboxOption

<Badge type="info" text="類別" />

`Cg\ComponentFramework\Component\Combobox\ComboboxOption`

**繼承**：[`Component`](./core#component) → [`Node`](./core#node) · **實作**：[`RenderableNode`](./core#renderablenode)、`Htmlable` · **View**：`cg-component::Combobox.ComboboxOptionView`

| 方法 | 回傳 |
|---|---|
| `description(Closure\|string\|null $description)` | `static` |
| `disabled(Closure\|bool $condition = true)` | `static` |
| `keywords(array\|string $keywords)` | `static` |
| `static make(string\|int\|float $value, Closure\|string $label)` | `static` |
| `resolve()` | `array` |

::: details 繼承來的方法 (23)
來自 [`Node`](./core#node)：`attribute` `attributes` `attributesHtml` `attributeTokens` `class` `getAttribute` `getView` `hidden` `interactionAttributes` `isVisible` `key` `linker` `nodeType` `render` `renderAuto` `renderBlade` `renderObject` `stateless` `toHtml` `toView` `view` `visible` `withViewData`
:::

### ListItem

<Badge type="info" text="類別" />

`Cg\ComponentFramework\Component\ItemList\ListItem`

**繼承**：[`Component`](./core#component) → [`Node`](./core#node) · **實作**：[`RenderableNode`](./core#renderablenode)、`Htmlable` · **View**：`cg-component::ItemList.ListItemView`

| 方法 | 回傳 |
|---|---|
| `current(Closure\|bool $condition = true)` | `static` |
| `description(Htmlable\|Closure\|string\|null $description)` | `static` |
| `disabled(Closure\|bool $condition = true)` | `static` |
| `icon(Icon\|string\|null $icon)` | `static` |
| `static make(string $key, Htmlable\|Closure\|string $label)` | `static` |
| `meta(Htmlable\|Closure\|string\|null $meta)` | `static` |
| `resolve()` | `array` |
| `url(Closure\|string\|null $url)` | `static` |

::: details 繼承來的方法 (23)
來自 [`Node`](./core#node)：`attribute` `attributes` `attributesHtml` `attributeTokens` `class` `getAttribute` `getView` `hidden` `interactionAttributes` `isVisible` `key` `linker` `nodeType` `render` `renderAuto` `renderBlade` `renderObject` `stateless` `toHtml` `toView` `view` `visible` `withViewData`
:::

### NavigationItem

<Badge type="info" text="類別" />

`Cg\ComponentFramework\Component\Navigation\NavigationItem`

**繼承**：[`Component`](./core#component) → [`Node`](./core#node) · **實作**：[`RenderableNode`](./core#renderablenode)、`Htmlable` · **View**：`cg-component::Navigation.NavigationItemView`

| 方法 | 回傳 |
|---|---|
| `badge(Htmlable\|Closure\|string\|null $badge)` | `static` |
| `children(iterable $children)` | `static` |
| `current(Closure\|bool $condition = true)` | `static` |
| `description(Closure\|string\|null $description)` | `static` |
| `disabled(Closure\|bool $condition = true)` | `static` |
| `expanded(Closure\|bool $condition = true)` | `static` |
| `getChildren()` | `NodeCollection` |
| `icon(Icon\|string\|null $icon)` | `static` |
| `static make(string $key, Htmlable\|Closure\|string $label)` | `static` |
| `push(NavigationItem $child)` | `static` |
| `resolve()` | `array` |
| `url(Closure\|string\|null $url)` | `static` |

::: details 繼承來的方法 (23)
來自 [`Node`](./core#node)：`attribute` `attributes` `attributesHtml` `attributeTokens` `class` `getAttribute` `getView` `hidden` `interactionAttributes` `isVisible` `key` `linker` `nodeType` `render` `renderAuto` `renderBlade` `renderObject` `stateless` `toHtml` `toView` `view` `visible` `withViewData`
:::

### SoundSource

<Badge type="info" text="類別" />

`Cg\ComponentFramework\Component\Sound\SoundSource`

**繼承**：[`Component`](./core#component) → [`Node`](./core#node) · **實作**：[`RenderableNode`](./core#renderablenode)、`Htmlable` · **View**：`cg-component::Sound.SoundSourceView`

| 方法 | 回傳 |
|---|---|
| `static make(Closure\|string $source, ?string $type = null)` | `static` |
| `resolve()` | `array` |

::: details 繼承來的方法 (23)
來自 [`Node`](./core#node)：`attribute` `attributes` `attributesHtml` `attributeTokens` `class` `getAttribute` `getView` `hidden` `interactionAttributes` `isVisible` `key` `linker` `nodeType` `render` `renderAuto` `renderBlade` `renderObject` `stateless` `toHtml` `toView` `view` `visible` `withViewData`
:::

### SoundTrack

<Badge type="info" text="類別" />

`Cg\ComponentFramework\Component\Sound\SoundTrack`

**繼承**：[`Component`](./core#component) → [`Node`](./core#node) · **實作**：[`RenderableNode`](./core#renderablenode)、`Htmlable` · **View**：`cg-component::Sound.SoundTrackView`

**常數（可用選項值）**

- `KINDS`：`subtitles` · `captions` · `descriptions` · `chapters` · `metadata`

| 方法 | 回傳 |
|---|---|
| `default(bool $condition = true)` | `static` |
| `static make(Closure\|string $source, string $kind, string $label, ?string $language = null)` | `static` |
| `resolve()` | `array` |

::: details 繼承來的方法 (23)
來自 [`Node`](./core#node)：`attribute` `attributes` `attributesHtml` `attributeTokens` `class` `getAttribute` `getView` `hidden` `interactionAttributes` `isVisible` `key` `linker` `nodeType` `render` `renderAuto` `renderBlade` `renderObject` `stateless` `toHtml` `toView` `view` `visible` `withViewData`
:::

### Step

<Badge type="info" text="類別" />

`Cg\ComponentFramework\Component\Stepper\Step`

**繼承**：[`Component`](./core#component) → [`Node`](./core#node) · **實作**：[`RenderableNode`](./core#renderablenode)、`Htmlable` · **View**：`cg-component::Stepper.StepView`

**常數（可用選項值）**

- `STATUSES`：`pending` · `current` · `complete` · `error`

| 方法 | 回傳 |
|---|---|
| `complete(bool $condition = true)` | `static` |
| `current(bool $condition = true)` | `static` |
| `description(Closure\|string\|null $description)` | `static` |
| `disabled(Closure\|bool $condition = true)` | `static` |
| `error(bool $condition = true)` | `static` |
| `icon(Icon\|string\|null $icon)` | `static` |
| `static make(string $key, Htmlable\|Closure\|string $label)` | `static` |
| `resolve()` | `array` |
| `status(Closure\|string $status)` | `static` |
| `url(Closure\|string\|null $url)` | `static` |

::: details 繼承來的方法 (23)
來自 [`Node`](./core#node)：`attribute` `attributes` `attributesHtml` `attributeTokens` `class` `getAttribute` `getView` `hidden` `interactionAttributes` `isVisible` `key` `linker` `nodeType` `render` `renderAuto` `renderBlade` `renderObject` `stateless` `toHtml` `toView` `view` `visible` `withViewData`
:::

### Tab

<Badge type="info" text="類別" />

`Cg\ComponentFramework\Component\Tabs\Tab`

**繼承**：[`Component`](./core#component) → [`Node`](./core#node) · **實作**：[`RenderableNode`](./core#renderablenode)、`Htmlable` · **View**：`cg-component::Tabs.TabView`

| 方法 | 回傳 |
|---|---|
| `content(mixed $content)` | `static` |
| `disabled(Closure\|bool $condition = true)` | `static` |
| `getContent()` | `NodeCollection` |
| `getIcon()` | `?Icon` |
| `getLabel()` | `Htmlable\|string` |
| `icon(Icon\|string\|null $icon)` | `static` |
| `isDisabled()` | `bool` |
| `label(Htmlable\|Closure\|string $label)` | `static` |
| `static make(string $key, Htmlable\|Closure\|string $label)` | `static` |

::: details 繼承來的方法 (23)
來自 [`Node`](./core#node)：`attribute` `attributes` `attributesHtml` `attributeTokens` `class` `getAttribute` `getView` `hidden` `interactionAttributes` `isVisible` `key` `linker` `nodeType` `render` `renderAuto` `renderBlade` `renderObject` `stateless` `toHtml` `toView` `view` `visible` `withViewData`
:::

### TreeNode

<Badge type="info" text="類別" />

`Cg\ComponentFramework\Component\TreeView\TreeNode`

**繼承**：[`Component`](./core#component) → [`Node`](./core#node) · **實作**：[`RenderableNode`](./core#renderablenode)、`Htmlable` · **View**：`cg-component::TreeView.TreeNodeView`

| 方法 | 回傳 |
|---|---|
| `children(iterable $children)` | `static` |
| `description(Closure\|string\|null $description)` | `static` |
| `disabled(Closure\|bool $condition = true)` | `static` |
| `expanded(Closure\|bool $condition = true)` | `static` |
| `getChildren()` | `NodeCollection` |
| `getDescription()` | `?string` |
| `getIcon()` | `?Icon` |
| `getLabel()` | `Htmlable\|string` |
| `getUrl()` | `?string` |
| `icon(Icon\|string\|null $icon)` | `static` |
| `isDisabled()` | `bool` |
| `isExpanded()` | `bool` |
| `isSelected()` | `bool` |
| `label(Htmlable\|Closure\|string $label)` | `static` |
| `static make(string $key, Htmlable\|Closure\|string $label)` | `static` |
| `push(TreeNode $child)` | `static` |
| `selected(Closure\|bool $condition = true)` | `static` |
| `url(Closure\|string\|null $url)` | `static` |

::: details 繼承來的方法 (23)
來自 [`Node`](./core#node)：`attribute` `attributes` `attributesHtml` `attributeTokens` `class` `getAttribute` `getView` `hidden` `interactionAttributes` `isVisible` `key` `linker` `nodeType` `render` `renderAuto` `renderBlade` `renderObject` `stateless` `toHtml` `toView` `view` `visible` `withViewData`
:::

### VideoSource

<Badge type="info" text="類別" />

`Cg\ComponentFramework\Component\Video\VideoSource`

**繼承**：[`Component`](./core#component) → [`Node`](./core#node) · **實作**：[`RenderableNode`](./core#renderablenode)、`Htmlable` · **View**：`cg-component::Video.VideoSourceView`

| 方法 | 回傳 |
|---|---|
| `static make(Closure\|string $source, ?string $type = null)` | `static` |
| `resolve()` | `array` |

::: details 繼承來的方法 (23)
來自 [`Node`](./core#node)：`attribute` `attributes` `attributesHtml` `attributeTokens` `class` `getAttribute` `getView` `hidden` `interactionAttributes` `isVisible` `key` `linker` `nodeType` `render` `renderAuto` `renderBlade` `renderObject` `stateless` `toHtml` `toView` `view` `visible` `withViewData`
:::

### VideoTrack

<Badge type="info" text="類別" />

`Cg\ComponentFramework\Component\Video\VideoTrack`

**繼承**：[`Component`](./core#component) → [`Node`](./core#node) · **實作**：[`RenderableNode`](./core#renderablenode)、`Htmlable` · **View**：`cg-component::Video.VideoTrackView`

**常數（可用選項值）**

- `KINDS`：`subtitles` · `captions` · `descriptions` · `chapters` · `metadata`

| 方法 | 回傳 |
|---|---|
| `default(bool $condition = true)` | `static` |
| `static make(Closure\|string $source, string $kind, string $label, ?string $language = null)` | `static` |
| `resolve()` | `array` |

::: details 繼承來的方法 (23)
來自 [`Node`](./core#node)：`attribute` `attributes` `attributesHtml` `attributeTokens` `class` `getAttribute` `getView` `hidden` `interactionAttributes` `isVisible` `key` `linker` `nodeType` `render` `renderAuto` `renderBlade` `renderObject` `stateless` `toHtml` `toView` `view` `visible` `withViewData`
:::

---

<small>這一頁由 `scripts/wiki-components/generate.php` 從原始碼反射產生，請勿手動修改。</small>
