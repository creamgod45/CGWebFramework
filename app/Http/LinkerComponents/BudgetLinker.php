<?php

namespace App\Http\LinkerComponents;

use App\Attributes\Linker\Computable;
use App\Attributes\Linker\RequiresAuth;
use App\Attributes\Linker\Validate;
use App\Models\Budget;
use App\Support\Linker\LinkerMode;
use App\Support\Linker\LinkerResponse;
use Illuminate\Support\Carbon;

/**
 * budget 的業務方法。
 *
 * 三條規則，違反了症狀都是「功能不會動」而不是「安全漏洞」：
 *
 *   1. 沒標 #[Computable] 的方法**前端叫不到**
 *   2. 沒標 #[Validate] 的方法**收不到任何參數**（$args 會是空陣列）
 *   3. 這一支不回 HTML、不碰 DOM —— 要換一塊畫面就回 render.fragment
 *
 * 別名已經註冊在 LinkerServiceProvider。模板這樣掛：
 *
 *   <div @linker('budget') @renderObject('budgetPanel', ['render', 'state:read', 'state:write'])>
 *       <button data-linker-call="example" data-linker-args="keyword">送出</button>
 *   </div>
 */
#[RequiresAuth]
class BudgetLinker extends LinkerComponent
{
    public static string $alias = 'budget';

    /**
     * 屬性參數只能是常數運算式，不能用 $this 或 Rule::date() 這種執行期呼叫，
     * 所以規則寫成字串常數。<input type="month"> 送出的格式就是 Y-m。
     */
    /**
     * 表格外層 @renderObject 的名稱。編輯視窗與欄位都在這一層裡面（state 以最近的祖先為準），
     * state.set 要寫進同一個命名空間 —— Blade 那邊用這個常數，不要寫字面值。
     */
    public const string SCOPE = 'budgetTable';

    /** 編輯視窗的 key（Modal::make 的名稱） */
    public const string EDIT_MODAL = 'budgetEdit';

    /** 編輯表單欄位綁的 state key 前綴：edit.id、edit.mouth… */
    public const string EDIT_STATE = 'edit';

    private const array UPDATE_RULES = [
        'id' => 'required|integer',
        'mouth' => 'required|date_format:Y-m',
        'budget_threshold' => 'required|numeric',
        'budget_value' => 'required|numeric',
    ];

    private const array CREATE_RULES = [
        'mouth' => 'required|date_format:Y-m',
        'budget_threshold' => 'required|numeric',
        'budget_value' => 'required|numeric',
    ];

    /**
     * 第一次掛載（伺服器渲染頁面時）。在這裡準備初始狀態。
     *
     * 狀態只在伺服器，前端拿到的只有一個不透明的 instance id ——
     * 但它**撐不過重新整理**（uuid 隨 DOM 一起丟掉）。要續填請寫資料庫，
     * 見 docs/Linker/decision-wizard-state.md。
     */
    public function mount(array $params = []): void
    {
        //
    }

    public static function mode(): LinkerMode
    {
        return LinkerMode::Stateless;
    }

    /**
     * 這個元件只准從哪幾頁被呼叫。回空陣列 = 不設限。
     *
     * 斜線開頭比路徑（吃萬用字元），其餘比路由名稱：
     *
     *   return ['/budget/*'];
     *   return ['budget.index', 'budget.view'];
     *
     * **這不是授權機制。** 瀏覽器不讓頁面偽造 Referer，所以擋得住
     * 「別的網站嵌你的端點」；但 curl 想寫什麼 Referer 就寫什麼。
     * 真正的把關是 #[Computable]、#[Authorize] 與 policy。
     *
     * @return array<int, string>
     */
    public function allowsRefererUrls(): array
    {
        return [
            'budget.index',
        ];
    }

    #[Computable]
    #[Validate(self::CREATE_RULES)]
    public function create(array $args): LinkerResponse
    {
        // 「!」把沒給的欄位歸零（日 = 1、時間 = 00:00）。少了它，日期會沿用今天：
        // 31 號送 2026-02 會溢位成 3 月 3 日
        $carbon = Carbon::createFromFormat('!Y-m', $args['mouth']);
        $args['mouth'] = $carbon->format('m');
        $args['year'] = $carbon->format('Y');

        Budget::create([
            'year' => $args['year'],
            'mouth' => $args['mouth'],
            'value' => $args['budget_value'],
            'threshold' => $args['budget_threshold'],
            'user_id' => auth()->id(),
        ]);

        // 建好就清空新增表單，連續輸入下一筆不用自己刪
        return $this->listing()
            ->then('form.reset', ['target' => '.budget-form']);
    }

