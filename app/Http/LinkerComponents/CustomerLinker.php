<?php

namespace App\Http\LinkerComponents;

use App\Attributes\Linker\Authorize;
use App\Attributes\Linker\Computable;
use App\Attributes\Linker\Validate;
use App\Models\Customer;
use App\Support\Linker\LinkerResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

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
    public static string $alias = 'customer';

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
            ->call('render.fragment', [
                'target' => '#customer-form-host',
                'name' => \App\Http\Controllers\CustomerController::class,
                'params' => ['id' => (string) $args['id']],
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
            ->call('render.fragment', [
                'target' => '#customer-form-host',
                'name' => \App\Http\Controllers\CustomerController::class,
                'params' => [],
            ]);
    }

    /* 寫入 -------------------------------------------------------------- */

    /**
     * 建立或更新。
     *
     * 走哪一條由**伺服器狀態**決定（$this->get('editing')），不是前端說了算。
     * 驗證失敗回 validation kind，前端統一 handler 把 errors 畫到欄位上 ——
     * 那段 JS 只寫一次，不是每個模組寫一次。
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
    ])]
    public function save(array $args): LinkerResponse
    {
        $editing = $this->get('editing');
        $customer = $editing ? Customer::find($editing) : new Customer;

        if ($editing && $customer === null) {
            return LinkerResponse::expired();
        }

        // 編輯要過 policy。新增只要登入 —— 兩者的授權條件不同，
        // 所以不能用方法層級的 #[Authorize]（那時候還不知道是哪一條路）
        if ($editing && ! Auth::user()->can('update', $customer)) {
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

        $customer->fill($args);
        $customer->email = mb_strtolower(trim($args['email']));
        $customer->user_id = Auth::id();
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
    #[Validate(['id' => 'required|integer'])]
    #[Authorize('delete', Customer::class)]
    public function remove(array $args): LinkerResponse
    {
        $customer = Customer::find($args['id']);

        if ($customer === null) {
            return $this->service(__('customer.missing'));
        }

        $name = $customer->name;
        $customer->delete();

        return $this->ok(['deletedId' => (int) $args['id']])
            ->call('ui.toast', ['level' => 'success', 'message' => __('customer.deleted', ['name' => $name])])
            ->then('render.fragment', [
                'target' => '#customer-list-results',
                'name' => \App\Http\Controllers\CustomerController::class,
                'params' => ['mode' => 'results', 'keyword' => $this->get('keyword', '')],
            ]);
    }

    /* ------------------------------------------------------------------ */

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
