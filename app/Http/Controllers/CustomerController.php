<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerRequest;
use App\Models\Customer;
use App\Traits\CanRenderCallSafely;
use App\Traits\ClaimsUploadedFiles;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class CustomerController extends Controller
{
    // 讓 /render-blade 可以呼叫這個 controller 換表單
    use CanRenderCallSafely;

    // FileDrop 上傳完的頭像要換成 customer.avatar 管的路徑
    use ClaimsUploadedFiles;

    public function index()
    {
        return view('pages.customer.index');
    }

    /**
     * render-blade 的進入點：回傳新增或編輯用的表單片段。
     *
     * params.id 有值就是編輯。params 是不可信輸入，
     * 所以先強制轉型再過 policy，不能只靠前端只送自己的 id。
     */
    public function renderCallSafely(array $params = [], string $method = 'components'): View
    {
        // /render-blade 這條路由本身是公開的（訪客頁面的 notify 要用），
        // 所以授權必須由 controller 自己負責，不能假設外面有 auth middleware
        abort_unless(auth()->check(), 403);

        $id = (int) ($params['id'] ?? 0);
        $mode = $params['mode'] ?? 'form';

        // 搜尋只換結果那一塊：篩選欄留在原地，使用者打字時焦點不會掉
        if ($mode === 'results') {
            $this->bridgeFilters($params);

            return view('partials.customer.results');
        }

        // 列表不需要 id，先處理掉。
        // standalone 要看 $method 不能寫死：components 模式自帶選單的話，
        // 會在元件裡面塞進一整頁（Notebook 那邊實測撞過）
        if ($mode === 'list') {
            $this->bridgeFilters($params);

            return view('partials.customer.list', ['standalone' => $method === 'page']);
        }

        $readOnly = in_array($mode, ['detail', 'page'], true);
        $customer = null;

        if ($id > 0) {
            $customer = Customer::findOrFail($id);

            // 檢視只需要 view 權限，編輯才要 update
            Gate::authorize($readOnly ? 'view' : 'update', $customer);
        }

        if ($readOnly) {
            abort_unless($customer !== null, 404);

            // page：整頁 body（含選單），detail：只有明細區塊
            return view(
                $mode === 'page' ? 'partials.customer.page' : 'partials.customer.detail',
                ['customer' => $customer, 'standalone' => $mode === 'page']
            );
        }

        return view('partials.customer.form', ['customer' => $customer]);
    }

    /**
     * render-blade 的 params 搬進 query string。
     *
     * CustomerViewComposer 對兩條路徑（正常導頁、render-blade）只認一種來源，
     * 而正常導頁只有 query string 可用，所以是 render-blade 這邊配合。
     * 少了這段，搜尋結果與分頁連結都不會帶關鍵字。
     */
    protected function bridgeFilters(array $params): void
    {
        // 空值不進 query：分頁連結會帶著 query 走，加了空的就是 ?keyword=&page=2
        request()->query->add(array_filter([
            'keyword' => (string) ($params['keyword'] ?? ''),
        ], fn ($value) => $value !== ''));
    }

    public function view(Customer $customer)
    {
        Gate::authorize('view', $customer);

        return view('pages.customer.view', ['customer' => $customer]);
    }

    public function create(CustomerRequest $request)
    {
        $customer = new Customer($request->safe()->except('avatar', 'avatar_file', 'remove_avatar'));
        $customer->user_id = $request->user()->id;

        $this->syncAvatar($customer, $request);

        $customer->save();

        toast(__('customer.created', ['name' => $customer->name]), fn ($t) => $t->success());

        return redirect()->route('customer.index');
    }

    public function update(Customer $customer, CustomerRequest $request)
    {
        // FormRequest 已經擋過一次，這裡是第二道保險
        Gate::authorize('update', $customer);

        $customer->fill($request->safe()->except('avatar', 'avatar_file', 'remove_avatar'));

        $this->syncAvatar($customer, $request);

        $customer->save();

        toast(__('customer.updated', ['name' => $customer->name]), fn ($t) => $t->success());

        return redirect()->route('customer.index');
    }

    public function delete(Customer $customer, Request $request)
    {
        Gate::authorize('delete', $customer);

        $name = $customer->name;

        $this->deleteAvatar($customer->avatar);
        $customer->delete();

        toast(__('customer.deleted', ['name' => $name]), fn ($t) => $t->success());

        return redirect()->route('customer.index');
    }

    /** 頭像的新增 / 置換 / 移除都收在這裡，create 與 update 共用 */
    protected function syncAvatar(Customer $customer, CustomerRequest $request): void
    {
        if ($request->boolean('remove_avatar')) {
            $this->deleteAvatar($customer->avatar);
            $customer->avatar = null;
        }

        // FileDrop 上傳完成後送來的檔案 id。有 JS 時走的是這條，
        // input[type=file] 只是 noscript 的退路，所以這裡優先
        if ($request->filled('avatar_file')) {
            $this->deleteAvatar($customer->avatar);

            $customer->avatar = $this->claimUploadedFile(
                (int) $request->validated('avatar_file'),
                'customers',
                $request->user()->id,
                'image/',
            );

            return;
        }

        if (! $request->hasFile('avatar')) {
            return;
        }

        // 舊檔先刪，不然換過幾次就在 disk 上留一堆孤兒檔
        $this->deleteAvatar($customer->avatar);

        $path = $request->file('avatar')->store('customers', 'public');

        // 磁碟不可寫時 store() 會回 false 而不是丟例外，沒擋的話會靜默存進 null
        if ($path === false) {
            throw new RuntimeException(
                'Failed to write customer avatar: '.Storage::disk('public')->path('customers')
            );
        }

        $customer->avatar = $path;
    }

    protected function deleteAvatar(?string $path): void
    {
        if ($path && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }
}
