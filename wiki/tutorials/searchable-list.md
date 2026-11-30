# 教學：可搜尋的客戶列表

做一個列表頁：打字即搜尋、顯示筆數、可刪除，重新整理列表時展開的列不會收起來。

最終成品只有 **一個 Linker、一個 Controller 方法、兩個 Blade 檔**，沒有 JS。

## 1. 規劃：誰做什麼

| 需求 | 交給 |
|---|---|
| 搜尋關鍵字、筆數 | Linker 方法回 `data` → `data-state-text` |
| 列表 HTML | renderBlade（Linker 回 `render.fragment`） |
| 展開某一列 | 客戶端 state（`data-state-toggle`） |
| 刪除 | Linker 方法 + `data-linker-confirm-danger` |

## 2. 頁面 Controller

一般路由照舊，負責第一次渲染；同一個 Controller 也提供片段：

```php
namespace App\Http\Controllers;

use App\Models\Customer;
use App\Traits\CanRenderCallSafely;
use Illuminate\Contracts\View\View;

class CustomerController extends Controller
{
    use CanRenderCallSafely;

    public function index(): View
    {
        return view('pages.customer.index', [
            'customers' => Customer::query()->latest()->paginate(20),
        ]);
    }

    /** renderBlade 呼叫的入口。params 是不可信輸入。 */
    public function renderCallSafely(array $params = [], string $method = 'components'): View
    {
        $keyword = mb_substr((string) ($params['keyword'] ?? ''), 0, 64);

        return view('partials.customer.results', [
            'customers' => Customer::query()
                ->when($keyword !== '', fn ($q) => $q->where('name', 'like', "%{$keyword}%"))
                ->latest()
                ->paginate(20),
        ]);
    }
}
```

## 3. Linker 元件

```bash
php artisan make:linker Customer
```

```php
namespace App\Http\LinkerComponents;

use App\Attributes\Linker\Authorize;
use App\Attributes\Linker\Computable;
use App\Attributes\Linker\RequiresAuth;
use App\Attributes\Linker\Validate;
use App\Http\Controllers\CustomerController;
use App\Models\Customer;
use App\Support\Linker\LinkerResponse;

#[RequiresAuth]
class CustomerLinker extends LinkerComponent
{
    public static string $alias = 'customer';

    #[Computable]
    #[Validate(['keyword' => 'nullable|string|max:64'])]
    public function search(array $args): LinkerResponse
    {
        $keyword = $args['keyword'] ?? '';
        $this->set('keyword', $keyword);

        return $this->ok(['matchCount' => $this->query($keyword)->count()])
            ->call('render.fragment', [
                'target' => '#customer-list-results',
                'name' => CustomerController::class,
                'params' => ['keyword' => $keyword],
            ]);
    }

    #[Computable]
    #[Validate(['id' => 'required|integer'])]
    #[Authorize('delete', Customer::class, arg: 'id')]
    public function delete(array $args): LinkerResponse
    {
        Customer::query()->findOrFail($args['id'])->delete();
        $keyword = $this->get('keyword', '');

        return $this->ok(['matchCount' => $this->query($keyword)->count()])
            ->call('ui.toast', ['level' => 'success', 'message' => '已刪除'])
            ->then('render.fragment', [
                'target' => '#customer-list-results',
                'name' => CustomerController::class,
                'params' => ['keyword' => $keyword],
            ]);
    }

    protected function query(string $keyword)
    {
        return Customer::query()->when($keyword !== '', fn ($q) => $q->where('name', 'like', "%{$keyword}%"));
    }
}
```

注意：

- `delete` 的 `id` 是使用者可改的輸入，所以有 `#[Authorize]` 交給 policy 判斷。
- 刪除後用伺服器記住的 `keyword` 重畫，前端不必再送一次。
- 如果 policy 沒定義 `delete`，`Gate::allows` 會回 false —— 預設是拒絕。

## 4. 頁面模板

`resources/views/pages/customer/index.blade.php`：

```blade
<div class="customer-page"
     @linker('customer')
     @renderObject('customerPanel', ['render', 'state:read', 'state:write'])>

    <input type="search" name="keyword" placeholder="搜尋客戶"
           data-state-bind="keyword"
           data-linker-call="search"
           data-linker-on="input"
           data-linker-debounce="400"
           data-linker-args="keyword">

    <p>符合 <span data-state-text="matchCount">{{ $customers->total() }}</span> 筆</p>

    <div id="customer-list-results">
        @include('partials.customer.results')
    </div>
</div>
```

- `@linker` 掛在**外層**，不會被重畫（否則每次都產生新 instance）。
- 列表容器 `#customer-list-results` 是被換掉的內層。
- `data-state-bind="keyword"`：重畫時搜尋框的字不會丟。

## 5. 列表片段

`resources/views/partials/customer/results.blade.php`：

```blade
<ul>
    @forelse ($customers as $c)
        <li>
            <button type="button" data-state-toggle="open{{ $c->id }}">{{ $c->name }}</button>

            <div data-state-show="open{{ $c->id }}">
                <p>{{ $c->email }}</p>
                <button type="button"
                        data-linker-call="delete"
                        data-linker-args='{"id": {{ $c->id }}}'
                        data-linker-confirm="刪除 {{ $c->name }} 後無法復原"
                        data-linker-confirm-danger>刪除</button>
            </div>
        </li>
    @empty
        <li>沒有符合的客戶</li>
    @endforelse
</ul>
```

片段插入後會重新掃描，所以裡面的 `data-linker-call` 與 `data-state-*` 自動生效 —— 它們找得到外層的 `@linker` 與 `@renderObject`。

## 6. 驗證

打開頁面與 DevTools：

1. 打字 → Network 只有一個 `linker` 請求（debounce 400ms），接著一個 `render` 請求。
2. 展開某一列 → 再打字搜尋 → 該列仍在結果中的話依然展開。
3. 刪除 → 確認框要按兩次 → toast → 列表與筆數更新。
4. 用 curl 對別人的客戶 id 呼叫 `delete` → 回 `policy`。

```js
document.addEventListener('cg:state', e => console.log(e.detail.key, '→', e.detail.value));
```

## 7. 進階：改用 dom.repeat

列表每列都一樣時，可以只送資料不送 HTML。把 `render.fragment` 換成：

```php
->call('dom.repeat', ['ref' => 'customers', 'items' => $this->query($keyword)->paginate(20)->toArray()])
```

模板改用參考列，見 [dom.repeat 列表](/advanced/table-repeat)。取捨：位元組更少，但沒有 JS 時只看得到空狀態列。
