<?php

/**
 * 驗證 ensureDirectory() 在 9p 掛載上不會丟 UnableToSetVisibility。
 *
 *   docker exec filament-test-case php scripts/filedrop-dirs-check.php
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Traits\HandlesFileDropUploads;
use Illuminate\Support\Facades\Storage;

$probe = new class
{
    use HandlesFileDropUploads;

    public function run(): void
    {
        $this->ensureDirectory($this->fileDropTempDir());
        $this->ensureDirectory($this->fileDropTargetDir());

        // 再跑一次確認冪等
        $this->ensureDirectory($this->fileDropTempDir());
    }

    public function paths(): array
    {
        return [
            Storage::disk($this->fileDropDisk())->path($this->fileDropTempDir()),
            Storage::disk($this->fileDropDisk())->path($this->fileDropTargetDir()),
        ];
    }

    /** 直接測附加寫入，這是分塊上傳的核心 */
    public function appendProbe(): string
    {
        $path = Storage::disk($this->fileDropDisk())->path($this->fileDropTempDir().'/probe.part');

        @unlink($path);

        foreach (['abc', 'def', 'ghi'] as $piece) {
            $source = tempnam(sys_get_temp_dir(), 'fd');
            file_put_contents($source, $piece);
            $this->appendChunk($path, $source);
            unlink($source);
        }

        $content = file_get_contents($path);
        @unlink($path);

        return $content;
    }
};

try {
    $probe->run();
    echo "ensureDirectory  OK（含重複呼叫）\n";
} catch (Throwable $e) {
    echo 'ensureDirectory  失敗：', $e->getMessage(), "\n";
    exit(1);
}

foreach ($probe->paths() as $path) {
    printf("  %-60s %s\n", $path, is_dir($path) ? '存在' : '不存在');
}

try {
    $content = $probe->appendProbe();
    echo "appendChunk      ", $content === 'abcdefghi' ? "OK（abc+def+ghi = {$content}）" : "順序錯誤：{$content}", "\n";
} catch (Throwable $e) {
    echo 'appendChunk      失敗：', $e->getMessage(), "\n";
    exit(1);
}
