<?php

namespace App\Http\Controllers;

use App\Http\Requests\FileRequest;
use App\Models\File;
use App\Traits\CanRenderCallSafely;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/**
 * 檔案模組。結構刻意與 CustomerController 一致：
 * 同一個 renderCallSafely 依 mode 回不同片段，前端事件也一一對應。
 *
 * 差別在「建立」—— 檔案不是靠表單送出建立的，而是 FileDrop 的
 * /file-drop/complete 直接寫入資料列。所以這裡沒有 create 動作，
 * 只有 view / update（改顯示名稱）/ delete。
 */
class UploadController extends Controller
{
    use CanRenderCallSafely;

    public function index()
    {
        return view('pages.file.index');
    }

    /**
     * render-blade 的進入點。
     *
     *   mode=list    列表整頁（含選單）
     *   mode=page    明細整頁（含選單）
     *   mode=detail  只有明細區塊
     *   mode=form    編輯表單（預設）
     */
    public function renderCallSafely(array $params = [], string $method = 'components'): View
    {
        // /render-blade 這條路由本身是公開的（訪客頁面的 notify 要用），
        // 所以授權必須由 controller 自己負責，不能假設外面有 auth middleware
        abort_unless(auth()->check(), 403);

        $mode = $params['mode'] ?? 'form';

        if ($mode === 'list') {
            return view('partials.file.list', ['standalone' => true]);
        }

        $id = (int) ($params['id'] ?? 0);
        $readOnly = in_array($mode, ['detail', 'page'], true);
        $file = null;

        if ($id > 0) {
            $file = File::findOrFail($id);

            // 檢視只要 view，編輯才要 update
            Gate::authorize($readOnly ? 'view' : 'update', $file);
        }

        if ($readOnly) {
            abort_unless($file !== null, 404);

            return view(
                $mode === 'page' ? 'partials.file.page' : 'partials.file.detail',
                ['file' => $file, 'standalone' => $mode === 'page']
            );
        }

        return view('partials.file.form', ['file' => $file]);
    }

    public function view(File $file)
    {
        Gate::authorize('view', $file);

        return view('pages.file.view', ['file' => $file]);
    }

    /** 只改顯示名稱；實際存檔名是隨機字串，不開放編輯 */
    public function update(File $file, FileRequest $request)
    {
        Gate::authorize('update', $file);

        $file->original_name = $request->validated('original_name');
        $file->save();

        toast(__('file.updated', ['name' => $file->original_name]), fn ($t) => $t->success());

        return redirect()->route('file.index');
    }

    public function delete(File $file, Request $request)
    {
        Gate::authorize('delete', $file);

        $name = $file->original_name;

        // 先刪磁碟再刪資料列：反過來的話失敗會留下查不到的孤兒檔
        Storage::disk($file->disk)->delete($file->path);
        $file->delete();

        toast(__('file.deleted', ['name' => $name]), fn ($t) => $t->success());

        return redirect()->route('file.index');
    }
}
