# CG Component Framework 套件邊界

目前元件框架位於 Laravel application namespace `App`，但公開面已刻意收斂，下一階段可在不改變使用模型的前提下抽成獨立 Composer package。

## 公開 API

以下項目進入 SemVer 相容性承諾：

- `Component`、`Node` 與 `RenderableNode` 的組合及渲染契約。
- `Form`、`Actions`、`Entries`、`Page`、`Cluster` 的型別邊界。
- `ComponentCatalog`、`ComponentDefinition`、`ComponentCategory` 與設定檔 extension 格式。
- Catalog 中顯式列出的頂層 Component class，以及它們的 public fluent methods。
- `cg-component`、`cg-schema`、`cg-page`、`cg-cluster` Blade namespace。
- `resources/css/app.css` 中的 `cg-*` class 與 `resources/js` 自動掛載 entrypoint。

共置的 helper node（例如 Tab、Column、SoundSource）、Blade partial 與 CSS 內部子選擇器只有在文件明確列出時才視為公開 API。展示 Controller、展示 route、業務 Linker、應用程式 Model 與現有 CRUD 頁面都不屬於元件套件。

## 建議的抽離拓樸

```text
packages/cg/component-framework/
├── composer.json
├── src/
│   ├── Component/
│   ├── Schema/
│   ├── Page/
│   ├── Cluster/
│   └── ComponentServiceProvider.php
├── resources/
│   ├── views/
│   ├── css/
│   └── js/
├── config/cg-components.php
└── tests/
```

抽離時將 namespace 由 `App\\...` 一次改為 `Cg\\Framework\\...`，application 只保留業務 Linker 與展示頁。Service Provider 負責 singleton、Catalog、namespaced views、config merge 及 publish tags；不得依賴 application 的 Model、Auth policy、資料庫或特定 route。

## 擴充與安全原則

- Component 使用設定或 provider 顯式註冊；禁止 production directory scan。
- 相同 id 或 class 預設不可覆寫。若未來提供 replace，必須由呼叫端明確 opt in。
- View override 只能透過既有 `view()` API 或 Laravel publish 機制，不能修改 vendor 檔案。
- Linker 與 renderBlade 保持可選 integration；純靜態元件不得因套件載入而建立 session 或 network request。
- Showcase 預設關閉，且停用時回傳 404，不可成為正式環境的元件與 class inventory 洩漏面。

## 發佈門檻

第一個獨立版本發布前至少需要：

1. PHP 8.3 與受支援 Laravel 版本的 CI matrix。
2. PHP component suite、JavaScript interaction suite、Vite production build 全數通過。
3. `component:lint`、`component:snapshot --check` 與 `component:visual-snapshot --check` 全數通過，確認 Catalog、公開 API、DOM 與 Component CSS 沒有非預期漂移。
4. CSS／JS build artifact 的 publish 或匯入策略，以及無 JavaScript fallback 驗證。
5. CHANGELOG、升級指南、deprecation 週期與最低一個 application integration test。

公開 fluent method 的移除、參數重新排序、Catalog id 變更、DOM semantic 破壞與 CSS public token 移除都屬於 breaking change。新增 optional method、元件或 category 可在 minor release 發布；修正 escape、ARIA、驗證與不改公開輸出的 bug 可在 patch release 發布。

## 可重現發佈流程

```bash
composer package:components

# 等同：
php artisan component:package build/component-framework \
    --package-version=0.1.0 \
    --force
```

輸出是一個同時具備 `composer.json` 與 `package.json` 的隔離 artifact。PHP namespace 會在 staging 中由 `App\\...` 轉為 `Cg\\ComponentFramework\\...`；原始 application 檔案不會被搬動或產生雙份手工維護來源。

建置器只允許輸出到目前專案內，既有目錄必須明確傳入 `--force`。完成前都寫在隨機 staging 目錄，所有來源成功後才原子替換正式輸出。`package-manifest.json` 記錄版本、逐檔 SHA-256 與整體 checksum；相同來源及版本應產生相同 checksum。

Composer artifact 提供 Laravel auto-discovery Service Provider、namespaced views、Catalog singleton、config/view publish tags；npm artifact 提供 `bindComponents()` 與獨立 Component Tailwind CSS source。`CHANGELOG.md` 和 `UPGRADE.md` 會一併產生。

`.github/workflows/component-framework.yml` 執行 application regression，並以 PHP 8.3／8.4 × Laravel 12／13 驗證獨立 package 的相依解析與 PSR-4 載入。

Scaffold、Catalog lint、API snapshot 與 showcase baseline command 是來源 repository 的開發工具，不屬於安裝後的 runtime package 指令；artifact 僅公開 `component:list`。這可避免套件依賴 consumer 專案的 `app/Component`、CSS 原始檔或測試基線路徑。

