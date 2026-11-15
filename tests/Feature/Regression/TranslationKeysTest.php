<?php

/*
 * 原 scripts/trans-keys-check.php：JS 用到的 window.__() key 都要有匯出、也都有翻譯。
 * 漏匯出的症狀是畫面直接顯示 key 字串（例如 "note.delete"），很容易被忽略。
 */

use App\Support\TranslationExporter;

it('exports every translation key the JavaScript asks for', function () {
    $base = base_path();
    $keys = [];

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base.'/resources/js'));

    foreach ($files as $file) {
        if ($file->getExtension() !== 'js') {
            continue;
        }

        preg_match_all("/window\.__\(\s*['\"]([^'\"]+)['\"]/", file_get_contents($file->getPathname()), $matches);

        foreach ($matches[1] as $key) {
            $keys[$key][] = str_replace($base.DIRECTORY_SEPARATOR, '', $file->getPathname());
        }
    }

    preg_match(
        "/partials\.translations',\s*\['groups'\s*=>\s*\[([^\]]+)\]/",
        file_get_contents($base.'/resources/views/layouts/base-ui-layout.blade.php'),
        $match,
    );

    $exported = array_map(fn (string $group) => trim($group, " '\""), explode(',', $match[1] ?? ''));
    $lines = app(TranslationExporter::class)->export('zh_TW', $exported);
    $problems = [];

    foreach ($keys as $key => $sources) {
        // window.__('view.notify.actions.' + key) 這種動態串接，正則只抓得到前綴
        if (str_ends_with($key, '.')) {
            continue;
        }

        $value = $lines;

        foreach (explode('.', $key) as $part) {
            $value = is_array($value) && array_key_exists($part, $value) ? $value[$part] : null;
        }

        $group = explode('.', $key)[0];

        if (! in_array($group, $exported, true)) {
            $problems[] = "{$key}：群組 [{$group}] 未匯出（".implode(', ', array_unique($sources)).'）';
        } elseif ($value === null) {
            $problems[] = "{$key}：key 不存在（".implode(', ', array_unique($sources)).'）';
        }
    }

    expect($keys)->not->toBeEmpty()
        ->and($problems)->toBe([]);
});