    /**
     * 列表。只回資料，HTML 由頁面上的參考結構（data-linker-ref-dom="budget"）複製出來。
     *
     * 不加快取：#[Computable(true)] 會讓剛新增的那筆在快取過期前都看不到。
     */
    #[Computable(true)]
    #[Validate([
        'page' => 'nullable|integer|min:1',
    ])]
    public function show(array $args = []): LinkerResponse
    {
        return $this->listing((int) ($args['page'] ?? 1));
    }

    /**
     * 按下某一列的「編輯」：把那一筆填進編輯表單，再打開視窗。
     *
     * 先填再開 —— 反過來的話視窗會先閃一下上一筆的值。
     */
    #[Computable]
    #[Validate(['id' => 'required|integer'])]
    public function edit(array $args): LinkerResponse
    {
        $budget = $this->own((int) $args['id']);

        if ($budget === null) {
            return LinkerResponse::service(__('budget.not_found'));
        }

        $response = $this->ok();

        foreach ([
            'id' => $budget->id,
            'mouth' => sprintf('%04d-%02d', (int) $budget->year, (int) $budget->mouth),   // <input type="month"> 的格式
            'budget_threshold' => $budget->threshold,
            'budget_value' => $budget->value,
        ] as $field => $value) {
            $response->call('state.set', ['scope' => self::SCOPE, 'key' => self::EDIT_STATE.'.'.$field, 'value' => $value]);
        }

        return $response->call('state.set', ['scope' => self::SCOPE, 'key' => self::EDIT_MODAL, 'value' => true]);
    }

    #[Computable]
    #[Validate(self::UPDATE_RULES)]
    public function update(array $args): LinkerResponse
    {
        $budget = $this->own((int) $args['id']);

        if ($budget === null) {
            return LinkerResponse::service(__('budget.not_found'));
        }

        $month = Carbon::createFromFormat('!Y-m', $args['mouth']);

        $budget->update([
            'year' => $month->format('Y'),
            'mouth' => $month->format('m'),
            'threshold' => $args['budget_threshold'],
            'value' => $args['budget_value'],
        ]);

        return $this->listing()
            ->then('state.set', ['scope' => self::SCOPE, 'key' => self::EDIT_MODAL, 'value' => false])
            ->then('ui.toast', ['level' => 'success', 'message' => __('budget.saved')]);
    }

    #[Computable]
    #[Validate(['id' => 'required|integer'])]
    public function delete(array $args): LinkerResponse
    {
        $budget = $this->own((int) $args['id']);

        if ($budget === null) {
            return LinkerResponse::service(__('budget.not_found'));
        }

        $budget->delete();

        return $this->listing()
            ->then('ui.toast', ['level' => 'success', 'message' => __('budget.deleted')]);
    }

    /**
     * 只找自己的。id 是前端送來的，任何人都能改成別人的 —— 一律帶 user_id 查，
     * 找不到就當不存在（不區分「不存在」與「不是你的」，不洩漏別人有哪些 id）。
     */
    private function own(int $id): ?Budget
    {
        return Budget::query()
            ->where('user_id', auth()->id())
            ->find($id);
    }

    private function listing(int $page = 1): LinkerResponse
    {
        return $this->ok([])
            ->call('dom.repeat', [
                'ref' => 'budget',
                'items' => self::page(auth()->id(), $page),
            ]);
    }

    /**
     * 一頁資料。dom.repeat 與頁面第一次載入（@linkerRefSeed）共用，兩邊形狀一定一樣。
     *
     * 不送 paginator 的 toArray() 整包：links / *_url 對 dom.repeat 沒用，只是流量。
     *
     * @return array{data: array<int, Budget>, current_page: int, last_page: int, per_page: int, total: int}
     */
    public static function page(?int $userId, int $page = 1): array
    {
        $paginator = Budget::query()
            ->where('user_id', $userId)   // 只看自己的
            ->latest('id')
            ->paginate(30, ['id', 'year', 'mouth', 'threshold', 'value'], 'page', $page);

        return [
            'data' => $paginator->items(),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ];
    }
}
