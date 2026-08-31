@php
    use App\Http\LinkerComponents\TicketLinker;

    /**
     * 工單列表的外殼。兩個入口共用：正常導頁與 render-blade 的 page 模式。
     * $tickets / $ticketFilters / 各種 options 由 TicketViewComposer 提供。
     */
    $standalone = $standalone ?? false;
    $withMenu = $standalone && session('menu_enable', true);
@endphp
@if($withMenu)
    @include('components.layout.menu-bar')
@endif

{{--
    兩個邊界掛在同一個 div 上，管的事情不同：
      @linker       —— 伺服器端實例（精靈走到第幾步、目前篩選條件）
      @renderObject —— 客戶端狀態的命名空間與允許清單

    三個彈出視窗的開關 key（newTicket / ticketPreview / ticketGuide）也落在
    這個命名空間 —— 視窗與它的觸發鈕必須在同一個物件裡，key 才對得起來。
--}}
<div class="ticket-page"
     @linker('ticket')
     @renderObject(TicketLinker::LIST_SCOPE, ['render', 'state:read', 'state:write'])
     data-state-init="{{ json_encode([
         'keyword' => $ticketFilters['keyword'] ?? '',
         'status' => $ticketFilters['status'] ?? '',
         'product' => $ticketFilters['product'] ?? '',
         'matchCount' => $tickets->total(),
         // 四個視窗預設關閉。不寫也是關的（undefined 視同 false），
         // 寫出來是為了「這一頁有哪些視窗」看模板就知道
         TicketLinker::MODAL => false,
         TicketLinker::QUICK_MODAL => false,
         'ticketPreview' => false,
         'ticketGuide' => false,
     ], JSON_UNESCAPED_UNICODE) }}">

    <header class="ticket-head">
        <h1 class="ticket-title">@lang('ticket.index')</h1>

        <div class="ticket-head-actions">
            {{-- 開視窗是純客戶端狀態，一個請求都不會發 --}}
            <button type="button" class="form-input-button fit" @modalOpen(TicketLinker::MODAL)>
                @lang('ticket.create')
            </button>

            <button type="button" class="form-input-button fit" @modalOpen(TicketLinker::QUICK_MODAL)>
                @lang('ticket.create_quick')
            </button>

            <button type="button" class="form-input-button fit" @modalOpen('ticketGuide')>
                @lang('ticket.guide.open')
            </button>
        </div>
    </header>

    {{-- 篩選列不會被重畫，所以打字時焦點不會掉 --}}
    <section class="ticket-filters">
        <label>
            @lang('ticket.filter.keyword')
            <input type="search"
                   data-state-bind="keyword"
                   data-linker-call="filter"
                   data-linker-on="input"
                   data-linker-debounce="400"
                   data-linker-args="keyword,status,product"
                   placeholder="@lang('ticket.filter.keyword_hint')">
        </label>

        <label>
            @lang('ticket.field.status')
            <select data-state-bind="status" data-linker-call="filter" data-linker-args="keyword,status,product">
                <option value="">@lang('ticket.filter.any')</option>
                @foreach($ticketStatuses as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>

        <label>
            @lang('ticket.field.product')
            <select data-state-bind="product" data-linker-call="filter" data-linker-args="keyword,status,product">
                <option value="">@lang('ticket.filter.any')</option>
                @foreach($ticketProducts as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>

        <p class="ticket-filter-hint">
            @lang('ticket.filter.matched')<span data-state-text="matchCount">{{ $tickets->total() }}</span>
        </p>
    </section>

    {{-- 重畫的注入點。掛載點與注入點不能是同一個元素 --}}
    <div id="ticket-list-results">
        @include('partials.ticket.results')
    </div>

    {{--
        中心彈出：開單精靈。

        static —— 遮罩與 Esc 不關閉。表單填到一半被一個誤觸清掉是最惱人的，
        要走就按右上角那個 ✕。

        內容用 @include 直接渲染在這裡（不是 @renderAuto），所以開視窗
        不會有第二趟請求。送出成功後由伺服器回一個 render.fragment
        把 #ticket-wizard-host 換成乾淨的第一步。
    --}}
    <x-ui.modal :name="TicketLinker::MODAL" variant="center" :title="__('ticket.wizard.title')" static>
        <div id="ticket-wizard-host">
            @include('partials.ticket.form', ['ticket' => null, 'variant' => 'server'])
        </div>
    </x-ui.modal>

    {{--
        同一個中心彈出視窗，換成本地版精靈。

        兩個版本並排放著是刻意的：畫面一模一樣，差別全在 devtools 的
        Network —— 伺服器版按兩次「下一步」是兩個請求，本地版是零個。
        取捨表寫在 TicketLinker 的類別註解。
    --}}
    <x-ui.modal :name="TicketLinker::QUICK_MODAL" variant="center"
                :title="__('ticket.wizard.local_title')" static>
        <div id="ticket-quick-wizard-host">
            @include('partials.ticket.form', ['ticket' => null, 'variant' => 'local'])
        </div>
    </x-ui.modal>

    {{--
        右側抽屜：快速預覽。

        內容是空的 —— 由清單裡那顆按鈕上的 @renderBlade 填。同一次點擊
        做兩件事：換掉抽屜的 body（renderBlade）、把 ticketPreview 設成 true
        （data-state-set）。**不需要 linker**：顯示一段 HTML 不是業務往返。
    --}}
    <x-ui.modal name="ticketPreview" variant="right" :title="__('ticket.preview')">
        <div id="ticket-drawer-body">
            <p class="ticket-empty">@lang('ticket.preview_hint')</p>
        </div>
    </x-ui.modal>

    {{-- 左側抽屜：純靜態說明。連狀態都不用寫，開關以外沒有任何互動 --}}
    <x-ui.modal name="ticketGuide" variant="left" :title="__('ticket.guide.title')">
        <ol class="ticket-guide">
            <li>@lang('ticket.guide.step1')</li>
            <li>@lang('ticket.guide.step2')</li>
            <li>@lang('ticket.guide.step3')</li>
        </ol>

        <p class="ticket-guide-note">@lang('ticket.guide.note')</p>
    </x-ui.modal>
</div>
