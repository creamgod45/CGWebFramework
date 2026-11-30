# 實作教學

從零做出完整模組，每一步都說明為什麼這樣寫。

| 教學 | 會用到 | 時間 |
|---|---|---|
| [可搜尋的客戶列表](./searchable-list) | Linker、renderBlade、state、`dom.repeat`、二次確認 | 20 分鐘 |
| [多步驟精靈](./wizard) | Stateful Linker、伺服器步驟 guard、`data-state-is-class`、`catch` pipeline | 25 分鐘 |

開始前請先讀完[心智模型](/guide/mental-model)，並確認 `composer run dev` 跑得起來。

做完可以對照 repo 裡的真實模組：

- `/customer/index` —— `app/Http/LinkerComponents/CustomerLinker.php`
- `/ticket/index` —— `app/Http/LinkerComponents/TicketLinker.php`
- `/budget/index` —— `app/Http/LinkerComponents/BudgetLinker.php`（`dom.repeat` + 種子）
