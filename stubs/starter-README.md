# CG Web Framework — 空白專案

以 Laravel 為基礎、內建 **cg/component-framework {{ VERSION }}** 的起始專案。
框架本體已經裝在 `vendor/`，前端也已建置在 `public/build/`，下載後不需要連網就能啟動。

📘 官方文件：<https://creamgod45.github.io/CGWebFramework/>

---

## 目錄

- [需求](#需求)
- [快速開始](#快速開始)
- [開發](#開發)
- [專案結構](#專案結構)
- [建立第一個頁面](#建立第一個頁面)
- [Linker：不寫路由的互動](#linker不寫路由的互動)
- [覆寫框架](#覆寫框架不改-vendor)
- [測試](#測試)
- [部署](#部署)
- [更新框架](#更新框架)
- [移除歡迎頁](#移除歡迎頁)

## 需求

| 項目 | 版本 | 什麼時候需要 |
|---|---|---|
| PHP | {{ PHP }} 以上，含 `pdo_sqlite`、`mbstring`、`openssl` | 一定要 |
| Composer | 2.x | 安裝或更新 PHP 套件時 |
| Node.js | 20 以上 | 修改 JS／CSS 時 |

`composer.json` 的 `config.platform.php` 讓 Composer 一律當作 PHP {{ PHP }} 挑套件版本：用較新的 PHP 執行
`composer update` 也只會裝到 PHP {{ PHP }} 能跑的版本（例如 Symfony 停在支援 {{ PHP }} 的系列），專案才能繼續部署到
PHP {{ PHP }}。確定所有執行環境都是更新的 PHP 時，可以移除這個設定再執行 `composer update`。

## 快速開始

```bash
cp .env.example .env
php artisan key:generate
php artisan serve
```

打開 <http://127.0.0.1:8000> 會看到歡迎頁，從那裡可以進入官方文件。

專案已附一個完成 migration 的 SQLite 資料庫（`database/database.sqlite`）。要改用 MySQL／PostgreSQL，
修改 `.env` 的 `DB_*` 後執行 `php artisan migrate`。

## 開發

```bash
npm install
composer run dev
```

`composer run dev` 會同時啟動 PHP 伺服器、佇列、log 與 Vite 熱更新。只改 PHP 時，`php artisan serve` 就夠了。

常用指令：

| 指令 | 用途 |
|---|---|
| `php artisan component:list` | 列出所有已註冊的元件 |
| `php artisan test` | 執行測試 |
| `npm run build` | 建置正式版前端（輸出到 `public/build/`） |
| `vendor/bin/pint` | 統一 PHP 程式碼風格 |

## 專案結構

```text
.
├── app/                        標準 Laravel 結構；頁面類別建議放在 app/Pages/
│   ├── Http/LinkerComponents/  Linker 元件（make:linker 產生）
│   └── Providers/
│       └── LinkerServiceProvider.php Linker 元件別名表與自訂動作表
├── bootstrap/providers.php     已註冊 LinkerServiceProvider
├── config/
│   ├── cg-components.php       註冊自訂元件、覆蓋框架設定
│   └── cg-starter.php          歡迎頁的連結
├── packages/
│   └── cg-component-framework/ 框架套件的來源，composer install 從這裡安裝
├── resources/
│   ├── css/app.css             載入框架樣式；專案樣式寫在這裡
│   ├── js/app.js               載入框架的瀏覽器端程式（元件 + renderBlade + Linker）
│   ├── js/linker/actions.js    專案自己的 Linker 動作（make:linker-action 寫進這裡）
│   └── views/
│       ├── layouts/app.blade.php 版型（載入 CSS／JS；@cgEndpoints、@cgRuntime 輸出端點設定）
│       ├── page.blade.php      輸出一個框架 Page 的通用 view
│       └── welcome.blade.php   歡迎頁
├── routes/web.php
└── vendor/
    └── cg/component-framework/ 框架本體（不要直接修改）
```

## 建立第一個頁面

1. 新增 `app/Pages/CustomersPage.php`：

   ```php
   namespace App\Pages;

   use Cg\ComponentFramework\Component\Button\Button;
   use Cg\ComponentFramework\Component\Card\Card;
   use Cg\ComponentFramework\Page\Page;
   use Cg\ComponentFramework\Schema\Entries;

   final class CustomersPage
   {
       public function make(): Page
       {
           return Page::make('客戶')
               ->key('customers')
               ->url('/customers')
               ->schemas([
                   Entries::make([
                       Card::make('客戶資料')
                           ->description('建立或修改客戶')
                           ->body(Button::make('新增客戶')),
                   ]),
               ]);
       }
   }
   ```

2. 在 `routes/web.php` 加上路由：

   ```php
   Route::get('/customers', fn (App\Pages\CustomersPage $page) => view('page', ['page' => $page->make()]));
   ```

3. `resources/views/page.blade.php` 已經準備好，會套用版型並輸出 `{{ $page }}`。

每個元件都實作 `Htmlable`，可以直接在 Blade 輸出。元件清單與參數見
[官方文件](https://creamgod45.github.io/CGWebFramework/quick-start/first-component) 或 `php artisan component:list`。

## Linker：不寫路由的互動

Linker 讓頁面直接呼叫伺服器上元件的方法：狀態留在伺服器，回應寫進前端狀態，
不用為每個動作開一條路由、一個 controller。端點、Blade 指令與前端程式都已經接好。

```bash
php artisan make:linker Order             # 建立 app/Http/LinkerComponents/OrderLinker.php 並註冊別名 order
php artisan make:linker-action ui.spinner target:string 'on:bool?'   # 新增自訂動作（PHP 規格 + JS 實作）
php artisan linker:list                   # 列出元件與動作，檢查 PHP 與 JS 的動作表一對一
```

產生的元件附一個 `example` 方法，模板這樣掛：

```blade
<div @linker('order') @renderObject('orderPanel', ['render', 'state:read', 'state:write'])>
    <input name="keyword">
    <button data-linker-call="example" data-linker-args="keyword">送出</button>
    <span data-state-text="keyword"></span>
</div>
```

- **Linker 端點要求登入**：`@linker` 會把伺服器端實例綁在目前使用者上，未登入時會丟出例外。
  空白專案沒有附登入介面，請先裝 Laravel 的登入套件（例如 Breeze、Fortify）或自己寫。
- 方法要標 `#[Computable]` 前端才叫得到，要標 `#[Validate]` 才收得到參數；
  授權用 `#[RequiresAuth]`、`#[Authorize('ability')]` 與 policy。
- 設定檔：`php artisan vendor:publish --tag=cg-linker-config`（`config/linker.php`）。
- 要改產生器樣板：`php artisan vendor:publish --tag=cg-linker-stubs`，改 `stubs/` 下的檔案。

詳細說明見 [官方文件](https://creamgod45.github.io/CGWebFramework/)。

## 覆寫框架（不改 vendor）

`vendor/` 會在更新時被整份換掉，所以不要直接修改。由小到大四種方式，能用前面的就不要用後面的：

| 想改什麼 | 做法 |
|---|---|
| 外觀 | 在 `resources/css/app.css` 用同名 `.cg-*` class 覆蓋 |
| 某個元件的 HTML | `php artisan vendor:publish --tag=cg-component-views`，修改 `resources/views/vendor/cg-component/` 下的檔案；或對單一元件呼叫 `->view('your.view')` |
| 元件的行為或預設值 | 繼承框架的元件類別（見下方範例） |
| 新增元件 | 繼承 `Cg\ComponentFramework\Component\Component`，在 `config/cg-components.php` 的 `extensions` 註冊 |

繼承範例：框架元件的 `make()` 回傳 `new static`，子類別直接可用。

```php
namespace App\Component;

use Cg\ComponentFramework\Component\Badge\Badge;

class StatusBadge extends Badge
{
    public static function ready(): static
    {
        return static::make('Ready')->color('success')->icon('check');
    }
}
```

發佈 view 後只保留改過的檔案、其餘刪掉，升級框架時沒改過的 view 才會跟著更新。
其他發佈標籤：`cg-component-config`（整份設定檔）、`cg-component-lang`（Linker 訊息語系）、
`cg-linker-config`（Linker 設定）、`cg-linker-stubs`（make:linker 樣板）。

## 測試

```bash
php artisan test
```

`tests/Feature/WelcomePageTest.php` 可以當作寫頁面測試的起點。

## 部署

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan migrate --force
```

正式環境記得在 `.env` 設定 `APP_ENV=production`、`APP_DEBUG=false`，並把網站根目錄指向 `public/`。

## 更新框架

1. 把新版套件放進 `packages/cg-component-framework/`（覆蓋整個目錄）。
2. 把 `composer.json` 裡 `repositories.cg-component-framework.options.versions` 和 `require` 的版本號改成新版。
3. 執行：

   ```bash
   composer update cg/component-framework
   npm run build
   ```

4. 有發佈過 view 的話，對照套件裡的 `CHANGELOG.md` 和 `UPGRADE.md` 檢查是否需要跟著改。

## 移除歡迎頁

歡迎頁只是起點，開始做自己的網站時可以刪掉：

- `resources/views/welcome.blade.php`
- `resources/css/welcome.css`，並移除 `resources/css/app.css` 裡的 `@import './welcome.css';`
- `resources/js/welcome.js`，並移除 `resources/js/app.js` 裡的 `import './welcome.js';`
- `config/cg-starter.php`
- `routes/web.php` 裡的 `/` 路由改成你自己的首頁，並刪掉 `tests/Feature/WelcomePageTest.php`

## 授權

MIT
