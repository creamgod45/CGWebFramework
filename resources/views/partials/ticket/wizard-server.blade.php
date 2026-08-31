@php
    use App\Enums\IssueCategory;
    use App\Enums\IssueProduct;
    use App\Http\LinkerComponents\TicketLinker;

    /**
     * 開單精靈 —— **伺服器版**。本地版在 wizard-local.blade.php，
     * 兩者的取捨表寫在 TicketLinker 的類別註解。
     *
     * 誰負責什麼：
     *   步驟頁首的三種樣態 —— data-state-is-class，純客戶端，不發請求
     *   哪一個面板要顯示   —— data-state-is，純客戶端，不發請求
     *   按回去看前面幾步   —— data-state-set，純客戶端，不發請求
     *   往前一步           —— linker next()，因為那一步的欄位要在伺服器驗
     *   確認頁列出填了什麼 —— data-state-text / data-state-is，純客戶端
     *   送出               —— linker submit()，資料從伺服器的 draft 拿
     *
     * 確認頁刻意不向伺服器要一份「摘要 HTML」：要顯示的東西全部在客戶端
     * 狀態裡，選項標籤也只有幾個，多一趟往返換不到任何東西。
     *
     * 精靈有自己的命名空間（巢狀物件，最近的祖先說了算）：送出成功後
     * 伺服器回 state.clear{scope:'ticketWizard'}，清的就是這一份。
     */
    $steps = [
        ['label' => __('ticket.wizard.step1'), 'hint' => __('ticket.wizard.step1_hint')],
        ['label' => __('ticket.wizard.step2'), 'hint' => __('ticket.wizard.step2_hint')],
        ['label' => __('ticket.wizard.step3'), 'hint' => __('ticket.wizard.step3_hint')],
    ];

    $products = IssueProduct::options();
    $categories = IssueCategory::options();
@endphp
{{-- 允許清單沒有 render：精靈自己不觸發渲染，重畫是伺服器回 render.fragment
     交給 renderBlade 做的，不經過這個邊界。

     命名空間取常數而不是字面值：TicketLinker 的 state.clear 要清的就是它，
     兩邊各寫一次的話改名會有一邊沒改到，而且不會報錯 --}}
<form class="cg-wizard"
      @renderObject(TicketLinker::SCOPE, ['state:read', 'state:write'])
      data-state-init="step=1 maxStep=1 enable=true">

    <p class="cg-wizard-mode">@lang('ticket.wizard.mode.server')</p>

    {{-- maxStep 由伺服器寫回來：打勾代表「這一步驗過了」，不是「看過了」 --}}
    <x-ui.wizard-steps :steps="$steps" />

    {{-- 第 1 步：產品與分類 ------------------------------------------- --}}
    <section class="cg-wizard-panel" data-state-is="step=1">
        <label class="ticket-field">
            @lang('ticket.field.product')
            <select name="product" data-state-bind="product">
                @foreach($products as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>

        <label class="ticket-field">
            @lang('ticket.field.category')
            <select name="category" data-state-bind="category">
                @foreach($categories as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>

        <label class="ticket-field is-inline">
            <input type="checkbox" name="enable" value="1" checked data-state-bind="enable">
            @lang('ticket.field.enable')
        </label>

        <div class="cg-wizard-actions">
            {{-- step 一起送：伺服器拿它跟自己記的比對，對不上就 conflict --}}
            <button type="button" class="form-input-button fit"
                    data-linker-call="next"
                    data-linker-args="product,category,enable"
                    data-linker-extra='{"step": 1}'>
                @lang('ticket.wizard.next')
            </button>
        </div>
    </section>

    {{-- 第 2 步：主旨與描述 ------------------------------------------- --}}
    <section class="cg-wizard-panel" data-state-is="step=2">
        <label class="ticket-field">
            @lang('ticket.field.title')
            <input type="text" name="title" maxlength="160" data-state-bind="title">
        </label>

        <label class="ticket-field">
            @lang('ticket.field.description')
            {{-- maxlength 跟著 migration 的 string()（255）走 --}}
            <textarea name="description" rows="5" maxlength="255" data-state-bind="description"></textarea>
        </label>

        <div class="cg-wizard-actions">
            <button type="button" class="form-input-button fit" data-state-set="step=1">
                @lang('ticket.wizard.back')
            </button>

            <button type="button" class="form-input-button fit"
                    data-linker-call="next"
                    data-linker-args="title,description"
                    data-linker-extra='{"step": 2}'>
                @lang('ticket.wizard.next')
            </button>
        </div>
    </section>

    {{-- 第 3 步：確認送出 --------------------------------------------- --}}
    <section class="cg-wizard-panel" data-state-is="step=3">
        <dl class="cg-wizard-review">
            <div class="cg-wizard-review-row">
                <dt>@lang('ticket.field.product')</dt>
                <dd>
                    {{-- 標籤是死的，選了哪一個是活的：每個選項自己判斷要不要出現 --}}
                    @foreach($products as $value => $label)
                        <span data-state-is="product={{ $value }}">{{ $label }}</span>
                    @endforeach
                </dd>
            </div>

            <div class="cg-wizard-review-row">
                <dt>@lang('ticket.field.category')</dt>
                <dd>
                    @foreach($categories as $value => $label)
                        <span data-state-is="category={{ $value }}">{{ $label }}</span>
                    @endforeach
                </dd>
            </div>

            <div class="cg-wizard-review-row">
                <dt>@lang('ticket.field.enable')</dt>
                <dd>
                    <span data-state-show="enable">@lang('ticket.yes')</span>
                    <span data-state-show="!enable">@lang('ticket.no')</span>
                </dd>
            </div>

            <div class="cg-wizard-review-row">
                <dt>@lang('ticket.field.title')</dt>
                <dd data-state-text="title"></dd>
            </div>

            <div class="cg-wizard-review-row">
                <dt>@lang('ticket.field.description')</dt>
                <dd data-state-text="description"></dd>
            </div>
        </dl>

        <div class="cg-wizard-actions">
            <button type="button" class="form-input-button fit" data-state-set="step=2">
                @lang('ticket.wizard.back')
            </button>

            <button type="button" class="form-input-button fit"
                    data-linker-call="restart"
                    data-linker-confirm="{{ __('ticket.wizard.restart_confirm') }}"
                    data-linker-confirm-title="{{ __('ticket.wizard.restart') }}">
                @lang('ticket.wizard.restart')
            </button>

            {{-- 不帶任何參數：要寫進資料庫的東西早就在伺服器的 draft 裡 --}}
            <button type="button" class="form-input-button full" data-linker-call="submit">
                @lang('ticket.wizard.submit')
            </button>
        </div>
    </section>
</form>
