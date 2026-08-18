<?php

/**
 * 驗證 FileDropBuilder 的輸出與 token 機制。
 *
 *   docker exec filament-test-case php scripts/filedrop-check.php
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\FileDrop\FileDropBuilder;

$config = FileDropBuilder::make('attachments', function (FileDropBuilder $d) {
    $d->multiple(5)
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

echo "== 設定 ==\n";
foreach (['id', 'layout', 'behavior', 'maxFiles', 'maxSize', 'chunkSize', 'guard'] as $key) {
    printf("  %-12s %s\n", $key, json_encode($config[$key]));
}

echo "  accept       ", json_encode($config['accept']), "\n";
echo "  thumbnail    ", json_encode($config['thumbnail']), "\n";
echo "  endpoints    ", count($config['endpoints']), " 個\n";
echo "  lang keys    ", implode(', ', array_keys($config['lang'])), "\n";

echo "\n== bytes() ==\n";
foreach (['20MB', '512KB', '1.5GB', 1048576, 'nonsense'] as $input) {
    printf("  %-10s => %d\n", is_int($input) ? $input : $input, FileDropBuilder::bytes($input));
}

echo "\n== JSON 序列化 ==\n";
$json = json_encode($config, JSON_UNESCAPED_UNICODE);
echo '  ', $json === false ? '失敗：'.json_last_error_msg() : strlen($json).' bytes，OK', "\n";
