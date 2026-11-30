<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileRequest;
use App\Traits\CanRenderCallSafely;
use App\Traits\ClaimsUploadedFiles;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ProfileController extends Controller
{
    // 讓選單可以用 render-blade 換到這一頁
    use CanRenderCallSafely;

    // FileDrop 上傳完的檔案要換成 users.avatar 管的路徑
    use ClaimsUploadedFiles;

    public function show()
    {
        return view('pages.profile');
    }

    /**
     * render-blade 的進入點。目前只支援 page 模式（整頁 body）。
     *
     * 不吃 params 的 id —— 個人資料永遠是「當前登入者自己的」，
     * 讓前端指定 id 等於開一個越權讀取的口。
     */
    public function renderCallSafely(array $params = [], string $method = 'components'): View
    {
        // /render-blade 這條路由本身是公開的（訪客頁面的 notify 要用），
        // 所以授權必須由 controller 自己負責，不能假設外面有 auth middleware
        abort_unless(auth()->check(), 403);

        abort_unless(($params['mode'] ?? 'page') === 'page', 404);

        return view('partials.profile.page', ['standalone' => true]);
    }

    public function update(ProfileRequest $request)
    {
        $user = $request->user();

        $user->name = $request->validated('name');

        if ($request->boolean('remove_avatar')) {
            $this->deleteAvatar($user->avatar);
            $user->avatar = null;
        }

        // FileDrop 上傳完成後送來的檔案 id
        if ($request->filled('avatar_file')) {
            $this->deleteAvatar($user->avatar);
            $user->avatar = $this->claimUploadedAvatar($request);
        }

        if ($request->hasFile('avatar')) {
            // 舊檔先刪，不然換過幾次就在 disk 上留一堆孤兒檔
            $this->deleteAvatar($user->avatar);

            // store() 會產隨機檔名，避免使用者控制路徑
            $path = $request->file('avatar')->store('avatars', 'public');

            // 磁碟不可寫時 store() 會回 false 而不是丟例外（config 的 throw 開了才會丟）。
            // 沒有這道檢查的話會靜默存進 null，畫面上看起來像「什麼都沒發生」。
            if ($path === false) {
                throw new RuntimeException(
                    'Failed to write avatar to the public disk: '.Storage::disk('public')->path('avatars')
                );
            }

            $user->avatar = $path;
        }

        $user->save();

        toast(__('profile.saved'), fn ($t) => $t->success());

        return redirect()->route('profile.show');
    }

    /**
     * 接收 FileDrop 上傳好的檔案，搬進 avatars/ 並讓 File 記錄退場。
     *
     * 為什麼不直接引用 File 的 path：頭像是使用者記錄的一部分，
     * 生命週期跟著 user 走；留一筆獨立的 File 會讓「誰負責刪它」變得模糊。
     */
    /** FileDrop 送來的 file id 換成 avatars/ 底下的路徑 */
    protected function claimUploadedAvatar(ProfileRequest $request): string
    {
        return $this->claimUploadedFile(
            (int) $request->validated('avatar_file'),
            'avatars',
            $request->user()->id,
            'image/',
        );
    }

    protected function deleteAvatar(?string $path): void
    {
        if ($path && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }
}
