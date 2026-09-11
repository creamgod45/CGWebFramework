# Luma Select 完整購物 Demo

`/shop-demo` 是使用 Component → Schema → Page → Cluster 建構的端到端商店範例，不是靜態 mockup。

## 可操作流程

1. 首頁瀏覽 6 項商品，依「光與空間／工作日常／生活選物」篩選。
2. 進入商品詳情，查看價格、規格與購買保障。
3. 以 POST 加入購物車；購物車支援數量更新及移除。
4. 依商品小計計算運費，滿 NT$ 3,000 自動免運。
5. 結帳頁驗證收件、配送、付款與 Demo 同意欄位。
6. 建立 `DEMO-*` 訂單編號、顯示訂單摘要並清空購物車。
7. 商品頁透過 renderBlade 依情境局部重畫推薦商品，不重新載入整頁。
8. 登入後可使用 Stateful Linker 試算庫存與配送；結果寫回目前 render object 的 state scope，並執行具名 toast pipeline。

## 路由

```text
GET  /shop-demo
GET  /shop-demo/products/{slug}
GET  /shop-demo/cart
POST /shop-demo/cart/{slug}/add
POST /shop-demo/cart/{slug}
GET  /shop-demo/checkout
POST /shop-demo/checkout
GET  /shop-demo/complete
```

所有狀態變更皆使用 POST 與 Laravel CSRF；未知商品、分類與停用的展示環境會回傳 404。空購物車不能進入結帳。

## Demo 安全邊界

- 商品資料來自唯讀 `ShopDemoCatalog`，不依賴資料庫。
- 購物車與最後一筆 Demo 訂單只存在目前 Laravel Session。
- 金額與免運條件一律由伺服器重新計算，不採信表單傳入價格。
- 付款選項不要求信用卡號，也不呼叫付款、Email 或物流服務。
- `CG_COMPONENT_SHOWCASE=false` 時整個商店入口關閉。
- renderBlade controller 僅接受既有商品、三種白名單情境與 `components` 模式。
- Linker 沿用全域登入、CSRF、instance rev、來源路由與參數驗證，不為公開 Demo 放寬端點。

主要組合入口是 `app/Demo/Shop/ShopDemoPageFactory.php`；`ShopDemoLinker` 負責業務往返，`ShopDemoFragmentController` 只負責安全的 Blade 片段渲染。一般 Controller 仍只處理 HTTP、驗證、Session 狀態與 redirect，不手寫頁面 HTML。
