<?php

/*
 * 專案端設定：只寫要覆蓋的鍵。
 * 其餘鍵（chart、showcase…）沿用 vendor/cg/component-framework/config/cg-components.php 的預設；
 * 要整份改寫可執行 php artisan vendor:publish --tag=cg-component-config --force。
 */
return [
    /*
     * 專案或第三方元件需顯式註冊，id 與 class 都不能和內建元件重複。
     */
    'extensions' => [
        'greeting' => [
            'class' => App\Component\Greeting\Greeting::class,
            'label' => 'Greeting',
            'category' => 'content',
            'description' => '空白專案內附的自訂元件範例。',
            'tags' => ['example'],
            'package' => 'app',
            'since' => '0.1.0',
        ],
    ],
];
