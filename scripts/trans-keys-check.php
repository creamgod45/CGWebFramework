<?php

/**
 * 檢查 JS 用到的 window.__() key 是否都有匯出，以及是否都有翻譯。
 *
 *   docker exec filament-test-case php scripts/trans-keys-check.php
 *
 * 漏匯出的症狀是畫面直接顯示 key 字串（例如 "file.delete"），
 * 很容易被當成沒套 CSS 而忽略，所以用腳本掃比用眼睛看可靠。
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\TranslationExporter;

$base = dirname(__DIR__);

// 1. 掃 JS 裡所有 window.__('...') 的 key
$keys = [];

$files = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($base.'/resources/js')
);

foreach ($files as $file) {
    if ($file->getExtension() !== 'js') {
        continue;
    }

    preg_match_all(
        "/window\.__\(\s*['\"]([^'\"]+)['\"]/",
        file_get_contents($file->getPathname()),
        $matches
    );

    foreach ($matches[1] as $key) {
        $keys[$key][] = str_replace($base.DIRECTORY_SEPARATOR, '', $file->getPathname());
    }
}

ksort($keys);

// 2. 對照 layout 實際匯出的群組
preg_match(
    "/partials\.translations',\s*\['groups'\s*=>\s*\[([^\]]+)\]/",
    file_get_contents($base.'/resources/views/layouts/base-ui-layout.blade.php'),
    $m
);

$exported = array_map(
    fn ($g) => trim($g, " '\""),
    explode(',', $m[1] ?? '')
);

echo '匯出群組：', implode(', ', $exported), PHP_EOL, PHP_EOL;

$exporter = app(TranslationExporter::class);
$lines = $exporter->export('zh_TW', $exported);

$missing = 0;

foreach ($keys as $key => $sources) {
    $group = explode('.', $key)[0];
    $inExported = in_array($group, $exported, true);

    // 從匯出的資料裡實際找一次，才知道 key 本身存不存在
    $value = $lines;
    foreach (explode('.', $key) as $part) {
        $value = is_array($value) && array_key_exists($part, $value) ? $value[$part] : null;
    }

    $status = match (true) {
        // window.__('view.notify.actions.' + key) 這種動態串接，
        // 正則只抓得到前綴，不是真的缺 key
        str_ends_with($key, '.') => '動態前綴',
        ! $inExported => '群組未匯出',
        $value === null => 'key 不存在',
        default => 'OK',
    };

    if (! in_array($status, ['OK', '動態前綴'], true)) {
        $missing++;
    }

    printf("  %-12s %-38s %s\n", $status, $key, $status === 'OK' ? '' : implode(', ', array_unique($sources)));
}

echo PHP_EOL, $missing === 0
    ? '掃到 '.count($keys)." 個 key，沒有漏匯出或缺翻譯。\n"
    : "有 {$missing} 個 key 有問題。\n";

exit($missing === 0 ? 0 : 1);
