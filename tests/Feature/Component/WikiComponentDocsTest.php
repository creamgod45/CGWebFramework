<?php

use Illuminate\Support\Facades\Process;

// wiki/components/ 由 scripts/wiki-components/generate.php 產生。
// 這個測試確保：每個內建元件都有範例、範例都能渲染，而且產生的文件與目前程式一致。
it('keeps the generated wiki component docs in sync with the source', function () {
    $result = Process::path(base_path())
        ->timeout(120)
        ->run([PHP_BINARY, 'scripts/wiki-components/generate.php', '--check']);

    expect($result->exitCode())->toBe(0, $result->errorOutput());
});
