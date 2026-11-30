<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * 清掉沒完成的上傳暫存檔。
 *
 * 中斷、瀏覽器關掉、網路斷線都會留下 .part。abort 端點只在
 * 前端有機會呼叫時才清得掉，所以需要這個兜底。
 */
class FileDropPruneCommand extends Command
{
    protected $signature = 'filedrop:prune {--minutes= : 保留幾分鐘，預設讀 config}';

    protected $description = 'Remove stale FileDrop chunk files';

    public function handle(): int
    {
        $minutes = (int) ($this->option('minutes') ?: config('filedrop.prune_after', 180));
        $disk = Storage::disk('public');
        $dir = 'filedrop/tmp';

        if (! $disk->exists($dir)) {
            $this->components->info('沒有暫存目錄，不需要清理。');

            return self::SUCCESS;
        }

        $cutoff = now()->subMinutes($minutes)->getTimestamp();
        $removed = 0;
        $bytes = 0;

        foreach ($disk->files($dir) as $path) {
            if (! str_ends_with($path, '.part')) {
                continue;
            }

            // 用最後寫入時間判斷，不是建立時間 ——
            // 大檔案可能傳很久，但只要還在寫就不該被清掉
            if ($disk->lastModified($path) > $cutoff) {
                continue;
            }

            $bytes += $disk->size($path);
            $disk->delete($path);
            $removed++;
        }

        $this->components->info("清掉 {$removed} 個暫存檔，釋放 ".$this->human($bytes).'。');

        return self::SUCCESS;
    }

    protected function human(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $unit = 0;

        while ($bytes >= 1024 && $unit < count($units) - 1) {
            $bytes /= 1024;
            $unit++;
        }

        return round($bytes, 1).' '.$units[$unit];
    }
}
