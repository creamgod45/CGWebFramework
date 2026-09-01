<?php

namespace App\Http\LinkerComponents;

use App\Attributes\Linker\Authorize;
use App\Attributes\Linker\Computable;
use App\Attributes\Linker\Validate;
use App\Models\Customer;
use App\Support\Linker\LinkerResponse;
use App\Traits\ClaimsUploadedFiles;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * 客戶頁的 Linker 元件。
 *
 * 這支取代了 resources/js/Events/customer.js 裡的四支事件
 * （customerSave / customerEdit / customerReset / customerDelete）。
 * 對照表見 docs/Linker/customer-refactor.md。
 *
 * 分工提醒：
 *   - 這裡**不回 HTML**。要換表單、換列表，是回一個 render.fragment 動作，
 *     由 renderBlade 去要 HTML —— 兩套各做各的事
 *   - 這裡**不碰 DOM**。回的 data 會寫進客戶端狀態存放區，
 *     模板上的 data-state-* 自己上畫
 */
class CustomerLinker extends LinkerComponent
{
    // FileDrop 上傳完的頭像要換成 customer.avatar 管的路徑
    use ClaimsUploadedFiles;

    public static string $alias = 'customer';

    /**
     * 掛載點：partials/customer/list.blade.php（customer.index）與
     * partials/customer/detail.blade.php（customer.view）。
     *
     * 用模組層級的萬用字元而不是列兩個名字，理由是 render.page 這個動作
     * **不會推 history**（見 actions.js 與 pageHistory.js）：remove(back:true)
     * 把畫面換成列表之後，網址列還停在 /customer/view/3，接下來的呼叫
     * 帶的是舊頁的 Referer。寫死 customer.index 的話那些呼叫全部會被擋。
     */
    public function allowsRefererUrls(): array
    {
        return ['customer.*'];
    }

    public function mount(array $params = []): void
    {
        // 伺服器端狀態：目前在編輯哪一筆、篩選條件是什麼。
        // 前端看不到也改不到，所以「正在編輯的 id」是可信的
        $this->set('editing', null);
        $this->set('keyword', '');
    }

    /* 查詢 -------------------------------------------------------------- */

    /**
     * 關鍵字統計。示範「回資料、不回 HTML」：
     * 數字寫進狀態，模板上的 data-state-text 自己更新。
     */
    #[Computable]
    #[Validate(['keyword' => 'nullable|string|max:64'])]
    public function search(array $args): LinkerResponse
    {
        $keyword = trim($args['keyword'] ?? '');

        $this->set('keyword', $keyword);

        $count = $this->query($keyword)->count();

        return $this->ok([
            'keyword' => $keyword,
            'matchCount' => $count,
            'hasKeyword' => $keyword !== '',
        ])
            // 結果清單仍然由伺服器渲染 —— HTML 是 renderBlade 的職責，
            // linker 只負責決定「現在該重畫哪一塊、帶什麼參數」
            ->call('render.fragment', [
                'target' => '#customer-list-results',
                'name' => \App\Http\Controllers\CustomerController::class,
                'params' => ['mode' => 'results', 'keyword' => $keyword],
            ]);
    }

    /**
     * 建立前的即時檢查。這是傳統寫法裡最容易在前端重寫一次規則的地方 ——
     * 這裡規則只有一份，就是資料庫的 unique。
     */
    #[Computable]
    #[Validate(['email' => 'required|string|email|max:254', 'id' => 'nullable|integer'])]
    public function checkEmail(array $args): LinkerResponse
    {
        $taken = Customer::query()
            ->where('email', mb_strtolower(trim($args['email'])))
            ->when($args['id'] ?? null, fn ($q, $id) => $q->whereKeyNot($id))
            ->exists();

        return $this->ok([
            'emailTaken' => $taken,
            'emailHint' => $taken ? __('customer.validation.email_taken') : '',
        ]);
    }

    /* 表單切換 ---------------------------------------------------------- */

