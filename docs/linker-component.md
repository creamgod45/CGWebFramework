先不處理，我想要先做一個解決方案如下這是一個溝通元件的設想，你有甚麼想法

# 獨立通訊元件 LinkerComponent

## 目的

使 Dom 可以與伺服器的 LinkerComponent 進行資訊交流與持續性資料交換機制，使 lazy 機制與可被延遲載入前端去 JS 語言化，使用 PHP 統一撰寫達到完美溝通且少了前端 javascript 的邏輯。

為簡化模型必須使用統一的溝通的執行者 js linker.js，他將會負責所有 js 程式碼執行與伺服器負責運作結果

本專案有一個 RenderBlade, CGEvent 的定義和這個 JS 算是共生存在且不影響對方，反而可以巧妙使用這個元件達到協作渲染特性，為什麼這麼做?......簡化伺服器處理 html 大量字串的封包大小，交由前端處理(例如第一狀態先載入初始頁 > 如果有搜尋需求就使用 $linker.get('search') > PHP 計算好後 > 還傳到 $linker 如何封包切分
1. 是，等待是同步處理或是非同步處理，抉擇後等待完成渲染或是再次 $linker 查詢請求
2. 否，抉擇後等待完成渲染或是再次 $linker 查詢請求

可以定義動態計算方法並且呼叫計算結果與非同步載入機制 $linker.get('someMethodName') 必須有屬性才可以呼叫 `#[Computable]`

可以定義 `#[On()]` 使動作可以被觸發且連環呼叫, $linker 也可以呼叫動作 $linker.dispatch(), 監聽 $linker.on()

可以綁定 Dom 元素的顯示值或是同步狀態值

簡化型 Blade 字典語法糖簡化命名參數定義，協作 RenderBlade, CGEvent.js

可以驗證參數

可以獨立單元測試化

可以快取化

完整生命週期

政策權限驗證

可實力化 JS 程式碼

完整的 Promise 進程執行

安全性溝通避免 XSS、不信任前端資料原則

解決方案完整替代傳統撰寫 Route, Controller, JsonResource, 自製的 JS API 路由溝通省去，重複維護前端溝通的程式碼，在 PHP, Blade 就完成溝通

需求文檔: docs/linker-component.md

# 目前實作概念文件

app/Attributes/Linker/Computable.php
app/Attributes/Linker/On.php
app/Http/LinkerComponents/ChunkBundle.php
app/Http/LinkerComponents/LinkerComponent.php
app/Http/LinkerComponents/UserLinker.php
app/Traits/Linker/HandlesBindDOMComponent.php
app/Traits/Linker/HandlesChunkBundle.php
app/Traits/Linker/HandlesDataStore.php
app/Traits/Linker/HandlesEventsComponent.php
app/Traits/Linker/HandlesInjectableClass.php
app/Traits/Linker/HandlesJsEvalCalling.php
app/Traits/Linker/HandlesLifecycleComponent.php
app/Traits/Linker/HandlesPolicyComponent.php
resources/js/linker.js

目前 Codebase 定義處在 schema 發想沒有實際的業務代碼，你有甚麼想法提出嗎?>


livewire 不會成為我的根基技術使用，因為我要簡化溝通層的架構

我沒有想要綁定模型而是使用一個 LinkerComponent 定義可呼叫的屬性才可以呼叫 #[Computable]，所以我在想不用往返模型而是往返業務呼叫，因為大多數的傳統程式碼都是有一個核心邏輯如步驟1~5可能是一個過程步驟卡片，一個階段一個階段的儲存在伺服器， 然後最後儲存後再同移送到伺服器做 saveForm() 裡面又包括驗證、預防檢查、還有基本服務檢查等。如果有錯誤或是過程出錯再回滾操作並且重製變數與資料傳統設計中 js 可以占了大部分的程式碼，因為你會需要設計狀態變化與錯誤碼處理等一系列的前端統一機制

關於變數綁定取消方向性只有伺服器回完可以綁定到 Dom 與前端記憶體中