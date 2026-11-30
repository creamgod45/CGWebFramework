# 安裝與啟動

底層是 Laravel 13 / PHP 8.3+。

## 本機開發

```bash
composer install && npm install
```

```bash
php artisan migrate --seed
```

```bash
composer run dev
```

::: tip 前端沒反應？
通常是沒 build：`npm run dev` 或 `npm run build`。三個核心模組都在 Vite bundle 裡，沒 build 就不會綁定任何屬性。
:::

## Docker

單一 FrankenPHP 容器（Caddy + PHP 同一個行程），預設 SQLite，資料保存在 `storage/`。

```bash
cp compose.yaml.example compose.yaml
docker compose up -d --build
```

開啟 `http://localhost:8088`，到 `/register` 註冊帳號即可開始試。

::: warning APP_KEY
renderBlade 與 Linker 的 POST 路由共用由 `APP_KEY` 衍生的網站專屬前綴（`/{prefix}/render`、`/{prefix}/linker`…）。同一網站的所有伺服器必須使用同一把 key，換 key 後要重新整理已開啟的頁面。細節見 repo 的 `docs/site-endpoints.md`。
:::

## 先逛這幾頁

這些不是 demo 殼，是拿真的模組把設計撞出洞來的地方。邊讀教學邊開著它們，用 DevTools 看 Network 與 console。

| 路由 | 看什麼 |
|---|---|
| `/calculator-demo` | 狀態存放區 + 宣告式綁定 + 授權邊界（不寫 JS 能走多遠） |
| `/note/index` | 第一個完整模組 |
| `/customer/index` | 第一個搬到 Linker 的模組，含頭像上傳 |
| `/issue/index` | 使用者端 + 管理端兩條路徑、狀態機在伺服器 |
| `/ticket/index` | 彈出視窗、步驟卡片精靈兩個版本並排 |
| `/file/index` | FileDrop 分塊上傳 |

## 測試與檢查

```bash
php artisan test --compact
```

```bash
php artisan linker:list
```

`linker:list` 檢查 PHP 的動作規格與 JS 的實作是否一對一，值得掛進 CI。

## 這份 wiki 本身

wiki 是獨立的 VitePress 站，放在 `wiki/`，不影響主程式的 Vite 設定：

```bash
cd wiki && npm install && npm run dev
```

下一步：[第一個元件](./first-component)。
