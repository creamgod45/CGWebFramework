<?php

/*
 * 原 scripts/filedrop-check.php、filedrop-tag-check.php、filedrop-dirs-check.php。
 */

use App\Enums\FileDropLayout;
use App\Support\FileDrop\FileDropBuilder;
use App\Traits\HandlesFileDropUploads;
use Illuminate\Support\Facades\Storage;

it('serialises every builder option into the frontend config', function () {
    $config = FileDropBuilder::make('attachments', function (FileDropBuilder $drop) {
        $drop->multiple(5)
            ->layout('grid')
            ->manual()
            ->accept('image/*', '.pdf')
            ->maxSize('20MB')
            ->chunk('2MB')
            ->thumbnail(240, 240, 'contain')
            ->animate(false)
            ->retry(times: 2, backoff: 800)
            ->guard('pending')
            ->on('complete', 'console.log("done", detail)');
    })->toArray();

    expect($config['id'])->toStartWith('fd-')
        ->and($config)->toMatchArray([
            'layout' => 'grid',
            'behavior' => 'manual',
            'maxFiles' => 5,
            'maxSize' => 20971520,
            'chunkSize' => 2097152,
            'guard' => 'pending',
            'accept' => ['image/*', '.pdf'],
            'thumbnail' => ['width' => 240, 'height' => 240, 'fit' => 'contain'],
        ])
        ->and($config['endpoints'])->toHaveCount(6)
        ->and(array_keys($config['lang']))->toContain('drop', 'browse', 'upload', 'cancel', 'retry', 'remove', 'guard')
        ->and(json_encode($config, JSON_UNESCAPED_UNICODE))->not->toBeFalse();
});

it('parses human readable sizes into bytes', function (string|int $input, int $bytes) {
    expect(FileDropBuilder::bytes($input))->toBe($bytes);
})->with([
    ['20MB', 20971520],
    ['512KB', 524288],
    ['1.5GB', 1610612736],
    [1048576, 1048576],
    ['nonsense', 0],
]);

it('turns rename off by default only for the tag layout', function (Closure $configure, string $layout, bool $rename) {
    $settings = FileDropBuilder::make('files', $configure)->toArray();

    expect($settings['layout'])->toBe($layout)
        ->and($settings['rename'])->toBe($rename)
        ->and($settings['dropzone'])->toBeTrue();
})->with([
    'tag（未指定 rename）' => [fn ($d) => $d->layout(FileDropLayout::TAG), 'tag', false],
    'tag + rename(true)' => [fn ($d) => $d->layout(FileDropLayout::TAG)->rename(true), 'tag', true],
    'tag + withoutRename' => [fn ($d) => $d->layout(FileDropLayout::TAG)->withoutRename(), 'tag', false],
    'grid（未指定）' => [fn ($d) => $d->layout('grid'), 'grid', true],
    'grid + withoutRename' => [fn ($d) => $d->layout('grid')->withoutRename(), 'grid', false],
]);

it('creates upload directories idempotently and appends chunks in order', function () {
    Storage::fake('public');

    $probe = new class
    {
        use HandlesFileDropUploads;

        public function ensure(): void
        {
            // 9p 掛載上 setVisibility 會丟 UnableToSetVisibility；重複呼叫也必須安全
            $this->ensureDirectory($this->fileDropTempDir());
            $this->ensureDirectory($this->fileDropTargetDir());
            $this->ensureDirectory($this->fileDropTempDir());
        }

        public function directories(): array
        {
            return [
                Storage::disk($this->fileDropDisk())->path($this->fileDropTempDir()),
                Storage::disk($this->fileDropDisk())->path($this->fileDropTargetDir()),
            ];
        }

        public function append(array $pieces): string
        {
            $path = Storage::disk($this->fileDropDisk())->path($this->fileDropTempDir().'/probe.part');

            foreach ($pieces as $piece) {
                $source = tempnam(sys_get_temp_dir(), 'fd');
                file_put_contents($source, $piece);
                $this->appendChunk($path, $source);
                unlink($source);
            }

            return file_get_contents($path);
        }
    };

    $probe->ensure();

    foreach ($probe->directories() as $directory) {
        expect(is_dir($directory))->toBeTrue();
    }

    expect($probe->append(['abc', 'def', 'ghi']))->toBe('abcdefghi');
});
