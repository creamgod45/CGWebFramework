@php
    use App\Component\Button\Button;
    use App\Component\Modal\Modal;
    use App\Component\TextInput\TextInput;
    use App\Http\LinkerComponents\BudgetLinker;
    use App\Schema\Form;

    /*
     * 編輯視窗：整頁只有一個，不放進參考列（放進去的話每一列都會複製出一個同名視窗）。
     *
     * 流程：列上的「編輯」→ BudgetLinker::edit → state.set 把該筆填進 edit.* → 打開視窗
     *       「儲存」→ BudgetLinker::update（args: form）→ dom.repeat 重畫列表 + 關視窗
     *
     * 欄位用 ->state('edit.xxx') 雙向綁定，伺服器的 state.set 一寫，欄位就跟著變。
     * scope 是外層 #budget-table 的 @renderObject(BudgetLinker::SCOPE) —— 視窗、欄位與伺服器三邊要同一個。
     */
    $state = fn (string $field) => BudgetLinker::EDIT_STATE.'.'.$field;

    $editModal = Modal::make(BudgetLinker::EDIT_MODAL, __('budget.edit'))
        ->body(
            Form::make([
                TextInput::make('id', '編號')->readOnly()->state($state('id')),
                TextInput::make('mouth', '月份')->type('month')->required()->state($state('mouth')),
                TextInput::make('budget_threshold', '臨界點')->type('number')->step('any')->required()->state($state('budget_threshold')),
                TextInput::make('budget_value', '實際值')->type('number')->step('any')->state($state('budget_value')),
                // 儲存鈕要在 <form> 裡：args 'form' 讀的是按鈕所在的那張表單，
                // 放在 footer 會讀不到（footer 在 form 外面）
                Button::make('儲存')->linkerCall('update', 'form'),
            ])->csrf(false)->key('budget-edit-form')
        )
        ->footer([
            Button::make('取消')->variant('ghost')->color('neutral')->closesModal(BudgetLinker::EDIT_MODAL),
        ]);
@endphp
@props([
    'data' => [],
    'searched' => false,
    'searchRequest' => null,
])
<div class="budget-table-bar">
    <h2 class="budget-card-title">預算列表</h2>
    <span class="budget-count">共 <strong data-linker-ref-meta="budget:total">{{ $budgetSeed['total'] ?? 0 }}</strong> 筆</span>
    <button type="button" class="budget-button budget-button--ghost" data-linker-call="show" data-linker-on="click" data-linker-refresh-on-reconnect>重新整理</button>
</div>
<div class="budget-table-wrap">
    <table class="budget-table">
        <thead>
        <tr>
            <th scope="col">年</th>
            <th scope="col">月</th>
            <th scope="col" class="is-num">臨界點</th>
            <th scope="col" class="is-num">實際值</th>
            <th scope="col" class="is-actions"><span class="sr-only">操作</span></th>
        </tr>
        </thead>
        <tbody>
        {{-- 參考結構：dom.repeat 複製這一列、填好 %欄位% 後貼在後面。本身永遠隱藏、不綁事件 --}}
        <tr class="hidden" data-linker-ref-dom="budget">
            <td>%year%</td>
            <td>%mouth%</td>
            <td class="is-num">%threshold%</td>
            <td class="is-num">%value%</td>
            <td class="is-actions">
                <button type="button"
                        class="budget-action"
                        data-linker-call="edit"
                        data-linker-on="click"
                        data-linker-args='{"id": %id% }'>編輯</button>
                <button type="button"
                        class="budget-action budget-action--danger"
                        data-linker-call="delete"
                        data-linker-on="click"
                        data-linker-confirm="確定刪除這筆預算？"
                        data-linker-confirm-danger
                        data-linker-confirm-title="刪除"
                        data-linker-confirm-label="刪除"
                        data-linker-args='{"id": %id% }'>刪除</button>
            </td>
        </tr>
        {{-- 種子有資料就先隱藏：不然 JS 填好之前會閃一下「沒有紀錄資料」 --}}
        <tr class="budget-empty" data-linker-ref-empty="budget" @if(($budgetSeed['total'] ?? 0) > 0) hidden @endif>
            <td colspan="5">還沒有預算紀錄，從左邊新增第一筆</td>
        </tr>
        </tbody>
    </table>
</div>
{{ $editModal }}

{{-- 第一頁資料：前端載入時用上面的參考列填好（不用多一次 show 往返） --}}
@linkerRefSeed('budget', $budgetSeed ?? null)

@lang('budget.test')

