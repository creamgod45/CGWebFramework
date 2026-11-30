# RenderBlade 與 Linker 的網站專屬端點

四條 POST 路由共用同一個網站專屬前綴。`{prefix}` 是說明用佔位符。[路由註冊](../routes/web.php)會代入該網站的確切值，因此舊固定路徑與任意其他前綴都無法命中。PHP 端以路由名稱產生 URL。

| 路由名稱 | 路徑 | 請求檢查 |
|---|---|---|
| `renderBlade` | `/{prefix}/render` | Web session、CSRF、一次性 render token。需要登入或物件權限的 controller 自行把關 |
| `renderBlade.token` | `/{prefix}/render/token` | Web session、CSRF、每分鐘 60 次。關閉 `app.render_blade` 時回 404 |
| `linker.call` | `/{prefix}/linker` | Web session、登入、CSRF、每分鐘 120 次，加上實例、版本與方法檢查 |
| `linker.stateless.call` | `/{prefix}/linker/stateless/{alias}/call` | Web session、登入、CSRF、每分鐘 120 次，加上簽章、期限、使用者與方法檢查 |

[`SiteEndpoints`](../app/Support/SiteEndpoints.php)用 `config('app.key')` 作為 HMAC-SHA256 的 key，取結果前 16 個小寫十六進位字元。路由前綴與 meta 名稱分別使用 `cg:endpoint-prefix:v1` 與 `cg:endpoint-meta:v1` 衍生，meta 名稱再加上 `m-`。同一把 key 的結果在請求、分頁及伺服器之間一致。

## 瀏覽器如何取得 URL

啟用 `app.render_blade` 時，[共用 Blade 版型](../resources/views/layouts/base-ui-layout.blade.php)在 `<html data-cg-endpoints="…">` 提供 meta 名稱，在 `<head>` 中輸出同名 meta。其 `content` 是由路由名稱產生的 JSON，欄位如下。

| JSON 欄位 | JS 讀取方式 | 用途 |
|---|---|---|
| `r` | `endpoint('render')` | RenderBlade 請求 |
| `t` | `endpoint('renderToken')` | 補發一次性 render token |
| `l` | `endpoint('linker')` | Stateful Linker 呼叫 |

[`endpoints.js`](../resources/js/endpoints.js)首次讀取時解析設定並快取。缺少設定、JSON 無法解析或所需欄位不是非空字串時，讀取器會報錯。舊版的 `render-url`、`render-token-url`、`linker-url` meta 已移除。

Stateless Linker 使用掛載點的 `data-linker-url`。[`StatelessLinkerToken`](../app/Support/Linker/StatelessLinkerToken.php)以命名路由產生含新前綴的暫時簽章網址，續期後由前端更新掛載點。Linker 共用執行層仍會先讀取 `endpoint('linker')`，再由 transport 按掛載模式選擇網址。

`csrf-token` 和 `render-token` 仍各自存放於原本的 meta。RenderBlade 回傳新 `key` 時更新 `render-token`，包括指紋命中而省略 HTML 的情況。歷史導覽會先嘗試補發 token，再啟動自動渲染。bfcache 還原時，`pageshow.persisted` 也會觸發補發。補發請求走標準 CSRF，成功時回傳 `{ "key": "…" }` 並標記 `Cache-Control: no-store, private`。補發失敗會留下警告並保留頁面原有 token，後續渲染由既有的錯誤處理接手。

網址前綴與 meta 名稱能降低固定路徑、固定名稱的盲掃命中率。能讀取頁面或觀察瀏覽器請求的程式仍能取得網址，存取權限由各端點的伺服器檢查決定。

## 部署與遷移

- 啟動前提供有效的 `APP_KEY`。目前在空 key 下註冊路由會拋出例外，首次安裝須先從部署環境注入 key，因為 `php artisan key:generate` 也會經過應用程式啟動流程。
- 同一網站的所有節點使用相同的 `APP_KEY` 與應用程式版本。不同網站各自配置 key。
- 使用 Laravel 快取時，在部署環境套用正式設定後，先執行 `php artisan config:cache`，再執行 `php artisan route:cache`。路由快取存的是建立快取當下的確切路徑。
- 切換到這版時一起發布 Blade、前端資產與路由。舊頁面仍持有固定網址或舊 meta 格式，需重新整理以取得新設定與簽章網址。
- 更換 `APP_KEY` 會同時改變前綴與 meta 名稱。讓所有節點同步使用新 key，依上述順序重建快取，再重新整理已開啟的頁面。
- 用 `php artisan route:list --name=renderBlade` 和 `php artisan route:list --name=linker` 核對部署實際註冊的路由。反向代理、WAF 或監控規則若依賴舊路徑，也需更新。
