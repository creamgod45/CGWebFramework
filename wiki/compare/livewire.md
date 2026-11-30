# vs Livewire

Livewire 是這套框架最直接的參照對象。兩者都讓你用 PHP 寫互動，但對「狀態」與「暴露面」的答案不同。

## 核心差異

| | Livewire | Linker |
|---|---|---|
| 狀態 | 隨每次請求往返（snapshot + 簽章校驗） | **只在伺服器**，前端拿 uuid + rev |
| 暴露面 | 元件的 public 方法與 public 屬性 | **只有 `#[Computable]` 方法**；屬性根本不存在於前端 |
| 參數 | 方法參數 + 綁定屬性 | 只收 `#[Validate]` 宣告過的鍵 |
| 回傳 | 重新渲染元件 HTML，morph 進 DOM | `data` + 具名動作；要 HTML 就請 renderBlade |
| 伺服器叫瀏覽器 | `$this->js()`、dispatch 事件 | 動作表（`ui.toast`、`render.fragment`…），沒有任意 JS |
| 錯誤 | 驗證錯誤內建；其他自訂 | 固定 kind，前端一份 handler |
| 綁定 | `wire:model` 雙向綁到伺服器屬性 | `data-state-bind` 綁到**客戶端** state；伺服器只在你呼叫時收到值 |

## 同一個功能兩種寫法

### Livewire 風格

```php
class TicketWizard extends Component
{
    public int $step = 1;
    public string $subject = '';

    public function next()
    {
        $this->validate(['subject' => 'required|max:120']);
        $this->step = 2;
    }
}
```

```blade
<input wire:model="subject">
<button wire:click="next">下一步</button>
@if ($step === 2) … @endif
```

### Linker 風格

```php
class TicketLinker extends LinkerComponent
{
    public static string $alias = 'ticket';

    public function mount(array $params = []): void
    {
        $this->set('step', 1);
    }

    #[Computable]
    #[Validate(['subject' => 'required|string|max:120'])]
    public function next(array $args): LinkerResponse
    {
        $this->set('subject', $args['subject'])->set('step', 2);

        return $this->ok(['step' => 2]);
    }
}
```

```blade
<div @linker('ticket') @renderObject('ticket', ['state:read'])>
    <form><input name="subject"></form>
    <button data-linker-call="next" data-linker-args="form">下一步</button>
    <div data-state-is="step=2">…</div>
</div>
```

## 差異帶來什麼

**Linker 比較安全的地方**

- `step` 不在前端。不需要靠「鎖定屬性」或簽章來防止竄改 —— 竄改的對象不存在。
- 新增一個 public 方法不會意外變成端點；忘了標 `#[Computable]` 的後果是「功能不會動」。
- 沒有 eval 路徑，CSP 不需要 `unsafe-eval`。

**Livewire 比較方便的地方**

- 生態系、文件、社群、第三方元件。
- 伺服器屬性直接就是模板變數，不需要區分「伺服器狀態」與「客戶端顯示值」。
- morph 會盡量保留 DOM，不必刻意切片段大小。

**取捨**

- Linker 的 Stateful 實例要存 Cache；多台機器要共用 Redis。
- 重新整理後實例消失。要續填請寫 DB 草稿。
