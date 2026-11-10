# FlowStock 倉儲與生產管理

入口：`/warehouse`（需登入）

## 核心流程

### 庫存

- 入庫以「倉庫 + 品項 + 批號」累加庫存。
- 盤點調整必須填寫原因，且盤點後數量不可小於保留量。
- 出庫依有效日期優先（FEFO）跨批扣料，過期批次不會被領用。
- 每次異動都寫入 `stock_movements`，保留異動量、批次結餘、操作人、時間與來源單據。

### 物料申請

狀態流程：

```text
草稿 → 待審核 → 已核准 → 已領料
  └→ 取消     └→ 駁回
```

建立申請後由申請人送審；審核者可逐項調整核准數量。領料時會在同一資料庫交易內檢查所有物料庫存並扣庫，任一品項不足則整單回滾。

### 生產製令

狀態流程：

```text
草稿 → 已發放 → 生產中 → 已完工
  └────────→ 取消
```

- 草稿建立時指定成品、倉庫、數量與交期。
- 發放時依當下 BOM 與耗損率計算需求並建立製令用料快照。
- 開工時一次扣除所有物料；任一物料不足會整筆回滾。
- 報工可分批進行，每次都將成品加入指定批號；累計達計畫量後自動完工。

## 頁面載入：先骨架、再資料

總覽、即時庫存、異動帳三頁的載入順序：

```text
GET /warehouse/inventory          → 骨架（導覽、標題、佔位區塊），不查任何倉儲資料表
  └ @renderAuto mode=inventory    → POST /{prefix}/render（renderBlade），WarehouseController::renderCallSafely() 查 DB
       └ 篩選 / 入庫 / 盤點        → WarehouseLinker（stateless）→ render.fragment 只換 #warehouse-inventory-results
```

| 頁面 | 資料片段（mode） | 互動後重畫（mode） | Linker 方法 |
|---|---|---|---|
| 總覽 | `dashboard` | — | — |
| 即時庫存 | `inventory`（入庫表單 + 篩選列 + 結果） | `inventory-results` | `filterInventory` / `receive` / `adjust` |
| 異動帳 | `movements`（篩選列 + 結果） | `movements-results` | `filterMovements` |

- **每頁只有一個 `@renderAuto` 容器。** 同頁的自動容器共用 meta 上同一個一次性 render token，併發時不保證都成功，所以一頁的資料一次拿完。
- 骨架頁的 query string（`?warehouse=&q=`）只做轉型，不跑 `exists` 規則；Linker 的 `#[Validate]` 才會對 DB 驗證。
- 篩選條件不存伺服器：`data-linker-args="…,warehouse,q"` 會跨表單抓篩選列的同名欄位，入庫 / 盤點後重畫時沿用目前條件。
- 分頁走 `components.pagination.render-blade`，只換結果區塊並保留篩選條件。
- `receive()` / `adjust()` 的一般 POST 路由保留，與 Linker 共用 `WarehouseController::RECEIVE_RULES` / `ADJUST_RULES`。
- 頁面需要 JavaScript 才會載入資料（`<noscript>` 會提示）。

## 資料表

- `warehouses`：倉庫主檔
- `inventory_products`：原料、耗材與成品主檔
- `warehouse_stocks`：批號庫存
- `stock_movements`：不可變庫存異動帳
- `material_requests`、`material_request_items`：物料申請與明細
- `bills_of_materials`：成品 BOM
- `production_orders`、`production_order_materials`：製令與凍結用料

## 安裝與驗證

```bash
php artisan migrate
php artisan db:seed --class=WarehouseManagementSeeder
php artisan test tests/Feature/WarehouseManagementTest.php tests/Feature/WarehouseProgressiveLoadingTest.php
```

Seeder 可重複執行，會建立台北中央倉、四項生產物料、IoT 閘道器成品、BOM 與期初庫存。
