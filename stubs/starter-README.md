# CG Starter

內建 **cg/component-framework {{ VERSION }}** 的 Laravel 空白專案。框架本體已經裝在
`vendor/cg/component-framework`，前端也已建置在 `public/build/`，解壓後不需要連網就能執行。

## 執行

```bash
cp .env.example .env
php artisan key:generate
php artisan serve
```

打開 <http://127.0.0.1:8000> 會看到用元件組成的首頁。要改前端時再執行 `npm install && npm run dev`。

需要：PHP 8.3+（含 pdo_sqlite）。只有修改 JS/CSS 時才需要 Node.js 20+。

## 目錄

| 路徑 | 用途 |
|---|---|
| `vendor/cg/component-framework/` | 框架本體（Composer 套件）。**不要直接改**，更新時會被覆蓋 |
| `packages/cg-component-framework/` | 同一份套件的來源，`composer install` 從這裡安裝 |
| `app/Pages/HomePage.php` | 首頁，從這裡開始寫 |
| `app/Component/` | 專案自己的元件與覆寫 |
| `config/cg-components.php` | 註冊自訂元件、覆蓋框架設定 |
| `resources/js/app.js`、`resources/css/app.css` | 從 vendor 載入元件的 JS 與樣式 |

## 用法

```php
use Cg\ComponentFramework\Component\Card\Card;
use Cg\ComponentFramework\Page\Page;
use Cg\ComponentFramework\Schema\Entries;

$page = Page::make('客戶')->schemas([
    Entries::make([
        Card::make('客戶資料')->description('建立或修改客戶'),
    ]),
]);
```

每個節點都實作 `Htmlable`，在 Blade 裡 `{{ $page }}` 即可輸出。完整清單：`php artisan component:list`。

## 覆寫框架（不改 vendor）

由小到大四種方式，能用前面的就不要用後面的：

1. **改樣式** — 在 `resources/css/app.css` 用同名 `.cg-*` class 覆蓋。
2. **改 View** — 發佈後修改，Laravel 會優先讀 `resources/views/vendor/` 底下的版本：
   ```bash
   php artisan vendor:publish --tag=cg-component-views
   ```
   只保留你改過的檔案、其餘刪掉，之後升級框架時沒改過的 view 才會跟著更新。
   單一元件也可以 `->view('your.view')` 換 view，不必整批發佈。
3. **改行為** — 繼承套件類別，見 `app/Component/StatusBadge/StatusBadge.php`。
4. **新增元件** — 繼承 `Cg\ComponentFramework\Component\Component`，在 `config/cg-components.php`
   的 `extensions` 註冊，見 `app/Component/Greeting/`。

其他發佈標籤：`cg-component-config`（整份設定檔）、`cg-component-lang`（Linker 訊息語系）。

## 更新框架

把新版套件放進 `packages/cg-component-framework/`（覆蓋整個目錄），把 `composer.json` 裡
`repositories.cg-component-framework.options.versions` 和 `require` 的版本號改成新版，然後：

```bash
composer update cg/component-framework
npm run build
```
