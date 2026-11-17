<?php

namespace App\Traits;

use App\Models\File as FileModel;
use App\Support\FileDrop\FileDropToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * 分塊上傳的伺服器端。
 *
 * 核心是「不要把整個檔案讀進記憶體」：
 *   - 每個分塊以 stream 開啟，用 fopen('ab') 附加到暫存檔尾端
 *   - 附加前用 filesize() 對照前端宣告的 offset，錯位就拒收
 *   - 合併階段只是把暫存檔 rename 到最終位置，不做複製
 *
 * 因為是附加寫入，PHP 的 memory_limit 與 upload_max_filesize 只需要
 * 容得下「一個分塊」，跟總檔案大小無關。
 */
trait HandlesFileDropUploads
{
    /** 暫存目錄，相對於 filedrop disk */
    protected function fileDropTempDir(): string
    {
        return 'filedrop/tmp';
    }

    protected function fileDropTargetDir(): string
    {
        return 'filedrop/files';
    }

    protected function fileDropDisk(): string
    {
        return 'public';
    }

    /* -------------------------------------------------------------- */

    /**
     * 開一次上傳。回傳 uploadId 與票，之後每個分塊都要帶。
     * 檔名 / 大小 / MIME 在這裡就記進票裡，chunk 階段不再信任前端。
     */
    public function fileDropInit(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'size' => ['required', 'integer', 'min:0', 'max:'.$this->fileDropMaxBytes()],
            'mime' => ['nullable', 'string', 'max:191'],
        ]);

        [$uploadId, $token] = FileDropToken::issue([
            'name' => $validated['name'],
            'size' => (int) $validated['size'],
            'mime' => $validated['mime'] ?? 'application/octet-stream',
            'user_id' => $request->user()?->id,
        ]);

        $this->ensureDirectory($this->fileDropTempDir());

        return response()->json([
            'uploadId' => $uploadId,
            'token' => $token,
            'offset' => 0,
        ]);
    }

    /**
     * 收一個分塊。
     *
     * offset 必須等於暫存檔目前的長度 —— 這同時擋掉三件事：
     * 亂序、重放、以及前端算錯位置導致檔案損毀。
     */
    public function fileDropChunk(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'uploadId' => ['required', 'string', 'uuid'],
            'token' => ['required', 'string'],
            'offset' => ['required', 'integer', 'min:0'],
            'chunk' => ['required', 'file'],
        ]);

        $ticket = FileDropToken::verify($validated['uploadId'], $validated['token']);

        abort_if($ticket === null, 403, 'invalid upload ticket');

        $path = $this->fileDropTempPath($validated['uploadId']);
        $current = is_file($path) ? filesize($path) : 0;

        if ((int) $validated['offset'] !== $current) {
            // 回傳實際位置，前端據此續傳而不是整份重來
            return response()->json([
                'message' => 'offset mismatch',
                'offset' => $current,
            ], 409);
        }

        $chunk = $validated['chunk'];

        if ($current + $chunk->getSize() > $ticket['meta']['size']) {
            abort(422, 'chunk exceeds declared size');
        }

        $this->fileDropEnter();

        try {
            $this->appendChunk($path, $chunk->getRealPath());

            $received = filesize($path);
        } finally {
            // 例外時也要減回去，否則計數器永久偏高
            $this->fileDropLeave();
        }

        // filesize() 讀不到時回 false；不能讓 false 被當成 0 寫進進度
        if ($received === false) {
            throw new RuntimeException('cannot read uploaded chunk size: '.$path);
        }

        FileDropToken::advance($validated['uploadId'], $received);

        return response()->json([
            'offset' => $received,
            'done' => $received >= $ticket['meta']['size'],
            // 順手回報，前端就不必為了下一塊再問一次 status
            'inflight' => $this->fileDropInflight(),
            'busy' => $this->fileDropInflight() >= $this->fileDropCapacity(),
        ]);
    }

    /**
     * 建目錄，但不碰權限。
     *
     * 不能用 Storage::makeDirectory()：Flysystem 的 LocalFilesystemAdapter
     * 建完目錄一定會 chmod 成 PortableVisibilityConverter 的預設值（0755），
     * 而且**不看** disk config 的 visibility 設定 —— 所以在 Windows / WSL 的
     * 9p 掛載上必定丟 UnableToSetVisibility。
     *
     * 原生 mkdir 的 mode 是建立時套用（還會被 umask 遮罩），不是事後 chmod，
     * 在不支援權限的檔案系統上會被忽略而不是報錯。
     */
    protected function ensureDirectory(string $relative): void
    {
        $path = Storage::disk($this->fileDropDisk())->path($relative);

        if (is_dir($path)) {
            return;
        }

        // 併發時可能有另一個請求剛好建好了，所以成功與否都要再確認一次
        if (! @mkdir($path, 0775, true) && ! is_dir($path)) {
            throw new RuntimeException('cannot create directory: '.$path);
        }
    }

    /**
     * 把兩個檔案接起來。來源用 stream 讀、目標用附加模式寫，
     * 全程只有 8KB 在記憶體裡。
     */
    protected function appendChunk(string $target, string $source): void
    {
        $in = fopen($source, 'rb');

        if ($in === false) {
            throw new RuntimeException('cannot read chunk');
        }

        // 'ab' = append binary，寫入指標一律在檔尾，不必自己 fseek
        $out = fopen($target, 'ab');

        if ($out === false) {
            fclose($in);
            throw new RuntimeException('cannot open temp file: '.$target);
        }

        try {
            // LOCK_EX 擋掉同一個 uploadId 被並行寫入
            flock($out, LOCK_EX);
            stream_copy_to_stream($in, $out);
            fflush($out);
            flock($out, LOCK_UN);
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    /** 合併完成：暫存檔改名到最終位置並建立資料列 */
    public function fileDropComplete(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'uploadId' => ['required', 'string', 'uuid'],
            'token' => ['required', 'string'],
            // 顯示名稱可由使用者改，實際存檔名仍是隨機的
            'displayName' => ['nullable', 'string', 'max:255'],
        ]);

        $ticket = FileDropToken::verify($validated['uploadId'], $validated['token']);

        abort_if($ticket === null, 403, 'invalid upload ticket');

        $temp = $this->fileDropTempPath($validated['uploadId']);

        abort_unless(is_file($temp), 404, 'upload not found');

        $size = filesize($temp);

        if ($size !== (int) $ticket['meta']['size']) {
            abort(422, 'size mismatch: expected '.$ticket['meta']['size'].', got '.$size);
        }

        $original = $ticket['meta']['name'];
        $extension = Str::lower(pathinfo($original, PATHINFO_EXTENSION));
        $stored = Str::random(40).($extension ? '.'.$extension : '');

        $disk = Storage::disk($this->fileDropDisk());
        $this->ensureDirectory($this->fileDropTargetDir());

        $relative = $this->fileDropTargetDir().'/'.$stored;

        // rename 是同一個檔案系統上的 metadata 操作，不會複製內容
        if (! rename($temp, $disk->path($relative))) {
            throw new RuntimeException('cannot move upload into place');
        }

        FileDropToken::revoke($validated['uploadId']);

        $model = $this->fileDropPersist([
            'disk' => $this->fileDropDisk(),
            'path' => $relative,
            'filename' => $stored,
            'store_name' => $stored,
            'original_name' => $validated['displayName'] ?: $original,
            'extension' => $extension,
            'size' => (string) $size,
            'mime_type' => $ticket['meta']['mime'],
            'user_id' => $ticket['meta']['user_id'] ?? $request->user()?->id,
        ]);

        return response()->json([
            'id' => $model->id,
            'name' => $model->original_name,
            'size' => (int) $model->size,
            'mime' => $model->mime_type,
            'url' => $disk->url($relative),
        ]);
    }

    /** 中斷：刪暫存檔並撤票 */
    public function fileDropAbort(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'uploadId' => ['required', 'string', 'uuid'],
            'token' => ['required', 'string'],
        ]);

        if (FileDropToken::verify($validated['uploadId'], $validated['token']) !== null) {
            $temp = $this->fileDropTempPath($validated['uploadId']);

            if (is_file($temp)) {
                @unlink($temp);
            }

            FileDropToken::revoke($validated['uploadId']);
        }

        return response()->json(['ok' => true]);
    }

    /** 刪除已列管的檔案 */
    public function fileDropRemove(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id' => ['required', 'integer'],
        ]);

        $file = FileModel::findOrFail((int) $validated['id']);

        // 只能刪自己的
        abort_unless($file->user_id === $request->user()?->id, 403);

        Storage::disk($file->disk)->delete($file->path);
        $file->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * 伺服器忙碌狀態。
     *
     * 刻意不查系統負載（sys_getloadavg / nproc）——
     * 那需要 shell_exec、在容器裡量到的是宿主機、而且跟「這個應用忙不忙」
     * 相關性很低。真正有意義的訊號是**現在有幾個分塊請求正在處理**：
     * 那直接對應到 PHP-FPM 的 worker 佔用。
     *
     * 而且「能回應這個請求」本身就是最強的健康訊號 —— worker 全滿的話
     * 這個端點根本不會被排到，前端量到的 RTT 自然會拉長。
     */
    public function fileDropStatus(): JsonResponse
    {
        $inflight = $this->fileDropInflight();
        $capacity = $this->fileDropCapacity();
        $busy = $inflight >= $capacity;

        return response()->json([
            'ok' => true,
            'inflight' => $inflight,
            'capacity' => $capacity,
            'busy' => $busy,
            // 建議前端等多久再送下一塊
            'retryAfter' => $busy ? 1500 : 0,
        ]);
    }

    /** 目前正在處理的分塊數。用 cache 的原子遞增，跨 worker 有效 */
    protected function fileDropInflight(): int
    {
        return max(0, (int) Cache::get($this->fileDropInflightKey(), 0));
    }

    /**
     * 同時允許幾個分塊在處理。
     * 預設保守：PHP-FPM 的 pm.max_children 通常遠大於這個數，
     * 留餘裕給一般頁面請求，別讓上傳把 worker 吃光。
     */
    protected function fileDropCapacity(): int
    {
        return (int) config('filedrop.capacity', 8);
    }

    protected function fileDropInflightKey(): string
    {
        return 'cg_filedrop_inflight';
    }

    /**
     * 進出計數。一定要用 try/finally 包住實際工作，
     * 例外時沒減回去的話計數器會永久偏高，最後所有人都被判定為忙碌。
     */
    protected function fileDropEnter(): void
    {
        Cache::add($this->fileDropInflightKey(), 0, now()->addMinutes(10));
        Cache::increment($this->fileDropInflightKey());
    }

    protected function fileDropLeave(): void
    {
        if ($this->fileDropInflight() > 0) {
            Cache::decrement($this->fileDropInflightKey());
        }
    }

    /** 覆寫這個就能改成寫進別的模型 */
    protected function fileDropPersist(array $attributes): FileModel
    {
        $file = new FileModel;

        $file->forceFill($attributes + [
            'type' => $this->fileDropType($attributes['mime_type'] ?? ''),
        ])->save();

        return $file;
    }

    /** 對應 file 資料表的 type enum */
    protected function fileDropType(string $mime): string
    {
        return match (true) {
            str_starts_with($mime, 'image/') => 'image',
            str_starts_with($mime, 'video/') => 'video',
            str_starts_with($mime, 'audio/') => 'audio',
            str_contains($mime, 'pdf'), str_contains($mime, 'word'),
            str_contains($mime, 'excel'), str_contains($mime, 'text') => 'document',
            str_contains($mime, 'zip'), str_contains($mime, 'tar'),
            str_contains($mime, 'rar'), str_contains($mime, '7z') => 'archive',
            default => 'other',
        };
    }

    protected function fileDropTempPath(string $uploadId): string
    {
        return Storage::disk($this->fileDropDisk())
            ->path($this->fileDropTempDir().'/'.$uploadId.'.part');
    }

    protected function fileDropMaxBytes(): int
    {
        return 2147483648; // 2GB，實際限制由前端設定與 nginx / php.ini 決定
    }
}