## 空白專案發行包（Starter）

給其他人「解壓就能跑」的版本：全新 Laravel + 已裝在 `vendor/` 的 `cg/component-framework`。

```bash
composer package:starter            # 等同 scripts/build-starter.sh 0.1.0
bash scripts/build-starter.sh 0.2.0 # 指定版本
```

產出：

- `build/cg-starter/`：可直接執行的專案。
- `build/release/cg-starter-<版本>.zip`：發行壓縮檔，含 `vendor/` 與已建置的 `public/build/`，不含 `node_modules/`、`.env`。

套件以 Composer path repository（`packages/cg-component-framework`，`symlink: false`）安裝，所以
`vendor/cg/component-framework` 是真實檔案；`composer install` 在別台機器也能從 `packages/` 重建。
前端與 Filament 相同，直接從 vendor 引用 JS／CSS，套件 JS 用到的 npm 相依列在套件 `package.json` 的
`peerDependencies`，由腳本裝進專案根目錄。

相依以支援的最低 PHP（`MIN_PHP`，預設 `8.3.0`）解析，與建置機的 PHP 版本無關：腳本以
`create-project --no-install` 建立專案、先設定 `config.platform.php` 再安裝，所以在 PHP 8.4 以上建置也只會裝到
Symfony 7.4（Laravel 13 接受 `^7.4 || ^8.0`），不會裝到要求 PHP 8.4.1 的 Symfony 8。安裝後檢查
`vendor/composer/platform_check.php`，要求的版本高於 `MIN_PHP` 就中止建置。`config.platform.php` 會留在空白專案的
`composer.json`，使用者之後的 `composer update` 也受同樣限制；README「需求」的 PHP 版本由同一個變數填入。

範本檔案在 `stubs/starter/`（覆蓋到新專案上）與 `stubs/starter-README.md`。範本刻意維持標準 Laravel 專案的樣子：
只多了歡迎頁（官方文件入口）、版型與通用 `page` view，以及 Linker 的註冊表
（`app/Providers/LinkerServiceProvider.php`、`resources/js/linker/actions.js`）；覆寫方式（發佈 view、繼承類別、註冊新元件）寫在 README。

空白專案同時發佈在 `create-project` 分支（獨立歷史，只含空白專案），使用者可以直接 clone 或下載該分支的 zip。

前端建置注意：套件 CSS 的 `primary` 色票以 `@theme default` 預設對應 indigo，專案或 Filament 定義了
`--color-primary-*` 時以它們為準。Chart 的 amCharts 字型會產生數 MB 的 chunk，所以壓縮檔約 40 MB。
## renderBlade 與 Linker

套件同時帶著 renderBlade 與 Linker 的執行環境：

| 部分 | 套件內容 |
|---|---|
| 路由 | `routes/web.php`：render、render token、linker、stateless linker（`web` middleware，路徑前綴由 APP_KEY 衍生） |
| Blade 指令 | provider 註冊 `@renderObject`、`@renderBlade`、`@renderAuto`、`@renderInline`、`@cgEvent`、`@modal*`、`@linker`、`@linkerBind`、`@linkerRefSeed`，以及輸出端點設定的 `@cgEndpoints`、`@cgRuntime` |
| 內建動作 | `ComponentServiceProvider::BUILTIN_ACTIONS`，與套件 `resources/js/linker/actions.js` 一對一（ComponentPackageTest 檢查） |
| 指令 | `make:linker`、`make:linker-action`、`linker:list`；位置與命名空間由 `LinkerScaffold` 在執行期推出，同一份程式碼在本專案與套件裡都能用 |
| 設定與樣板 | `config/linker.php`（`cg-linker-config`）、`stubs/linker.*.stub`（`cg-linker-stubs`；專案根目錄的 `stubs/` 優先） |
| 前端 | `resources/js/runtime.js`：元件 + renderBlade + Linker 的入口，`boot()` 一次啟動 |

打包時 `linker/actions.js` 只保留 `// make:linker-action` 標記之前的內建動作；本專案在標記之後加的動作屬於應用程式，不會出去。
`config('app.render_blade')` 等開關在新專案裡不存在，provider 會補上預設值（`render_blade`、`render_blade_fingerprint` 為 true，`minify_html` 為 false）。

renderBlade 的白名單只看 controller 是否使用 `CanRenderCallSafely` trait，不要求繼承框架的 `Controller`：
套件使用者的 controller 繼承的是自己專案的基底類別。

Linker 端點要求登入（實例綁在使用者上），空白專案沒有附登入介面。Chart 的即時更新仍不在套件內。
