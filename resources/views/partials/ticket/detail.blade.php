@php
    use App\Http\Controllers\TicketController;

    /**
     * 工單明細。兩個地方共用：
     *   - 右側抽屜的 body（renderBlade components 模式）
     *   - 明細頁（partials.ticket.page 包一層外殼）
     *
     * 所以這裡不掛 @linker 也不掛 @renderObject —— 兩個呼叫端各自已經
     * 有自己的邊界了，這裡再掛一層會多一個命名空間，狀態就對不起來。
     */
    $standalone = $standalone ?? false;
@endphp
<article class="ticket-detail">
    <header class="ticket-detail-head">
        <p class="ticket-card-head">
            <span class="issue-code">{{ $ticket->code }}</span>
            <span class="issue-chip is-{{ $ticket->status->value }}">{{ $ticket->status->label() }}</span>
            <span class="issue-chip">{{ $ticket->product->label() }}</span>
            <span class="issue-chip">{{ $ticket->category->label() }}</span>
        </p>

        <h2 class="ticket-detail-title">{{ $ticket->title }}</h2>
    </header>

    <dl class="ticket-detail-fields">
        <div class="ticket-detail-row">
            <dt>@lang('ticket.field.reporter')</dt>
            <dd>{{ $ticket->user?->name ?? '—' }}</dd>
        </div>

        <div class="ticket-detail-row">
            <dt>@lang('ticket.field.assignee')</dt>
            <dd>{{ $ticket->assignUser?->name ?? __('ticket.unassigned') }}</dd>
        </div>

        <div class="ticket-detail-row">
            <dt>@lang('ticket.field.enable')</dt>
            <dd>{{ $ticket->enable ? __('ticket.yes') : __('ticket.no') }}</dd>
        </div>

        <div class="ticket-detail-row">
            <dt>@lang('ticket.field.updated_at')</dt>
            <dd>{{ $ticket->updated_at?->format('Y-m-d H:i') }}</dd>
        </div>
    </dl>

    <div class="ticket-detail-body">{{ $ticket->description }}</div>

    @if($standalone)
        <div class="ticket-detail-actions">
            <a class="form-input-button fit"
               href="{{ route('ticket.index') }}"
               @renderBlade(TicketController::class, 'page', ['mode' => 'list'])>
                @lang('ticket.back')
            </a>
        </div>
    @endif
</article>
