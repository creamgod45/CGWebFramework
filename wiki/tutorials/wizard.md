# 教學：多步驟精靈

做一個三步驟的開單精靈：主旨 → 內容 → 確認送出。伺服器保證**不能跳步**，任一步驗證失敗畫面會自己跳回那一步。

## 1. 先決定狀態放哪

| 選項 | 跳步防護 | 撐過重新整理 | 往返次數 |
|---|---|---|---|
| A. Stateful Linker，每步送一次 | ✅ 伺服器擋 | ❌ | 每步一次 |
| B. 客戶端 state 暫存，最後一次送出 | 最後一起驗 | ❌ | 一次 |
| C. DB 草稿列 | ✅ | ✅ | 每步一次 |

這篇做 **A**，最後附上 B 的寫法。`/ticket/index` 兩種都有，可以並排看 Network 面板。

## 2. 元件

```php
namespace App\Http\LinkerComponents;

use App\Attributes\Linker\Computable;
use App\Attributes\Linker\RequiresAuth;
use App\Attributes\Linker\Validate;
use App\Models\Ticket;
use App\Support\Linker\LinkerResponse;

#[RequiresAuth]
class TicketWizardLinker extends LinkerComponent
{
    public static string $alias = 'ticketWizard';

    public function mount(array $params = []): void
    {
        $this->set('step', 1);
    }

    #[Computable]
    #[Validate(['subject' => 'required|string|max:120'])]
    public function saveSubject(array $args): LinkerResponse
    {
        $this->set('subject', $args['subject'])->set('step', 2);

        return $this->ok(['step' => 2])->call('form.focus', ['target' => '#ticket-body']);
    }

    #[Computable]
    #[Validate(['body' => 'required|string|max:5000'])]
    public function saveBody(array $args): LinkerResponse
    {
        if ($this->get('step') < 2) {                 // 伺服器端 guard：前端改不到 step
            return LinkerResponse::policy();
        }

        $this->set('body', $args['body'])->set('step', 3);

        return $this->ok([
            'step' => 3,
            'previewSubject' => $this->get('subject'),
        ]);
    }

    #[Computable]                                     // 沒有 #[Validate]：不收任何參數，只有「按下去」
    public function submit(array $args): LinkerResponse
    {
        if ($this->get('step') !== 3) {
            return LinkerResponse::policy();
        }

        $ticket = Ticket::create([
            'user_id' => auth()->id(),
            'subject' => $this->get('subject'),
            'body' => $this->get('body'),
        ]);

        return $this->ok(['step' => 4])
            ->call('ui.toast', ['level' => 'success', 'message' => "已建立 #{$ticket->id}"]);
    }

    #[Computable]
    #[Validate(['to' => 'required|integer|min:1|max:2'])]
    public function back(array $args): LinkerResponse
    {
        $to = min($args['to'], $this->get('step'));   // 只能往回
        $this->set('step', $to);

        return $this->ok(['step' => $to]);
    }
}
```

別忘了註冊：`'ticketWizard' => TicketWizardLinker::class`（用 `make:linker` 會自動寫）。

## 3. 模板

```blade
<div @linker('ticketWizard')
     @renderObject('ticketWizard', ['state:read', 'state:write'])
     data-state-init="step=1">

    <ol class="stepper">
        <li data-state-is-class="step=1:is-current; step>1:is-done">主旨</li>
        <li data-state-is-class="step=2:is-current; step>2:is-done">內容</li>
        <li data-state-is-class="step=3:is-current; step>3:is-done">確認</li>
    </ol>

    <form data-state-is="step=1">
        <input name="subject" data-state-bind="subject">
        <button type="button" data-linker-call="saveSubject" data-linker-args="form">下一步</button>
    </form>

    <form data-state-is="step=2">
        <textarea id="ticket-body" name="body" data-state-bind="body"></textarea>
        <button type="button" data-linker-call="back" data-linker-args='{"to":1}'>上一步</button>
        <button type="button" data-linker-call="saveBody" data-linker-args="form">下一步</button>
    </form>

    <section data-state-is="step=3">
        <p>主旨：<strong data-state-text="previewSubject"></strong></p>
        <button type="button" data-linker-call="back" data-linker-args='{"to":2}'>上一步</button>
        <button type="button" data-linker-call="submit" data-linker-args='{}'
                data-linker-confirm="確定送出？">送出</button>
    </section>

    <p data-state-is="step=4">完成！</p>
</div>
```

運作方式：

- 每個方法回 `['step' => n]`，`data` 寫進客戶端 state 的 `ticketWizard:step`，`data-state-is` / `-is-class` 自動切換畫面。
- 客戶端的 `step` 只是**顯示器**。使用者在 DevTools 把它改成 3，畫面會跳過去，但按「送出」時伺服器的 `step` 還是 1 —— 回 `policy`。
- `data-state-bind` 讓「上一步」回去時已填的字還在。

## 4. 驗證

1. 主旨留空按下一步 → 錯誤畫在欄位旁，停在第一步。
2. 在 console 執行 `document.querySelector('[data-state-is="step=3"]').hidden = false` 再按送出 → `policy`。
3. 送出後重新整理 → 回到第一步（新 instance）。這是規格，不是 bug。

## 5. 變體：一次送出（選項 B）

所有步驟只在客戶端切換，最後一次送出。省往返，但驗證要一次做完 —— 錯的欄位可能在隱藏的步驟裡，所以用 `catch` 把畫面帶回去：

```blade
<div @linker('ticketQuick') @renderObject('ticketQuickWizard', ['state:read', 'state:write']) data-state-init="step=1">
    <form>
        <fieldset data-state-is="step=1">
            <input name="subject">
            <button type="button" data-state-set="step=2">下一步</button>
        </fieldset>
        <fieldset data-state-is="step=2">
            <textarea name="body"></textarea>
            <button type="button" data-linker-call="submit" data-linker-args="form">送出</button>
        </fieldset>
    </form>
</div>
```

```php
#[Computable]
#[Validate([                                   // 沒宣告的參數收不到，所以先全部標 nullable 收進來
    'subject' => 'nullable|string|max:120',
    'body' => 'nullable|string|max:5000',
])]
public function submit(array $args): LinkerResponse
{
    $steps = [
        1 => ['subject' => 'required|string|max:120'],
        2 => ['body' => 'required|string|max:5000'],
    ];

    foreach ($steps as $step => $rules) {
        $validator = Validator::make($args, $rules);

        if ($validator->fails()) {
            // catch 而不是 call：整通呼叫是失敗的，只有 catch / always 會跑。
            // 不把 step 拉回去的話，錯誤會畫在 hidden 的面板裡，使用者只看到「按了沒反應」。
            return LinkerResponse::validation($validator->errors()->toArray())
                ->catch('state.set', ['scope' => 'ticketQuickWizard', 'key' => 'step', 'value' => $step]);
        }
    }

    Ticket::create([...]);

    return $this->ok()->call('ui.toast', ['level' => 'success', 'message' => '已建立']);
}
```

`#[Validate]` 裡直接寫 `required` 的話，失敗會在進方法之前就回 validation，沒有機會接 `catch` 把畫面帶回對的步驟 —— 所以逐步驗證放在方法裡。真實範例：`TicketLinker::quickSubmit()`。

選哪一種、什麼時候值得一趟往返，完整的推理在 repo 的 `docs/Linker/decision-wizard-state.md`。
