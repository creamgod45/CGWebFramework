@php
    use App\Enums\IssueStatus;
    use App\Http\Controllers\IssueController;

    /** 只有清單。篩選改變時只換這一塊 —— 篩選欄留在原地，焦點不會掉 */
@endphp
<section class="issue-list">
    @forelse($issues as $issue)
        <article class="issue-card is-{{ $issue->status->value }}">
            <div class="issue-card-body">
                <p class="issue-card-head">
                    <span class="issue-code">{{ $issue->code }}</span>
                    <span class="issue-chip is-{{ $issue->status->value }}">{{ $issue->status->label() }}</span>
                    <span class="issue-chip">{{ $issue->product->label() }}</span>
                    <span class="issue-chip">{{ $issue->category->label() }}</span>
                    @if($issue->files_count)
                        <span class="issue-chip">@lang('issue.files_count', ['count' => $issue->files_count])</span>
                    @endif
                </p>

                <p class="issue-card-subject">{{ $issue->subject }}</p>
                <p class="issue-card-excerpt">{{ $issue->excerpt() }}</p>

                <p class="issue-card-meta">
                    @if($issue->customer)<span>{{ $issue->customer->name }}</span>@endif
                    <span>@lang('issue.field.handler')：{{ $issue->handler?->name ?? __('issue.unassigned') }}</span>
                    <span>@lang('issue.updated_at', ['date' => $issue->updated_at?->format('Y-m-d H:i')])</span>
                </p>
            </div>

            <div class="issue-card-actions">
                {{-- 保留 href：中鍵開新分頁、無 JS 時走正常導頁 --}}
                <a class="form-input-button fit"
                   href="{{ route('issue.view', $issue) }}"
                   @renderBlade(IssueController::class, 'page', ['id' => $issue->id, 'mode' => 'page'])>
                    @lang('issue.view')
                </a>

                @can('update', $issue)
                    <button type="button" class="form-input-button fit"
                            data-linker-call="edit"
                            data-linker-args='{"id": {{ $issue->id }}}'>
                        @lang('issue.edit')
                    </button>
                @endcan

                {{--
                    能改成什麼由伺服器的轉移表決定，模板只是把「現在允許的」畫出來。
                    使用者按了不允許的狀態也會被 IssueService::transition() 擋下。
                --}}
                @foreach($issue->status->allowedForReporter() as $target)
                    <button type="button" class="form-input-button fit"
                            data-linker-call="changeStatus"
                            data-linker-args='{"id": {{ $issue->id }}, "status": "{{ $target->value }}"}'
                            data-linker-confirm="{{ __('issue.confirm_status', ['status' => $target->label()]) }}"
                            data-linker-confirm-title="{{ $target->label() }}">
                        {{ $target->label() }}
                    </button>
                @endforeach
            </div>
        </article>
    @empty
        <p class="issue-empty">@lang('issue.empty')</p>
    @endforelse

    {{-- 換頁只換這一塊：href 保留真實網址（中鍵、無 JS 照樣能用），
         有 JS 時由 renderBlade 接管，客戶端狀態不會歸零 --}}
    {{ $issues->links('components.pagination.render-blade', [
        'render' => IssueController::class,
        'params' => ['mode' => 'results'],
        'target' => '#issue-list-results',
    ]) }}
</section>
