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
            <ul>
                @foreach($issue->files as $file)
                    <li>{{ $file->original_name }}（{{ $file->mime_type }}）</li>
                @endforeach
            </ul>
        </section>
    @endif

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