    /**
     * 切到編輯模式。
     *
     * 「現在編輯的是哪一筆」存在伺服器 —— 之後的 save 不需要相信前端送來的 id，
     * 這是 RPC 模型比往返模型省事的地方。
     */
    #[Computable]
    #[Validate(['id' => 'required|integer'])]
    #[Authorize('update', Customer::class)]
    public function edit(array $args): LinkerResponse
    {
        $this->set('editing', (int) $args['id']);

        return $this->ok(['editing' => (int) $args['id'], 'mode' => 'edit'])
            ->call('state.clear', ['scope' => 'customerForm'])
            ->then('render.fragment', [
                'target' => '#customer-form-host',
                'name' => \App\Http\Controllers\CustomerController::class,
                'params' => ['id' => (string) $args['id']],
                'fresh' => true,
            ])
            ->then('dom.scrollTo', ['target' => '#customer-form-host'])
            ->then('form.focus', ['target' => '[name=name]']);
    }

    /** 切回新增模式 */
    #[Computable]
    public function reset(array $args): LinkerResponse
    {
        $this->set('editing', null);

        return $this->ok(['editing' => null, 'mode' => 'create'])
            ->call('state.clear', ['scope' => 'customerForm'])
            ->then('render.fragment', [
                'target' => '#customer-form-host',
                'name' => \App\Http\Controllers\CustomerController::class,
                'params' => [],
                'fresh' => true,
            ]);
    }

    /* 寫入 -------------------------------------------------------------- */

