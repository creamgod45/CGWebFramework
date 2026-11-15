<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Traits\CanRenderCallSafely;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

class TicketController extends Controller
{
    use CanRenderCallSafely;

    public function index(): View
    {
        return view('pages.ticket.index');
    }

    public function view(Ticket $ticket): View
    {
        Gate::authorize('view', $ticket);

        return view('pages.ticket.view', ['ticket' => $ticket]);
    }

    /**
     * render-blade 的 params 搬進 query string。
     * TicketViewComposer 對兩條路徑只認一種來源，而正常導頁只有 query string。
     */
    protected function bridgeFilters(array $params): void
    {
        request()->query->add([
            'keyword' => (string) ($params['keyword'] ?? ''),
            'status' => (string) ($params['status'] ?? ''),
            'product' => (string) ($params['product'] ?? ''),
        ]);
    }

    public function renderCallSafely(array $params = [], string $method = 'components'): View
    {
        // /render-blade 是公開路由，授權一定要自己做
        abort_unless(auth()->check(), 403);

        $mode = $params['mode'] ?? 'form';
        $id = (int) ($params['id'] ?? 0);

        if (in_array($mode, ['list', 'results'], true)) {
            $this->bridgeFilters($params);

            return $mode === 'results'
                ? view('partials.ticket.results')
                // standalone 看 method 不看 mode：components 模式自帶選單的話
                // 會在元件裡長出第二個頁首
                : view('partials.ticket.list', ['standalone' => $method === 'page']);
        }

        $ticket = null;

        if ($id > 0) {
            $ticket = Ticket::findOrFail($id);
            Gate::authorize(in_array($mode, ['detail', 'page'], true) ? 'view' : 'update', $ticket);
        }

        if (in_array($mode, ['detail', 'page'], true)) {
            abort_unless($ticket !== null, 404);

            return view(
                $mode === 'page' ? 'partials.ticket.page' : 'partials.ticket.detail',
                ['ticket' => $ticket, 'standalone' => $mode === 'page']
            );
        }

        /*
         * 開單精靈有兩個版本（伺服器逐步驗證 / 本地暫存一次送出），
         * 走同一個 mode=form。variant 是前端送來的，所以在 partial 裡
         * 走白名單，認不得就退回比較嚴的伺服器版。
         */
        return view('partials.ticket.form', [
            'ticket' => $ticket,
            'variant' => (string) ($params['variant'] ?? 'server'),
        ]);
    }
}
