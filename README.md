# renderBlade + Linker

**實驗性框架。** 蓋在 Laravel 上，用來驗證兩個主張：

1. **伺服器驅動的互動不需要把狀態往返。** Livewire 每次請求都帶著整份 snapshot 來回並簽章；這裡的作法是狀態留在伺服器，前端只拿一個不透明的 uuid。整類「前端改了我的屬性」的攻擊因此不存在，也不用簽章、不用 hydrate/dehydrate。
2. **DOM diff 是可以不要的。** 不做 morph、不做 diff —— 直接換掉一整段 `innerHTML`。之所以敢這樣做，是因為「使用者操作到一半的狀態」一開始就不放在 DOM 裡。

> ⚠️ 這不是一個可以裝的套件。它活在這個應用裡面，API 還在動，沒有發版、沒有向後相容承諾。拿去讀、拿去抄想法可以；拿去跑正式環境請自己評估。

---

## 1. 主張一：通信層

| | Livewire | 這裡（Linker） |
|---|---|---|
| 狀態放哪 | 隨每次請求往返（snapshot + HMAC 簽章） | **只在伺服器**，前端拿 uuid |
| 暴露面 | 所有 public 方法與屬性 | **只有標了 `#[Computable]` 的方法** |
| 回傳什麼 | HTML diff | 資料 + 具名動作 |
| 伺服器叫瀏覽器做事 | `$this->js('任意 JS')`，走 Alpine evaluator，等同 eval | **具名動作表，沒有 eval**，CSP 不需要 `unsafe-eval` |
| 「伺服器最多能做什麼」 | 沒有一個地方答得出來 | 一個檔案，十支動作，一個人看得完 |
| 前端要寫的錯誤處理 | 每個模組自己來 | 一份，寫在 `linker.js` 裡 |

失敗形狀被定死成六種（`validation` / `policy` / `expired` / `conflict` / `service` / `fatal`），前端只有一個 handler。**模組端的 JavaScript：零行。**

這一層省下的程式碼比 RPC 本身還多 —— 傳統寫法裡前端有一大半在處理「這次失敗是哪一種、要畫在哪裡」。

代價寫在 [決策書](docs/Linker/decision-wizard-state.md)：伺服器要存狀態（Cache，TTL 30 分鐘），水平擴充要共用 Redis，而且**那份狀態撐不過重新整理** —— 不要拿它當草稿保存。

---

## 2. 主張二：不做 diff，所以沒有 diff 要除錯

morph / diff 的失敗長這樣：焦點掉了、捲動位置跳了、第三方插件改過的節點被蓋掉、`wire:key` 漏寫導致列表重用錯元素。**這類 bug 難在你要除錯的是一個演算法**，而它的中間狀態不可觀察。

這裡沒有那個演算法。`renderBlade` 就是把伺服器回來的片段整段塞進去：

```
使用者展開了第 3 列 → 按下「重新整理列表」→ 整塊 HTML 被換掉 → 展開狀態…還在
```

還在的原因不是 diff 保住了它，而是**它從來就不在 DOM 裡**。`open` 這個值住在一個純記憶體的 key-value 裡，新節點一綁上去就讀回舊值。

| | Livewire / morphdom | 這裡 |
|---|---|---|
| 更新機制 | 算出差異再套用 | 整段替換 `innerHTML` |
| 出錯時你在除錯什麼 | 「為什麼 morph 重用了那個節點」 | 「這個 key 現在是什麼值」 |
| 怎麼觀察 | 看不到中間狀態 | `document.addEventListener('cg:state', …)` 印出每一次異動 |
| 需要 `wire:key` 嗎 | 需要，漏了就錯得很安靜 | 不需要，沒有重用 |
| 第三方改過的 DOM | 可能被蓋掉 | 一定被蓋掉（而且你知道） |
| 焦點 / 捲動 / 展開 | 靠 morph 保住 | 靠狀態存放區保住 |

除錯路徑因此是**兩個事件加一個問題**：

```js
document.addEventListener('cg:state',    e => console.log('state', e.detail.key, '→', e.detail.value));
document.addEventListener('cg:rendered', e => console.log('rendered', e.detail.root));
```

「畫面不對」只會是三種原因之一：key 沒寫進去、綁定沒生效（授權被拒，console 有紅字）、或伺服器回的片段本來就不對。三種都看得到。

**代價講清楚：** 整段替換的位元組比 diff 多。片段要切多大是你自己決定的 —— 切太大就是每次換半頁，切太小就是一頁十幾個注入點。這個決定沒有被框架拿走。

---

## 3. 核心子系統

