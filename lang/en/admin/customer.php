<?php

// Nested directory group. Reachable only as __('admin/customer.*').
return [
    'title' => 'Customer (from admin/customer.php)',
    'list' => ':count customers',
    'only_en' => 'English only line',
    'deep' => [
        'nested' => [
            'key' => 'Deep :thing',
        ],
    ],
];
