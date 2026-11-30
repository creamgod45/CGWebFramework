<?php

namespace App\Traits;

use App\Models\File as FileModel;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * 認領 FileDrop 上傳完成的檔案。
 *
 * FileDrop 走 /file-drop/complete 建立 file 資料列，表單只送回一個 id。
 * 這裡把 id 換成「由該模組自己管理的路徑」，然後刪掉 file 記錄 ——
 * 之後檔案的生命週期改由使用它的欄位負責（users.avatar / customer.avatar），
 * 不會同時存在兩個擁有者。
 *
 * ProfileController 與 CustomerController 共用，差別只有目標目錄。
 */
trait ClaimsUploadedFiles
{
    /**
     * @param  int  $fileId  前端送來的 file id（已驗證為整數，但擁有者仍不可信）
     * @param  string  $directory  public disk 下的目標目錄，例如 avatars
     * @param  int  $ownerId  必須與 file.user_id 相符
     * @param  string  $mimePrefix  非空字串時檢查 mime 前綴，例如 image/
     * @return string 相對於 public disk 的新路徑
     */
    protected function claimUploadedFile(
        int $fileId,
        string $directory,
        int $ownerId,
        string $mimePrefix = ''
    ): string {
        $file = FileModel::findOrFail($fileId);

        // 前端送的 id 不可信：必須是自己上傳的
        abort_unless($file->user_id === $ownerId, 403);

        if ($mimePrefix !== '') {
            abort_unless(str_starts_with((string) $file->mime_type, $mimePrefix), 422);
        }

        $disk = Storage::disk('public');
        $directory = trim($directory, '/');
        $target = $directory.'/'.basename($file->path);

        // 不用 $disk->move()：Flysystem 在目標目錄不存在時會建立並 chmod，
        // 9p 掛載上會丟 UnableToSetVisibility。原生 mkdir + rename 不碰權限。
        $path = $disk->path($directory);

        if (! is_dir($path) && ! @mkdir($path, 0775, true) && ! is_dir($path)) {
            throw new RuntimeException('cannot create directory: '.$path);
        }

        if (! rename($disk->path($file->path), $disk->path($target))) {
            throw new RuntimeException('cannot move uploaded file into place: '.$file->path);
        }

        // 檔案已改由呼叫端的欄位管理，File 記錄不再需要
        $file->delete();

        return $target;
    }
}
