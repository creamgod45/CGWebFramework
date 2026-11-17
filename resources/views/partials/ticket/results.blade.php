@php
    use App\Http\Controllers\TicketController;
    use Illuminate\Support\Str;

    /** 只有清單。篩選改變時只換這一塊 —— 篩選欄留在原地，焦點不會掉 */
@endphp
<section class="ticket-list">
    @forelse($tickets as $ticket)
        <article class="ticket-card">
            <div class="ticket-card-body">
                <p class="ticket-card-head">
                    <span class="issue-code">{{ $ticket->code }}</span>
                    <span class="issue-chip is-{{ $ticket->status->value }}">{{ $ticket->status->label() }}</span>
                    <span class="issue-chip">{{ $ticket->product->label() }}</span>
                    <span class="issue-chip">{{ $ticket->category->label() }}</span>
                    @unless($ticket->enable)
                        <span class="issue-chip is-closed">@lang('ticket.disabled')</span>
                    @endunless
                </p>

                <p class="ticket-card-title">{{ $ticket->title }}</p>
                <p class="ticket-card-excerpt">{{ Str::limit((string) $ticket->description, 120) }}</p>

                <p class="ticket-card-meta">
                    <span>@lang('ticket.field.assignee')：{{ $ticket->assignUser?->name ?? __('ticket.unassigned') }}</span>
                    <span>@lang('ticket.updated_at', ['date' => $ticket->updated_at?->format('Y-m-d H:i')])</span>
                </p>
            </div>

            <div class="ticket-card-actions">
                {{--
                    一次點擊做兩件事，兩件都是宣告式的：
                      @renderBlade —— 把明細畫進右側抽屜的 body
                      @modalOpen   —— 把抽屜打開（展開成 data-state-set）

                    沒有 linker 介入 —— 這只是「拿一段 HTML 放進畫面」。
                --}}
                <button type="button" class="form-input-button fit"
                        @renderBlade(TicketController::class, 'components', ['id' => $ticket->id, 'mode' => 'detail'], '#ticket-drawer-body')
                        @modalOpen('ticketPreview')>
                    @lang('ticket.preview')
                </button>

                {{-- 保留 href：中鍵開新分頁、無 JS 時走正常導頁 --}}
                <a class="form-input-button fit"
                   href="{{ route('ticket.view', $ticket) }}"
                   @renderBlade(TicketController::class, 'page', ['id' => $ticket->id, 'mode' => 'page'])>
                    @lang('ticket.view')
                </a>
            </div>
        </article>
    @empty
        <p class="ticket-empty">@lang('ticket.empty')</p>
    @endforelse

    {{-- 換頁只換這一塊：href 保留真實網址（中鍵、無 JS 照樣能用），
         有 JS 時由 renderBlade 接管，客戶端狀態不會歸零 --}}
    {{ $tickets->links('components.pagination.render-blade', [
        'render' => TicketController::class,
        'params' => ['mode' => 'results'],
        'target' => '#ticket-list-results',
    ]) }}
</section>