| 子系統 | 唯一職責 | 不做什麼 | 文件 |
|---|---|---|---|
| **renderBlade** | HTML 運輸：向伺服器要一段 Blade 片段並放進畫面 | 不決定業務 | [docs/RenderBlade](docs/RenderBlade/README.md) |
| **state** | 客戶端記憶 + 宣告式上畫（`data-state-*`） | 不發請求 | [spec.md](docs/RenderBlade/spec.md) |
| **Linker** | 業務往返：呼叫進，`data` + 具名動作出 | 不回 HTML、不碰 DOM | [docs/Linker](docs/Linker/README.md) |
| **FileDrop** | 分塊上傳（JSON 傳不了檔案） | 不管業務 | [docs/FileDrop](docs/FileDrop/README.md) |
| **modal** | 彈出視窗：中心 / 左右抽屜 | 不抓資料 | [docs/Modal](docs/Modal/README.md) |
| **Component** | 宣告式 UI 組合：Component → Schema → Page → Cluster | 不重做通訊與 DOM transport | [docs/Component](docs/Component/architecture.md) |

三個核心模組**都不掛 `window`**。頁面唯一的入口是 HTML 屬性，而屬性要先過 `@renderObject` 的允許清單 —— 「哪一塊 DOM 被允許做什麼」寫在模板上，看一眼就知道，不用去追 JS。

---

## 4. 三十秒看懂

伺服器：

```php
class CustomerLinker extends LinkerComponent
{
    public static string $alias = 'customer';

    #[Computable]                                        // ← 前端可以呼叫（沒標就不存在）
    #[Validate(['keyword' => 'nullable|string|max:64'])]  // ← 參數規則（沒寫就收不到參數）
    public function search(array $args): LinkerResponse
    {
        $this->set('keyword', $args['keyword'] ?? '');    // ← 狀態存伺服器

        return $this->ok(['matchCount' => $this->query()->count()])
            ->call('render.fragment', [                   // ← 叫瀏覽器做事（具名動作，非 JS）
                'target' => '#customer-list-results',
                'name' => CustomerController::class,
                'params' => ['mode' => 'results'],
            ]);
    }
}
```

模板：

```blade
<div class="customer-page" @linker('customer') @renderObject('customerPanel', ['render', 'state:read', 'state:write'])>
    <input type="search" data-linker-call="search" data-linker-on="input"
           data-linker-debounce="400" data-linker-args="keyword" data-state-bind="keyword">

    <p>符合 <span data-state-text="matchCount">0</span> 筆</p>

    <div id="customer-list-results">@include('partials.customer.results')</div>
</div>
```

沒有新路由、沒有 Controller、沒有 Resource、沒有前端程式碼。

---

## 5. 實測頁面

這些不是 demo 殼，是拿真的模組把設計撞出洞來的地方。

| 路由 | 驗證什麼 |
|---|---|
| `/calculator-demo` | 狀態存放區 + 宣告式綁定 + 授權邊界（不寫 JS 能走多遠） |
| `/note/index` | 第一個完整模組。撞出來的問題寫在 [case-study-note.md](docs/RenderBlade/case-study-note.md) |
| `/customer/index` | 第一個搬到 Linker 的模組，含頭像上傳。[前後對照](docs/Linker/customer-refactor.md) |
| `/issue/index` | 使用者端 + 管理端兩條路徑、狀態機在伺服器 |
| `/ticket/index` | 彈出視窗三種 variant、步驟卡片精靈**兩個版本並排** |
| `/file/index` | FileDrop 分塊上傳 |

`/ticket/index` 那兩個精靈畫面一模一樣，差別全在 Network 面板 —— 為什麼要有兩個、該選哪一個，寫在[決策書](docs/Linker/decision-wizard-state.md)。

---

## 6. 已知的取捨

不是待辦，是設計上就這樣：

- **客戶端狀態重新整理一定歸零。** 純記憶體，不碰 storage。它不是草稿保存機制。
- **伺服器實例也撐不過重新整理。** uuid 隨 DOM 一起丟掉。要續填請寫資料庫草稿列，不要調長 TTL。
- **屬性裡沒有算術運算式。** 可以比較（`data-state-is="step=2"`），不能運算。要算東西寫成 CGEvent 或讓伺服器回值。
- **整段替換的位元組比 diff 多。** 片段切多大自己決定。
- **需要 SEO 或無 JS 可用的頁面走一般路由。** 這是漸進增強，不是唯一路徑。

