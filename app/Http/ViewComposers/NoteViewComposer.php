<?php

namespace App\Http\ViewComposers;

use App\Models\Note;
use App\Models\Notebook;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * 筆記列表要的資料。
 *
 * 篩選條件從 query string 讀，不是從 render-blade 的 params ——
 * 兩條路徑（正常導頁、render-blade）都會經過這裡，query string 是共同語言。
 * render-blade 那邊由前端把條件塞進 params，controller 再轉成 request 的
 * input，見 partials/note/list 的說明。
 */
class NoteViewComposer
{
    public function compose(View $view): void
    {
        $user = Auth::user();

        if ($user === null) {
            $view->with(['notes' => collect(), 'notebooks' => collect(), 'noteFilters' => []]);

            return;
        }

        $request = request();

        // 型別收斂在這裡做一次，view 拿到的一定是乾淨的
        $filters = [
            'keyword' => (string) $request->query('keyword', ''),
            'archived' => $request->boolean('archived'),
            'notebook' => (int) $request->query('notebook', 0),
        ];

        $notes = Note::query()
            ->ownedBy($user->id)
            ->archived($filters['archived'])
            ->matching($filters['keyword'])
            // 標籤在列表上要顯示，不 eager load 就是 N+1
            ->with('tags')
            ->when($filters['notebook'] > 0, fn ($q) => $q->where('notebook_id', $filters['notebook']))
            ->orderByDesc('pinned')
            ->orderByDesc('updated_at')
            ->paginate(20)
            // 換頁連結要帶著篩選條件，否則第二頁會變成沒篩選
            ->withQueryString();

        $view->with([
            'notes' => $notes,
            'notebooks' => Notebook::where('user_id', $user->id)->orderBy('name')->get(),
            'noteFilters' => $filters,
        ]);
    }
}
