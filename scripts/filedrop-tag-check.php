<?php

/**
 * 驗證 tag 版型的 rename 預設值邏輯。
 *
 *   docker exec filament-test-case php scripts/filedrop-tag-check.php
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Enums\FileDropLayout;
use App\Support\FileDrop\FileDropBuilder;

$cases = [
    'tag（未指定 rename）' => fn ($d) => $d->layout(FileDropLayout::TAG),
    'tag + rename(true)' => fn ($d) => $d->layout(FileDropLayout::TAG)->rename(true),
    'tag + withoutRename' => fn ($d) => $d->layout(FileDropLayout::TAG)->withoutRename(),
    'grid（未指定）' => fn ($d) => $d->layout('grid'),
    'grid + withoutRename' => fn ($d) => $d->layout('grid')->withoutRename(),
];

foreach ($cases as $label => $config) {
    $settings = FileDropBuilder::make('files', $config)->toArray();

    printf(
        "  %-24s layout=%-9s rename=%s dropzone=%s\n",
        $label,
        $settings['layout'],
        var_export($settings['rename'], true),
        var_export($settings['dropzone'], true),
    );
}
