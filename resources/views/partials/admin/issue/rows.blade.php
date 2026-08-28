@php
    use App\Http\Controllers\IssueController;

    /**
     * 只有資料列 + 分頁。
     *
     * 這一塊會被反覆重畫（排序、篩選、批次動作之後），所以：
     *   - 不放篩選欄，否則打字時焦點會掉
     *   - 勾選框重畫後會回到未勾選 —— 批次動作完成時伺服器會回
     *     state.clear{scope:'issueAdminSelection'}，兩邊才不會不同步
     */
@endphp
@forelse($issues as $issue)
    <tr data-issue-row="{{ $issue->id }}">
        <td class="is-check">
            {{-- 勾選純前端：選了什麼不需要伺服器知道，也不該每勾一次打一趟 --}}
            <input type="checkbox"
                   data-issue-select="{{ $issue->id }}"
                   data-cg-event="issueAdminSelect"
                   data-cg-on="change">
        </td>

        <td class="issue-code">{{ $issue->code }}</td>

        <td>
            <span class="issue-chip is-{{ $issue->status->value }}">{{ $issue->status->label() }}</span>
        </td>

        <td>{{ $issue->product->label() }}</td>

        <td>{{ $issue->updated_at?->format('Y-m-d H:i') }}</td>

        <td>
            <a href="{{ route('issue.view', $issue) }}"
               @renderBlade(IssueController::class, 'page', ['id' => $issue->id, 'mode' => 'page'])>
                {{ $issue->subject }}
            </a>
            <span class="issue-row-meta">
                {{ $issue->reporter?->name }}
                @if($issue->customer)／{{ $issue->customer->name }}@endif
                ／@lang('issue.files_count', ['count' => $issue->files_count])
                ／@lang('issue.revisions_count', ['count' => $issue->revisions_count])
            </span>
        </td>

        <td>
            {{--
                單列指派：改一列就送一次，不需要先勾選。

                data-linker-value="user" 是關鍵 —— JSON 形式的參數是死的，
                沒有它的話伺服器只會收到 id，不知道選了誰。
            --}}
            <select class="issue-row-assign"
                    data-linker-call="assign"
                    data-linker-on="change"
                    data-linker-args='{"id": {{ $issue->id }}}'
                    data-linker-value="user">
                <option value="">@lang('issue.unassigned')</option>
                @foreach($handlers as $handler)
                    <option value="{{ $handler->id }}" @selected($issue->handler_id === $handler->id)>
                        {{ $handler->name }}
                    </option>
                @endforeach
            </select>
        </td>

        <td class="issue-row-actions">
            {{--
                單列狀態動作。畫出來的是**伺服器認為現在允許的**轉移
                （處理者版本，比開單者寬）。使用者硬送別的狀態也會被
                IssueService::transition() 擋下 —— 模板只是把規則呈現出來。
            --}}
            @foreach($issue->status->allowedForHandler() as $target)
                <button type="button" class="form-input-button fit"
                        data-linker-call="status"
                        data-linker-args='{"id": {{ $issue->id }}, "status": "{{ $target->value }}"}'>
                    {{ $target->label() }}
                </button>
            @endforeach
        </td>
    </tr>
@empty
    <tr>
        <td colspan="7" class="issue-empty">@lang('issue.empty')</td>
    </tr>
@endforelse

<tr>
    <td colspan="7">
        {{--
            分頁走 linker 而不是 <a href>：整頁導向會把客戶端狀態沖掉
            （勾選、篩選都在那裡）。這是 Notebook 那邊記下來的教訓。
        --}}
        @if($issues->hasPages())
            <nav class="issue-admin-pager">
                @if($issues->currentPage() > 1)
                    <button type="button" class="form-input-button fit"
                            data-linker-call="page"
                            data-linker-args='{"page": {{ $issues->currentPage() - 1 }}}'>
                        @lang('pagination.previous')
                    </button>
                @endif

                <span>{{ $issues->currentPage() }} / {{ $issues->lastPage() }}（{{ $issues->total() }}）</span>

                @if($issues->hasMorePages())
                    <button type="button" class="form-input-button fit"
                            data-linker-call="page"
                            data-linker-args='{"page": {{ $issues->currentPage() + 1 }}}'>
                        @lang('pagination.next')
                    </button>
                @endif
            </nav>
        @endif
    </td>
</tr>
