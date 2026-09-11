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
php artisan test tests/Feature/WarehouseManagementTest.php
```

Seeder 可重複執行，會建立台北中央倉、四項生產物料、IoT 閘道器成品、BOM 與期初庫存。
