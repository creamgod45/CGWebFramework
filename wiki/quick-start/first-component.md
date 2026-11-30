# 第一個元件

目標：一個兩步驟的開單畫面。第一步填主旨，伺服器驗證後記住、跳到第二步。

## 步驟零：讓指令幫你開頭

```bash
php artisan make:linker Ticket
```

建出 `app/Http/LinkerComponents/TicketLinker.php`，並把 `'ticket' => TicketLinker::class` 寫進 `LinkerServiceProvider`。想先看會寫什麼就加 `--dry-run`。

底下三步是它幫你做掉的事，知道長什麼樣才改得動。

## 步驟一：寫元件

```php
namespace App\Http\LinkerComponents;

use App\Attributes\Linker\Computable;
use App\Attributes\Linker\RequiresAuth;
use App\Attributes\Linker\Validate;
use App\Support\Linker\LinkerResponse;

#[RequiresAuth]
class TicketLinker extends LinkerComponent
{
    public static string $alias = 'ticket';

    public function mount(array $params = []): void
    {
        $this->set('step', 1);          // 伺服器端狀態，前端看不到也改不到
    }

    #[Computable]
    #[Validate(['subject' => 'required|string|max:120'])]
    public function saveStep1(array $args): LinkerResponse
    {
        $this->set('subject', $args['subject']);
        $this->set('step', 2);

        return $this->ok(['step' => 2])
            ->call('dom.scrollTo', ['target' => '#step-2']);
    }
}
```

重點：

- **`#[Computable]`** —— 沒標的方法對前端不存在。
- **`#[Validate]`** —— Laravel 驗證規則。沒列出的參數收不到。
- **`$this->set()` / `$this->get()`** —— 伺服器端狀態（Stateful 模式）。
- **`$this->ok($data)`** —— `data` 會寫進客戶端 state，模板用 `data-state-*` 讀。
- **`->call()`** —— 接一個瀏覽器動作。

## 步驟二：註冊別名

`app/Providers/LinkerServiceProvider.php`：

```php
LinkerRegistry::registerMany([
    'ticket' => TicketLinker::class,
    // make:linker          ← 產生器把新的一行插在這裡上面
]);
```

前端送的是**別名**不是類別名。

**不做自動掃描是刻意的。** 這張表就是「前端能呼叫哪些元件」的完整答案；掃目錄的話，放一個檔案進去就等於開一扇門，而那件事不會出現在 diff 的顯眼處。

## 步驟三：模板

```blade
<div @linker('ticket') @renderObject('ticketWizard', ['state:read'])>
    <form>
        <input name="subject">
        <button type="button" data-linker-call="saveStep1" data-linker-args="form">下一步</button>
    </form>

    <div id="step-2" data-state-is="step=2">
        第二步…
    </div>
</div>
```

- `@linker('ticket')` 是掛載點：Stateful 模式下輸出 instance uuid 與 rev。
- `data-linker-args="form"` 收最近的 `<form>` 全部欄位。
- 驗證失敗時，錯誤訊息自動畫到 `subject` 欄位旁 —— 你不用寫。
- `data-state-is` 要讀狀態，所以要 `@renderObject` 給 `state:read`。

完成。沒有新路由、沒有 Controller、沒有 Resource、沒有前端程式碼。

## 生命週期

```mermaid
flowchart TD
    A["頁面渲染 @linker('ticket')"] --> B["mountNew()：建立實例、跑 mount()"]
    B --> C["存進 Cache，輸出 uuid + rev"]
    C --> D["使用者觸發 data-linker-call"]
    D --> E["鎖住實例 → 讀出 state"]
    E --> F{"rev 相符？"}
    F -->|否| X["回 conflict"]
    F -->|是| G["登入 → 信箱 → 權限 → #[Validate]"]
    G -->|失敗| Y["回 policy / validation"]
    G -->|通過| H["執行方法"]
    H --> I["寫回 state、rev+1、放鎖"]
    I --> J["回 data + pipeline"]
```

- 同一個實例的呼叫會被鎖住依序執行，帶舊 rev 的請求回 `conflict`。
- 閒置或到達上限就 `expired`，請使用者重新整理。
- 重新整理會建立**全新**實例 —— 未落 DB 的 state 消失。要續填請寫 DB 草稿列。

## 快取結果

讀取型方法可以快取，key 一定會混入 user id 與參數：

```php
#[Computable(cache: true, seconds: 60)]
public function stats(array $args): LinkerResponse { … }
```

快取是在權限檢查**之後**才讀的。

下一步：[心智模型](/guide/mental-model)，再到 [Linker 模板屬性](/linker/attributes)。
