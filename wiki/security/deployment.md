# 部署與營運

## APP_KEY 與端點前綴

renderBlade 與 Linker 的 POST 路由共用由 `APP_KEY` 衍生的網站專屬前綴（`/{prefix}/render`、`/{prefix}/linker`…）。

- 同一網站的所有伺服器**必須使用同一把 key**。
- 換 key 後：同步部署應用程式與快取，已開啟的頁面要重新整理。
- 細節見 repo 的 `docs/site-endpoints.md`。

## Linker 設定（`config/linker.php`）

| 設定 | 環境變數 | 預設 | 說明 |
|---|---|---|---|
| `store` | `LINKER_CACHE_STORE` | 預設 cache | 建議設獨立 store，避免 `cache:clear` 清掉進行中的流程；多機要共用 Redis |
| `stateful.idle_minutes` | `LINKER_STATEFUL_IDLE_MINUTES` | 30 | 閒置多久過期 |
| `stateful.max_lifetime_minutes` | `LINKER_STATEFUL_MAX_LIFETIME_MINUTES` | 480 | 絕對上限 |
| `stateful.lock_seconds` | `LINKER_STATEFUL_LOCK_SECONDS` | 60 | 實例鎖租期，要大於單次呼叫的最長執行時間 |
| `stateful.lock_wait_seconds` | `LINKER_STATEFUL_LOCK_WAIT_SECONDS` | 3 | 等鎖逾時回 `service` |
| `stateless.idle_minutes` | `LINKER_STATELESS_IDLE_MINUTES` | 30 | signed URL 滑動期限 |
| `stateless.max_lifetime_minutes` | `LINKER_STATELESS_MAX_LIFETIME_MINUTES` | 480 | 簽章內的絕對期限 |
| `strict.referer` | `LINKER_STRICT_REFERER` | true | Referer 白名單總開關 |
| `strict.require_referer` | `LINKER_REQUIRE_REFERER` | false | 沒有 Referer 時是否拒絕 |
| `interaction.min_delay_seconds` | `LINKER_MIN_DELAY_SECONDS` | 0.8 | 互動最低送出間隔，擋連點 |

::: warning 不要為了「續填」調長 TTL
伺服器實例撐不過重新整理（uuid 隨 DOM 丟掉）。要續填請寫 DB 草稿列。
:::

## 健康檢查

```bash
php artisan linker:list --health
```

```bash
php artisan linker:list --health --allow-network-cache
```

```bash
php artisan linker:list --health --health-user=42
```

- 第一支檢查 lifetime、Stateless 路由、本機 cache 的讀寫與鎖，用隔離 key、不 flush。
- 網路 store（Redis）要明確加旗標才會檢查。
- 第三支額外驗證 Stateless token 產生，不建立使用者、不輸出 URL。

## CI

```bash
php artisan linker:list
```

檢查 PHP 動作規格與 `actions.js` 一對一。漏掉 JS 那邊的症狀是「pipeline 跑到那一步才失敗」，越早擋越好。

```bash
php artisan test tests/Feature/Regression
```

回歸測試涵蓋 render-blade 安全性、Linker 契約等。

## 正式環境

- `APP_DEBUG=false`：關掉 dump 內容與錯誤細節。
- HTTPS 由前方代理處理時，Laravel 依 `X-Forwarded-Proto` 判斷（`bootstrap/app.php` 的 `trustProxies`）。
- `APP_RENDER_BLADE_FINGERPRINT` 可關閉片段指紋（排查時用）。
