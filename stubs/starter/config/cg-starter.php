<?php

/*
 * 歡迎頁（resources/views/welcome.blade.php）用到的連結。
 * 專案上線後可以整份刪掉，連同 welcome 頁一起。
 */
return [
    'docs_url' => rtrim((string) env('CG_DOCS_URL', 'https://creamgod45.github.io/CGWebFramework'), '/'),
    'github_url' => env('CG_GITHUB_URL', 'https://github.com/creamgod45/CGWebFramework'),
];
