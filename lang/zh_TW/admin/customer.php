<?php

// 故意不提供 only_en，用來驗證 fallback_locale。
return [
    'title' => '客戶（來自 admin/customer.php）',
    'list' => ':count 位客戶',
    'deep' => [
        'nested' => [
            'key' => '深層 :thing',
        ],
    ],
];
