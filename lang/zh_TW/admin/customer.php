<?php

return [
    'title' => '客戶（來自 admin/customer.php）',
    'list' => ':count 位客戶',
    'deep' => [
        'nested' => [
            'key' => '深層 :thing',
        ],
    ],
    'only_en' => '僅限英文行',
];
