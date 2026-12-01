# 回饋

告訴使用者發生了什麼事：提示、強調區塊與浮動通知。

::: info
所有元件都能用[共用方法](./#所有元件共用方法)（key、visible、class、attributes、view…）。
:::

## Alert

<Badge type="info" text="alert" /> 

頁面上的提示訊息，可關閉、可附動作按鈕。

```php
use Cg\ComponentFramework\Component\Alert\Alert;

Alert::make('資料已儲存。')
    ->title('完成')
    ->success()
    ->dismissible();
```

**建構**：`Alert::make(Htmlable|Closure|string $message)`

::: details 方法一覽 (11)
- `message(Htmlable|Closure|string $message)`
- `title(Htmlable|Closure|string|null $title)`
- `type(NotifyType|string $type)`
- `success()`
- `info()`
- `warning()`
- `danger()`
- `icon(Icon|string|null $icon)`
- `actions(Actions|Traversable|array $actions)`
- `dismissible(bool $condition = true, string $label = '關閉通知')`
- `visibilityState(string $key)`
:::

## Callout

<Badge type="info" text="callout" /> 

強調區塊，用來放說明、注意事項或提醒。

```php
use Cg\ComponentFramework\Component\Callout\Callout;

Callout::make('這個功能還在測試，資料可能被重置。')
    ->title('Beta')
    ->warning();
```

**建構**：`Callout::make(Htmlable|Closure|string $message)`

::: details 方法一覽 (11)
- `message(Htmlable|Closure|string $message)`
- `title(Htmlable|Closure|string|null $title)`
- `type(NotifyType|string $type)`
- `success()`
- `info()`
- `warning()`
- `danger()`
- `icon(Icon|string|null $icon)`
- `actions(Actions|Traversable|array $actions)`
- `dismissible(bool $condition = true, string $label = '關閉通知')`
- `visibilityState(string $key)`
:::

## Toast

<Badge type="info" text="toast" /> <Badge type="tip" text="notification" />

浮動通知，數秒後自動消失。

```php
use Cg\ComponentFramework\Component\Toast\Toast;

Toast::make('已複製到剪貼簿')
    ->success()
    ->timeout(3000);
```

**建構**：`Toast::make(Htmlable|Closure|string $message)`

::: details 方法一覽 (15)
- `id(string $id)`
- `timeout(int $milliseconds)`
- `delay(int $milliseconds)`
- `stay(bool $closeable = true)`
- `message(Htmlable|Closure|string $message)`
- `title(Htmlable|Closure|string|null $title)`
- `type(NotifyType|string $type)`
- `success()`
- `info()`
- `warning()`
- `danger()`
- `icon(Icon|string|null $icon)`
- `actions(Actions|Traversable|array $actions)`
- `dismissible(bool $condition = true, string $label = '關閉通知')`
- `visibilityState(string $key)`
:::

---

<small>這一頁由 `scripts/wiki-components/generate.php` 依原始碼產生，範例都經過實際渲染驗證。</small>
