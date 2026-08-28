<?php

namespace App\Http\Controllers;

use App\Http\Requests\NoteRequest;
use App\Models\Note;
use App\Models\Notebook;
use App\Models\NoteTag;
use App\Traits\CanRenderCallSafely;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Notebook 小筆記。
 *
 * render-blade 的片段模式（params.mode）：
 *   list    —— 列表外殼（篩選欄 + 結果）。page 模式時自帶選單
 *   results —— 只有結果清單。篩選改變時換這一塊，篩選欄留在原地
 *   form    —— 新增/編輯表單，帶 id 就是編輯
 *   detail  —— 單篇明細
 *   page    —— 明細 + 選單，整頁換頁用
 *
 * standalone（要不要自帶選單）看的是 $method 而不是 $mode ——
 * components 模式回一份含選單的整頁，會在元件裡面長出第二個頁首。
 */
class NoteController extends Controller
{
    use CanRenderCallSafely;

    public function index()
    {
        return view('pages.note.index');
    }

    public function view(Note $note)
    {
        Gate::authorize('view', $note);

        return view('pages.note.view', ['note' => $note->load('tags', 'notebook')]);
    }

    /**
     * render-blade 進入點。
     *
     * /render-blade 路由本身是公開的（訪客頁面的 notify 也走它），
     * 所以授權一定要在這裡做，不能假設外面有 auth middleware。
     */
    public function renderCallSafely(array $params = [], string $method = 'components'): View
    {
        abort_unless(auth()->check(), 403);

        $mode = $params['mode'] ?? 'form';
        $id = (int) ($params['id'] ?? 0);

        // 篩選只換結果那一塊：不動篩選欄，使用者打字時焦點不會掉，
        // 也不會讓列表在自己裡面再長一份自己
        if ($mode === 'results') {
            $this->bridgeFilters($params);

            return view('partials.note.results');
        }

        if ($mode === 'list') {
            $this->bridgeFilters($params);

            // standalone 要看 method，不能寫死：components 模式自帶選單的話，
            // 會在元件裡面塞進一整頁（含選單列）。這是實測撞到的
            return view('partials.note.list', ['standalone' => $method === 'page']);
        }

        $note = null;

        if ($id > 0) {
            // findOrFail 後再過 policy：找不到是 404、不是你的是 403。
            // 兩者不同碼會讓人可以用時間差列舉 id，但這個系統的 id 本來就
            // 不是機密（是自己的筆記），可讀性優先。
            $note = Note::with('tags')->findOrFail($id);
            Gate::authorize(in_array($mode, ['detail', 'page'], true) ? 'view' : 'update', $note);
        }

        if (in_array($mode, ['detail', 'page'], true)) {
            abort_unless($note !== null, 404);

            return view(
                $mode === 'page' ? 'partials.note.page' : 'partials.note.detail',
                ['note' => $note, 'standalone' => $mode === 'page']
            );
        }

        return view('partials.note.form', [
            'note' => $note,
            'notebooks' => Notebook::where('user_id', auth()->id())->orderBy('name')->get(),
        ]);
    }

    public function create(NoteRequest $request)
    {
        $note = new Note($request->safe()->except('tags'));
        $note->user_id = $request->user()->id;
        $note->save();

        $this->syncTags($note, $request->input('tags', []));

        toast(__('note.created', ['title' => $note->title]), fn ($t) => $t->success());

        return redirect()->route('note.index');
    }

    public function update(Note $note, NoteRequest $request)
    {
        // FormRequest 已經擋過一次，這裡是第二道
        Gate::authorize('update', $note);

        $note->fill($request->safe()->except('tags'));
        $note->save();

        $this->syncTags($note, $request->input('tags', []));

        toast(__('note.updated', ['title' => $note->title]), fn ($t) => $t->success());

        return redirect()->route('note.index');
    }

    /** 封存 / 取消封存。狀態切換不走 update，因為它不該被表單欄位決定 */
    public function archive(Note $note, Request $request)
    {
        Gate::authorize('update', $note);

        $note->archived_at = $note->isArchived() ? null : now();
        $note->save();

        toast(
            __($note->isArchived() ? 'note.archived' : 'note.unarchived', ['title' => $note->title]),
            fn ($t) => $t->success()
        );

        return redirect()->route('note.index');
    }

    public function delete(Note $note, Request $request)
    {
        Gate::authorize('delete', $note);

        $title = $note->title;

        // pivot_note_tag 靠外鍵 cascade 清掉；孤兒標籤留著，使用者下次還會用
        $note->delete();

        toast(__('note.deleted', ['title' => $title]), fn ($t) => $t->success());

        return redirect()->route('note.index');
    }

    /* ------------------------------------------------------------------ */

    /**
     * 把 render-blade 的 params 搬進 query string。
     *
     * NoteViewComposer 對兩條路徑（正常導頁、render-blade）只認一種來源，
     * 而正常導頁只有 query string 可用 —— 所以是 render-blade 這邊配合。
     * 沒有這一段，選單換頁進來的列表永遠是「沒有篩選」的狀態，
     * 而且 paginator 產生的分頁連結也不會帶條件。
     *
     * params 是不可信輸入，只挑三個鍵、逐一轉型。
     */
    protected function bridgeFilters(array $params): void
    {
        $request = request();

        // 空值不進 query：分頁連結會帶著 query 走，加了空的就是 ?keyword=&notebook=0&page=2
        $request->query->add(array_filter([
            'keyword' => (string) ($params['keyword'] ?? ''),
            'notebook' => (int) ($params['notebook'] ?? 0),
            'archived' => (int) ($params['archived'] ?? 0),
        ], fn ($value) => $value !== '' && $value !== 0));
    }

    /**
     * 標籤名稱 → id，缺的就建。
     *
     * 為什麼不用 firstOrCreate(['user_id' => …, 'name' => …])：
     *   那組陣列會走 mass assignment，而 user_id 不在 $fillable 裡（它是
     *   擁有權，不該被表單決定），於是**被安靜地丟掉**，insert 只帶 name，
     *   撞上 not null 就是 SQLSTATE 23502。查詢條件與寫入欄位是兩回事，
     *   所以這裡分開寫：條件用 where，擁有權用指派。
     *
     * 併發下兩個請求可能同時發現「標籤不存在」然後都去 insert，
     * 其中一個會撞 unique(user_id, name)。撞到代表對方剛建好，重讀即可。
     *
     * @param  array<int, string>  $names
     */
    protected function syncTags(Note $note, array $names): void
    {
        if ($names === []) {
            $note->tags()->sync([]);

            return;
        }

        $ids = DB::transaction(function () use ($note, $names) {
            return collect($names)->map(fn (string $name) => $this->tagId($note->user_id, $name))
                ->filter()
                ->all();
        });

        $note->tags()->sync($ids);
    }

    /** 取得或建立某個使用者的標籤，回傳 id */
    protected function tagId(int $userId, string $name): ?int
    {
        $existing = NoteTag::where('user_id', $userId)->where('name', $name)->value('id');

        if ($existing !== null) {
            return $existing;
        }

        $tag = new NoteTag(['name' => $name]);
        // 擁有權一律用指派，跟 create()/update() 對 note 的作法一致
        $tag->user_id = $userId;

        try {
            $tag->save();
        } catch (UniqueConstraintViolationException $e) {
            // 別的請求在這兩行之間搶先建好了
            return NoteTag::where('user_id', $userId)->where('name', $name)->value('id');
        }

        return $tag->id;
    }
}
