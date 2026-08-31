@php
    use App\Enums\IssueCategory;
    use App\Enums\IssueProduct;
    use App\Http\LinkerComponents\TicketLinker;

    /**
     * 開單精靈 —— **本地版**。伺服器版在 wizard-server.blade.php，
     * 兩者的取捨表寫在 TicketLinker 的類別註解。
     *
     * 送出之前**一個請求都不發**。跟伺服器版比，差的只有兩個屬性：
     *
     *   伺服器版  <button data-linker-call="next" data-linker-extra='{"step":1}'>
     *   本地版    <button data-state-set="step=2">
     *
     * 其餘（頁首樣態、面板切換、確認頁摘要）兩個版本一模一樣 —— 那些本來
     * 就沒有一個需要伺服器。這就是為什麼「純顯示的東西不要走 linker」：
     * 拿掉那兩個屬性，三趟往返就變成一趟。
     *
     * 三件事要知道：
     *
     *   1. 沒有逐步驗證。按「下一步」不會檢查任何東西，錯誤全部集中在
     *      送出的時候。欄位少、規則便宜的表單這樣比較順；規則貴或步驟
     *      之間有相依（第 2 步的選項取決於第 1 步）就該用伺服器版。
     *
     *   2. 打勾看的是 step 不是 maxStep（reached-key="step"）。伺服器版的
     *      打勾代表「這一步驗過了」，這裡沒有人驗過，所以只能代表
     *      「已經走過去了」—— 不要讓兩個版本的同一個符號意思不一樣。
     *
     *   3. 草稿活在客戶端狀態裡，重新整理就沒了（state.js 是純記憶體，
     *      刻意不進 storage）。這是規格不是缺陷 —— 要能續填就是伺服器版。
     *
     * 安全性上兩個版本的**資料**一樣硬：quickSubmit() 會把每一步的規則
     * 重跑一次，前端送什麼都不算數。差別只在流程守衛。
     */
    $steps = [
        ['label' => __('ticket.wizard.step1'), 'hint' => __('ticket.wizard.step1_hint')],
        ['label' => __('ticket.wizard.step2'), 'hint' => __('ticket.wizard.step2_hint')],
        ['label' => __('ticket.wizard.step3'), 'hint' => __('ticket.wizard.step3_hint')],
    ];

    $products = IssueProduct::options();
    $categories = IssueCategory::options();
@endphp
<form class="cg-wizard"
      @renderObject(TicketLinker::QUICK_SCOPE, ['state:read', 'state:write'])
      data-state-init="step=1 enable=true">

    <p class="cg-wizard-mode">@lang('ticket.wizard.mode.local')</p>

    {{-- reached-key 指回 step：沒有伺服器進度可看，打勾只代表走過去了 --}}
    <x-ui.wizard-steps :steps="$steps" reached-key="step" />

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
            {{-- 這一顆就是兩個版本唯一的差別：寫一個數字，不發請求 --}}
            <button type="button" class="form-input-button fit" data-state-set="step=2">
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

            <button type="button" class="form-input-button fit" data-state-set="step=3">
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

        <p class="cg-wizard-note">@lang('ticket.wizard.local_note')</p>

        <div class="cg-wizard-actions">
            <button type="button" class="form-input-button fit" data-state-set="step=2">
                @lang('ticket.wizard.back')
            </button>

            {{--
                整個流程唯一的請求。欄位是明挑的（不是 args="form"）——
                多送的欄位伺服器不收，少送的會被 stepErrors() 擋下來。

                驗證沒過時 quickSubmit() 會回一個 catch 動作，把 step 拉回
                出問題的那一張卡片，錯誤訊息才看得到。
            --}}
            <button type="button" class="form-input-button full"
                    data-linker-call="quickSubmit"
                    data-linker-args="product,category,enable,title,description">
                @lang('ticket.wizard.submit')
            </button>
        </div>
    </section>
</form>