    /**
     * 建立或更新。
     *
     * 走哪一條由**伺服器狀態**決定（$this->get('editing')），不是前端說了算 ——
     * 前端根本沒送 id。
     *
     * 頭像可以走這條路的理由：FileDrop 已經把檔案上傳到 /file-drop/complete，
     * 表單送的是一個 file id（純量），不是檔案本身。真正的位元組永遠不經過
     * linker —— JSON 傳不了，也不該傳。
     *
     * 驗證失敗回 validation kind，前端統一 handler 把 errors 畫到欄位上，
     * 那段 JS 只寫一次。
     */
    #[Computable]
    #[Validate([
        'name' => 'required|string|max:128',
        'email' => 'required|string|email|max:254',
        'phone' => 'nullable|string|max:32',
        'address' => 'nullable|string|max:255',
        'city' => 'nullable|string|max:64',
        'state' => 'nullable|string|max:64',
        'country' => 'nullable|string|max:64',
        'zip_code' => 'nullable|string|max:16',
        // FileDrop 完成後送來的 file id。擁有權與 mime 在 claimUploadedFile 再驗一次
        'avatar_file' => 'nullable|integer|exists:file,id',
        'remove_avatar' => 'nullable|boolean',
    ])]
    public function save(array $args): LinkerResponse
    {
        $editing = $this->get('editing');
        $customer = $editing ? Customer::find($editing) : new Customer;

        if ($editing && $customer === null) {
            return LinkerResponse::expired();
        }

        // 編輯與新增的授權條件不同，所以不能用方法層級的 #[Authorize]
        // （那個時間點還不知道要走哪一條）
        $allowed = $editing
            ? Auth::user()->can('update', $customer)
            : Auth::user()->can('create', Customer::class);

        if (! $allowed) {
            return LinkerResponse::policy();
        }

        // email 唯一性要排除自己，這條規則跟著資料走，放這裡而不是 #[Validate]
        $duplicate = Customer::query()
            ->where('email', mb_strtolower(trim($args['email'])))
            ->when($editing, fn ($q) => $q->whereKeyNot($editing))
            ->exists();

        if ($duplicate) {
            return LinkerResponse::validation([
                'email' => [__('customer.validation.email_taken')],
            ]);
        }

        $customer->fill(collect($args)->except(['avatar_file', 'remove_avatar'])->all());
        $customer->email = mb_strtolower(trim($args['email']));
        $customer->user_id = Auth::id();

        $this->syncAvatar($customer, $args);

        $customer->save();

        $this->set('editing', null);

        return $this->ok([
            'editing' => null,
            'mode' => 'create',
            'savedId' => $customer->id,
        ])
            ->call('ui.toast', [
                'level' => 'success',
                'message' => __($editing ? 'customer.updated' : 'customer.created', ['name' => $customer->name]),
            ])
            // 存檔成功要清掉表單草稿，否則舊值會蓋掉伺服器回來的新資料。
            // 這是 note 那邊踩過的坑，現在由伺服器一句話解決
            ->then('state.clear', ['scope' => 'customerForm'])
            ->then('render.fragment', [
                'target' => '#customer-form-host',
                'name' => \App\Http\Controllers\CustomerController::class,
                'params' => [],
                'fresh' => true,
            ])
            ->then('render.fragment', [
                'target' => '#customer-list-results',
                'name' => \App\Http\Controllers\CustomerController::class,
                'params' => ['mode' => 'results', 'keyword' => $this->get('keyword', '')],
            ]);
    }

    /**
     * 刪除。二次確認在前端（ui.confirm 動作），但**決定權在伺服器** ——
     * 前端只是照著回來的 pipeline 問一句話。
     */
    #[Computable]
    #[Validate(['id' => 'required|integer', 'back' => 'nullable|boolean'])]
    #[Authorize('delete', Customer::class)]
    public function remove(array $args): LinkerResponse
    {
        $customer = Customer::find($args['id']);

        if ($customer === null) {
            return $this->service(__('customer.missing'));
        }

        $name = $customer->name;

        // 頭像跟著客戶走：不刪就是 disk 上的孤兒檔
        $this->deleteAvatar($customer->avatar);
        $customer->delete();

        $response = $this->ok(['deletedId' => (int) $args['id']])
            ->call('ui.toast', ['level' => 'success', 'message' => __('customer.deleted', ['name' => $name])]);

        // 明細頁沒有 #customer-list-results 可以重畫 —— 那裡刪完要整頁換回列表。
        // 呼叫端用 back 告訴伺服器自己在哪，伺服器決定要回哪一種動作
        if (filter_var($args['back'] ?? false, FILTER_VALIDATE_BOOL)) {
            return $response->then('render.page', [
                'name' => \App\Http\Controllers\CustomerController::class,
                'params' => ['mode' => 'list'],
                'url' => route('customer.index'),
            ]);
        }

        return $response->then('render.fragment', [
            'target' => '#customer-list-results',
            'name' => \App\Http\Controllers\CustomerController::class,
            'params' => ['mode' => 'results', 'keyword' => $this->get('keyword', '')],
        ]);
    }

    /* ------------------------------------------------------------------ */

    /**
     * 頭像的置換與移除。與 CustomerController::syncAvatar() 同一套規則 ——
     * 兩條路徑（linker 與 noscript 表單 POST）都要能得到相同結果。
     */
    protected function syncAvatar(Customer $customer, array $args): void
    {
        if (filter_var($args['remove_avatar'] ?? false, FILTER_VALIDATE_BOOL)) {
            $this->deleteAvatar($customer->avatar);
            $customer->avatar = null;
        }

        if (blank($args['avatar_file'] ?? null)) {
            return;
        }

        // 舊檔先刪，不然換過幾次就在 disk 上留一堆孤兒檔
        $this->deleteAvatar($customer->avatar);

        // 這支會擋掉「別人上傳的 id」與「不是圖片的 mime」，
        // 擋下來是丟 HttpException，由 dispatch() 翻成 policy / validation
        $customer->avatar = $this->claimUploadedFile(
            $args['avatar_file'],
            'customers',
            (int) Auth::id(),
            'image/',
        );
    }

    protected function deleteAvatar(?string $path): void
    {
        if ($path && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    protected function query(string $keyword)
    {
        return Customer::query()
            ->where('user_id', Auth::id())
            ->when($keyword !== '', function ($q) use ($keyword) {
                // LIKE 的萬用字元要逃逸，否則使用者輸入 % 就是全表掃描
                $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $keyword);

                $q->where(fn ($q) => $q->where('name', 'like', "%{$escaped}%")
                    ->orWhere('email', 'like', "%{$escaped}%"));
            });
    }
}