其餘缺口列在 [spec.md 的已知缺口](docs/RenderBlade/spec.md#已知缺口)。

---

## 7. 開發

```bash
composer install && npm install
```

```bash
php artisan migrate --seed
```

```bash
composer run dev
```

前端沒反應通常是沒 build：`npm run dev` 或 `npm run build`。

### Docker 直接啟動

分成兩個容器：`app` 是 PHP 8.5 FPM（Alpine，內含正式環境 Composer 套件），`web` 是 nginx（Alpine，內含編譯後的 Vite 資產），
靜態檔由 nginx 直接回應，PHP 請求轉給 `app:9000`。設定檔在 `docker/nginx.conf.template` 與 `docker/php-fpm.conf`。
nginx 的上游由環境變數決定（啟動時展開模板）：`PHP_FPM_HOST`（預設 `app`）、`PHP_FPM_PORT`（預設 `9000`）。
主機名在每次請求時才解析，PHP-FPM 還沒起來或主機名錯誤只會回 502，不會讓 nginx 起不來。
預設使用 SQLite，資料庫與上傳檔保存在專案的 `storage/`（bind mount）。首次啟動時請先確認 [`APP_KEY` 的部署要求](docs/site-endpoints.md#部署與遷移)。

```bash
docker compose up -d --build
```

開啟 <http://localhost:8088>。第一次啟動會自動建立資料庫並執行 migration，
可直接在 `/register` 註冊帳號，再到 `/file/index` 使用分塊上傳。

#### 部署到 Zeabur 等平台（兩個獨立服務）

平台上沒有 compose 的服務名 `app`，`web` 映像一定要設定 PHP-FPM 的位置，不然每個 PHP 請求都是 502：

| 服務 | 映像 | 要設定的環境變數 |
|---|---|---|
| PHP-FPM | `ghcr.io/creamgod45/cgwebframework` | Laravel 的 `APP_KEY`、`APP_URL`、資料庫等 |
| nginx | `ghcr.io/creamgod45/cgwebframework-web` | `PHP_FPM_HOST` = PHP-FPM 服務的**內部主機名**（Zeabur 服務頁的 Networking／Private 顯示的完整名稱） |

- 填**完整主機名**：nginx 的 `resolver` 不套用 `/etc/resolv.conf` 的 search 網域，短名稱在 Kubernetes 上解析不到。
- 上傳檔（`/storage/...`）在 compose 是兩個容器共用 `storage/`；平台上兩個服務不共用 volume，`web` 看不到 `app` 寫入的檔案。要公開上傳檔請改用 S3 等外部儲存。

常用操作：

```bash
docker compose logs -f app web
docker compose down
```

自訂連接埠或正式網址：

```bash
DOCKER_APP_PORT=9000 DOCKER_APP_URL=https://file.example.com docker compose up -d --build
```

推送到 `main` 後，GitHub Actions 會建置 `linux/amd64` 與 `linux/arm64` 並發布：

```text
ghcr.io/creamgod45/cgwebframework:latest          # PHP-FPM（app）
ghcr.io/creamgod45/cgwebframework-web:latest      # nginx（web）
ghcr.io/creamgod45/cgwebframework:sha-<完整 commit SHA>
```

`codex/**` 分支則發布 `dev` 與 commit SHA 標籤。遠端主機用同一份 `compose.yaml`，把兩個服務的 `build` 換成 `image` 指向上面兩個映像即可；
兩個容器要在同一個網路，nginx 以服務名稱 `app` 連到 PHP-FPM。

### 測試與回歸腳本

```bash
php artisan test --compact
```

回歸檢查（HTML 壓縮、render-blade 的安全性／inline／分頁／大小、Linker 契約、問題單、筆記、FileDrop、翻譯 key 等）在 `tests/Feature/Regression/`，跑在測試資料庫，不碰實際資料：

```bash
php artisan test tests/Feature/Regression
```

### 靜態分析

```bash
composer analyse
```

PHPStan level 5 搭配 Larastan，掃描 `app/`、`routes/` 與 `database/`。Pest 測試目前不納入 PHPStan，測試仍以 Pest 執行。

---

## 部署：網站專屬端點前綴

RenderBlade 與 Linker 的四條 POST 路由共用由 `APP_KEY` 衍生的網站專屬前綴。瀏覽器從單一 JSON meta 取得三個共用端點，Stateless Linker 的簽章網址則放在元件掛載點。

同一網站的所有伺服器須使用同一把 key。升級或更換 key 時，請依部署說明同步應用程式與快取，並重新整理已開啟的頁面。路由、meta 格式、快取順序與遷移步驟見[網站專屬端點](docs/site-endpoints.md)。

---

## 8. 其他

- 變更紀錄：[CHANGELOG.md](CHANGELOG.md)
- 底層是 Laravel 13 / PHP 8.3+，Laravel 本身的文件在 [laravel.com/docs](https://laravel.com/docs)

## License

MIT。
