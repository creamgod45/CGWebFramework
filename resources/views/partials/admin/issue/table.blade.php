@php
    /**
     * 管理端表格的外殼：工具列 + 批次動作 + 表頭 + 注入點。
     *
     * 三種狀態各歸各的層，這是這一頁最值得看的地方：
     *
     *   勾選     → 客戶端狀態（data-state-*）。選了什麼不需要伺服器知道，
     *              也不該在每次勾選時打一趟伺服器
     *   排序分頁 → 伺服器端狀態（IssueAdminLinker 的 state）。它要跟著查詢走，
     *              而且重新整理之後應該還在
     *   資料列   → renderBlade 片段。HTML 不經過 linker
     *
     * 批次動作把選取的 id 當參數送上去，伺服器**每一張單都重新過 policy** ——
     * 客戶端狀態永遠不可信。
     */
    $standalone = $standalone ?? false;
    $withMenu = $standalone && session('menu_enable', true);
@endphp
@if($withMenu)
    @include('components.layout.menu-bar')
@endif

<div class="issue-admin"
     @linker('issueAdmin')
     @renderObject('issueAdmin', ['render', 'state:read', 'state:write'])
     data-state-init="{{ json_encode([
         'keyword' => $adminFilters['keyword'] ?? '',
         'status' => $adminFilters['status'] ?? '',
         'product' => $adminFilters['product'] ?? '',
         'handler' => $adminFilters['handler'] ?? '',
         'bulkStatus' => '',
         'bulkHandler' => '',
     ], JSON_UNESCAPED_UNICODE) }}">

    <h1 class="issue-title">@lang('issue.admin.title')</h1>

    <section class="issue-admin-filters">
        <label>
            @lang('issue.filter.keyword')
            <input type="search"
                   data-state-bind="keyword"
                   data-linker-call="filter"
                   data-linker-on="input"
                   data-linker-debounce="400"
                   data-linker-args="keyword,status,product,handler"
                   placeholder="@lang('issue.filter.keyword_hint')">
        </label>

        <label>
            @lang('issue.field.status')
            <select data-state-bind="status" data-linker-call="filter" data-linker-args="keyword,status,product,handler">
                <option value="">@lang('issue.filter.any')</option>
                @foreach($issueStatuses as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>

        <label>
            @lang('issue.field.product')
            <select data-state-bind="product" data-linker-call="filter" data-linker-args="keyword,status,product,handler">
                <option value="">@lang('issue.filter.any')</option>
                @foreach($issueProducts as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>

        <label>
            @lang('issue.field.handler')
            <select data-state-bind="handler" data-linker-call="filter" data-linker-args="keyword,status,product,handler">
                <option value="">@lang('issue.filter.any')</option>
                @foreach($handlers as $handler)
                    <option value="{{ $handler->id }}">{{ $handler->name }}</option>
                @endforeach
            </select>
        </label>
    </section>

    {{--
        批次動作列。只有選到東西才出現 —— data-state-show 讀的是
        selectedCount，那個數字由 issueAdminSelect 事件維護
        （勾選是純前端的事，見 resources/js/Events/issueAdmin.js）。
    --}}
    <section class="issue-admin-bulk" data-state-show="hasSelection">
        <p>
            @lang('issue.admin.selected')<span data-state-text="selectedCount">0</span>
        </p>

        <label>
            @lang('issue.admin.bulk_status')
            <select data-state-bind="bulkStatus">
                <option value="">—</option>
                @foreach($issueStatuses as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>

        {{--
            送出的參數由 issueAdminBulk 事件組：ids 從客戶端狀態撈，
            其餘從欄位讀。這是少數需要事件的地方 —— 屬性層沒有
            「把一個陣列從狀態塞進參數」的寫法。
        --}}
        <button type="button" class="form-input-button fit"
                data-cg-event="issueAdminBulk"
                data-param-action="bulkStatus">
            @lang('issue.admin.apply')
        </button>

        <label>
            @lang('issue.admin.bulk_assign')
            <select data-state-bind="bulkHandler">
                <option value="">—</option>
                @foreach($handlers as $handler)
                    <option value="{{ $handler->id }}">{{ $handler->name }}</option>
                @endforeach
            </select>
        </label>

        <button type="button" class="form-input-button fit"
                data-cg-event="issueAdminBulk"
                data-param-action="bulkAssign">
            @lang('issue.admin.apply')
        </button>

        <button type="button" class="form-input-button fit is-danger"
                data-cg-event="issueAdminBulk"
                data-param-action="bulkDelete"
                data-param-confirm="{{ __('issue.admin.confirm_delete') }}">
            @lang('issue.admin.bulk_delete')
        </button>
    </section>

    <table class="issue-admin-table">
        <thead>
            <tr>
                <th class="is-check">
                    {{-- 全選是純前端行為，不需要伺服器 --}}
                    <input type="checkbox" data-cg-event="issueAdminSelectAll" data-cg-on="change">
                </th>
                {{--
                    表頭排序走 linker：排序狀態要跟著查詢走，所以住在伺服器。
                    再點一次換方向的判斷也在伺服器（IssueAdminLinker::sort）。
                --}}
                @foreach(['code' => __('issue.field.code'), 'status' => __('issue.field.status'), 'product' => __('issue.field.product'), 'updated_at' => __('issue.field.updated_at')] as $field => $label)
                    <th>
                        <button type="button" class="issue-sort"
                                data-linker-call="sort"
                                data-linker-args='{"by": "{{ $field }}"}'>
                            {{ $label }}
                            @if(($adminSort['by'] ?? '') === $field)
                                <span aria-hidden="true">{{ $adminSort['dir'] === 'asc' ? '▲' : '▼' }}</span>
                            @endif
                        </button>
                    </th>
                @endforeach
                <th>@lang('issue.field.subject')</th>
                <th>@lang('issue.field.handler')</th>
                <th>@lang('issue.admin.actions')</th>
            </tr>
        </thead>

        {{-- 注入點：排序、篩選、批次動作完成後只換這一塊 --}}
        <tbody id="issue-admin-rows">
            @include('partials.admin.issue.rows')
        </tbody>
    </table>
</div>
