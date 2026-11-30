<?php

/*
 * 專案端設定：只寫要覆蓋的鍵。
 * 其餘鍵（chart、showcase…）沿用 vendor/cg/component-framework/config/cg-components.php 的預設；
 * 要整份改寫可執行 php artisan vendor:publish --tag=cg-component-config --force。
 */
return [
    /*
     * 專案或第三方元件需顯式註冊，id 與 class 都不能和內建元件重複。
     *
     * 'money' => [
     *     'class' => App\Component\Money\Money::class,
     *     'label' => 'Money',
     *     'category' => 'content',
     *     'description' => '格式化金額。',
     * ],
     */
    'extensions' => [],
];
