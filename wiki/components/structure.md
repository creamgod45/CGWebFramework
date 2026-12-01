# 頁面結構

頁面骨架：頁首、頁尾、主視覺與欄位群組。

::: info
所有元件都能用[共用方法](./#所有元件共用方法)（key、visible、class、attributes、view…）。
:::

## FieldSet

<Badge type="info" text="field-set" /> 

欄位群組（fieldset），把相關欄位放在同一個標題下，可分欄。

```php
use Cg\ComponentFramework\Component\FieldSet\FieldSet;
use Cg\ComponentFramework\Component\TextInput\TextInput;

FieldSet::make('聯絡資訊', [
    TextInput::make('name', '姓名'),
    TextInput::make('phone', '電話')->type('tel'),
])->description('只會在出貨時聯絡你')->columns(2);
```

**建構**：`FieldSet::make(Htmlable|Closure|string $legend, iterable $components = [])`

::: details 方法一覽 (6)
- `components(iterable $components)`
- `push(Component $component)`
- `description(Htmlable|Closure|string|null $description)`
- `disabled(Closure|bool $condition = true)`
- `hideLegend(bool $condition = true)`
- `columns(int $columns)`
:::

## Footer

<Badge type="info" text="footer" /> 

頁尾，放版權、連結與動作。

```php
use Cg\ComponentFramework\Component\Footer\Footer;
use Cg\ComponentFramework\Component\Link\Link;

Footer::make('© 2026 Acme Inc.')
    ->columns([
        Link::make('隱私權政策', '/privacy'),
        Link::make('服務條款', '/terms'),
    ])
    ->variant('muted');
```

**建構**：`Footer::make(Htmlable|Closure|string|null $copyright = null)`

**可用選項**

- `variant()`：`default` · `muted` · `dark`

::: details 方法一覽 (6)
- `columns(iterable $components)`
- `push(Component $component)`
- `actions(Actions|Traversable|array $actions)`
- `copyright(Htmlable|Closure|string|null $copyright)`
- `variant(string $variant)`
- `bordered(bool $condition = true)`
:::

## Header

<Badge type="info" text="header" /> 

頁首，放品牌、導覽與右側動作，可固定在頂端。

```php
use Cg\ComponentFramework\Component\Header\Header;
use Cg\ComponentFramework\Component\Link\Link;

Header::make()
    ->brand('Acme', '/')
    ->content([
        Link::make('產品', '/products')->variant('ghost'),
        Link::make('價格', '/pricing')->variant('ghost'),
    ])
    ->actions([Link::make('登入', '/login')])
    ->sticky();
```

**建構**：`Header::make(Htmlable|Closure|string|null $brand = null)`

**可用選項**

- `variant()`：`default` · `transparent` · `dark`

::: details 方法一覽 (8)
- `brand(Htmlable|Closure|string|null $brand, Closure|string|null $url = null)`
- `content(iterable $components)`
- `push(Component $component)`
- `actions(Actions|Traversable|array $actions)`
- `variant(string $variant)`
- `sticky(bool $condition = true)`
- `bordered(bool $condition = true)`
- `compact(bool $condition = true)`
:::

## Hero

<Badge type="info" text="hero" /> 

頁面主視覺區塊：大標題、說明、圖片與主要行動按鈕。

```php
use Cg\ComponentFramework\Component\Hero\Hero;
use Cg\ComponentFramework\Component\Link\Link;

Hero::make('讓團隊更快交付')
    ->eyebrow('新功能')
    ->description('一個地方管理需求、進度與上線。')
    ->actions([
        Link::make('免費開始', '/register')->variant('solid')->color('primary'),
    ])
    ->align('center');
```

**建構**：`Hero::make(Htmlable|Closure|string $title)`

**可用選項**

- `align()`：`start` · `center`
- `size()`：`sm` · `md` · `lg`
- `tone()`：`default` · `muted` · `primary` · `dark`

::: details 方法一覽 (9)
- `eyebrow(Htmlable|Closure|string|null $eyebrow)`
- `description(Htmlable|Closure|string|null $description)`
- `body(mixed $content)`
- `media(?Component $media)`
- `actions(Actions|Traversable|array $actions)`
- `headingLevel(int $level)`
- `align(string $alignment)`
- `size(string $size)`
- `tone(string $tone)`
:::

---

<small>這一頁由 `scripts/wiki-components/generate.php` 依原始碼產生，範例都經過實際渲染驗證。</small>
