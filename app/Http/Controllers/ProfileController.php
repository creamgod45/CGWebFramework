<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileRequest;
use Illuminate\Support\Facades\Storage;

class ProfileController extends Controller
{
    public function show()
    {
        return view('pages.profile');
    }

    public function update(ProfileRequest $request)
    {
        $user = $request->user();

        $user->name = $request->validated('name');

        if ($request->boolean('remove_avatar')) {
            $this->deleteAvatar($user->avatar);
            $user->avatar = null;
        }

        if ($request->hasFile('avatar')) {
            // 舊檔先刪，不然換過幾次就在 disk 上留一堆孤兒檔
            $this->deleteAvatar($user->avatar);

            // store() 會產隨機檔名，避免使用者控制路徑
            $user->avatar = $request->file('avatar')->store('avatars', 'public');
        }

        $user->save();

        toast(__('profile.saved'), fn ($t) => $t->success());

        return redirect()->route('profile.show');
    }

    protected function deleteAvatar(?string $path): void
    {
        if ($path && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }
}
