@php
    use App\Http\Controllers\IssueController;

    /**
     * 單張明細 + 編輯紀錄。
     * 沒有自己的 @renderObject —— 被插進外層容器時沿用它的命名空間。
     */
@endphp
<article class="issue-detail" id="issue-detail-host">
    <header class="issue-detail-head">
        <p class="issue-card-head">
            <span class="issue-code">{{ $issue->code }}</span>
            <span class="issue-chip is-{{ $issue->status->value }}">{{ $issue->status->label() }}</span>
            <span class="issue-chip">{{ $issue->product->label() }}</span>
            <span class="issue-chip">{{ $issue->category->label() }}</span>
        </p>
        <h2 class="issue-detail-subject">{{ $issue->subject }}</h2>
    </header>

    <dl class="issue-detail-meta">
        <dt>@lang('issue.field.customer')</dt>
        <dd>{{ $issue->customer?->name ?? '—' }}</dd>

        <dt>@lang('issue.field.handler')</dt>
        <dd>{{ $issue->handler?->name ?? __('issue.unassigned') }}</dd>

        <dt>@lang('issue.field.assignees')</dt>
        <dd>{{ $issue->assignees->pluck('name')->implode('、') ?: '—' }}</dd>

        <dt>@lang('issue.field.reporter')</dt>
        <dd>{{ $issue->reporter?->name ?? '—' }}</dd>
    </dl>

    {{-- 逃逸後才換行。順序反過來會把 <br> 一起逃掉 --}}
    <div class="issue-detail-body">{!! nl2br(e($issue->description)) !!}</div>

    @if($issue->files->isNotEmpty())
        <section class="issue-detail-files">
            <h3>@lang('issue.field.files')</h3>
            @include('partials.issue.attachments', ['files' => $issue->files])
        </section>
    @endif

    {{--
        往返訊息。跟編輯紀錄分開顯示：一個是人說的話，一個是系統記的異動。

        內部備註已經在查詢層過濾掉了（IssueController::load()），這裡的
        is-internal 只是把「這則客戶看不到」標出來給處理端自己看。
    --}}
    <section class="issue-conversation">
        <h3>@lang('issue.conversation')</h3>

        @forelse($issue->comments as $comment)
            <article class="issue-comment @if($comment->internal) is-internal @endif">
                <p class="issue-comment-head">
                    <strong>{{ $comment->user_name }}</strong>
                    <span>{{ $comment->created_at?->format('Y-m-d H:i') }}</span>
                    @if($comment->internal)
                        <span class="issue-chip is-pending">@lang('issue.internal_badge')</span>
                    @endif
                </p>
                {{-- 逃逸後才換行。順序反過來會把 <br> 一起逃掉 --}}
                <div class="issue-comment-body">{!! nl2br(e($comment->body)) !!}</div>
            </article>
        @empty
            <p class="issue-empty">@lang('issue.no_comments')</p>
        @endforelse

        {{--
            回覆框。能不能回由 policy 決定（結案的單不能再回），
            而模板只是照著畫 —— 送出時 IssueLinker::reply() 會再判一次。
        --}}
        @can('comment', $issue)
            <div class="issue-reply" @renderObject('issueReply', ['render', 'state:read', 'state:write'])>
                <textarea name="body" rows="3" maxlength="4000"
                          data-state-bind="body"
                          placeholder="@lang('issue.reply_placeholder')"></textarea>

                @can('viewInternal', $issue)
                    {{-- 內部備註只有處理端看得到這個選項，伺服器也會再驗一次 --}}
                    <label class="issue-reply-internal">
                        <input type="checkbox" name="internal" value="1" data-state-bind="internal">
                        @lang('issue.internal_note')
                    </label>
                @endcan

                <button type="button" class="form-input-button fit"
                        data-linker-call="reply"
                        data-linker-args="body,internal"
                        data-linker-extra='{"id": {{ $issue->id }}}'>
                    @lang('issue.reply')
                </button>
            </div>
        @endcan
    </section>

    {{--
        編輯紀錄：誰在什麼時候把哪個欄位從 A 改成 B。
        user_name 是快照，所以人被刪掉之後仍然看得到是誰改的。
    --}}
    <section class="issue-revisions">
        <h3>@lang('issue.revisions')</h3>

        @forelse($issue->revisions as $revision)
            <article class="issue-revision">
                <p class="issue-revision-head">
                    <strong>{{ $revision->user_name }}</strong>
                    <span>{{ $revision->created_at?->format('Y-m-d H:i') }}</span>
                    @if($revision->note)<em>{{ $revision->note }}</em>@endif
                </p>
                <ul>
                    @foreach($revision->lines() as $line)
                        <li>{{ $line['field'] }}：{{ $line['from'] ?: '—' }} → {{ $line['to'] ?: '—' }}</li>
                    @endforeach
                </ul>
            </article>
        @empty
            <p class="issue-empty">@lang('issue.no_revisions')</p>
        @endforelse
    </section>

    <footer class="issue-detail-actions">
        <a class="form-input-button fit" href="{{ route('issue.index') }}"
           @renderBlade(IssueController::class, 'page', ['mode' => 'list'])>
            @lang('issue.back')
        </a>

        {{-- 能改成什麼由伺服器的轉移表決定，模板只是把允許的畫出來 --}}
        @foreach($issue->status->allowedForReporter() as $target)
            <button type="button" class="form-input-button fit"
                    data-linker-call="changeStatus"
                    data-linker-args='{"id": {{ $issue->id }}, "status": "{{ $target->value }}"}'
                    data-linker-confirm="{{ __('issue.confirm_status', ['status' => $target->label()]) }}"
                    data-linker-confirm-title="{{ $target->label() }}">
                {{ $target->label() }}
            </button>
        @endforeach
    </footer>
</article>
