# 疑難排解

先看 console。這套東西被拒絕時**一定**會留下訊息，不會安靜失敗。

## console 訊息

| 訊息開頭 | 意思 | 修法 |
|---|---|---|
| `端點設定缺失` / `端點設定格式錯誤` | 頁面缺少端點設定，或 Blade 與 JS 版本不一致 | 確認 Blade 與前端資產一起部署，重新整理 |
| `…被拒絕 —— 這個元素不在任何 data-render-blade-object 裡面` | 祖先鏈上找不到物件 | 用 `@renderObject` 包起來 |
| `…被拒絕 —— 物件 "X" 的 data-render-allow 只有 [...]` | 沒給這個動作 | 顯示要 `state:read`、寫入要 `state:write`、渲染要 `render` |
| `data-render-blade-object 需要名稱` | 值是空字串 | 給名稱 |
| `data-render-allow 有不認得的動作 X` | 打錯字 | 只有 `render`、`state:read`、`state:write` |
| `data-state-class 需要 "key:class" 格式` | 少了冒號 | `data-state-class="advanced:is-open"` |
| `data-state-init：JSON 格式錯誤` | 以 `{` 開頭但不是合法 JSON | 檢查引號，或改用 `k=v` |
| `…無法序列化，略過` | 值裡有函式、DOM 節點或循環參照 | 只放能 JSON 化的資料 |
| `renderBladeAuto：容器需要 id` | `@renderAuto` 的容器沒有 `id` | 加 `id` |

## 按鈕按了完全沒反應

1. console 有沒有「被拒絕」→ 照上表處理
2. `data-cg-event` 有沒有拼錯（`renderBlade` 大小寫敏感）
3. 該事件有沒有在 `resources/js/app.js` 被 `import`
4. 這段 HTML 是不是自己用 `innerHTML` 插進去的 → 沒經過 renderBlade 就不會重新綁定
5. 有沒有 build 前端資產

## 值存進去了，畫面沒動

- 改的是**取回來的拷貝**：`s.get('o').x = 1` 不會通知，要 `s.merge('o', { x: 1 })`。
- 陣列同理：要 `s.update('list', (l = []) => l.concat(x))`。
- 顯示端與寫入端**不在同一個命名空間**。不同物件下的同名 key 是兩個東西。

## 文字一載入就變空白

`data-state-text` 在 key 沒有值時會退回模板裡寫的文字。真的變空白通常是：

- 模板本來就沒寫初值 → 用 `data-state-init="display=0"`
- 有人 `set(key, '')` —— 那是真的設成空字串

## 重新渲染後狀態不見了

- 按了 F5？重新整理一定歸零，這是規格。
- 換到另一個分頁？兩個分頁 = 兩份狀態。
- 走了整頁導頁？`pagehide` 會清掉。
- `page` 模式換頁**不會**清 —— 這種情況也不見了才是真的有問題。

## 片段永遠不會 unchanged

片段裡是不是掛了 `@linker`？它每次渲染都產生新 uuid。把掛載點移到外層。

## 升級後端點回 404

Network 面板確認路徑。若還是舊路徑，重新整理讓 Blade 和 JS 取得同一版端點設定；多節點部署要確認 `APP_KEY` 一致。

```bash
php artisan route:list --name=renderBlade
```
