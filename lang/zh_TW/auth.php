<?php

return [
    'throttle' => '登入嘗試次數過多。請在 :seconds 秒後再試。',
    'failed' => '這些憑證與我們的記錄不符。',
    'password' => '提供的密碼不正確。',
    'welcome' => '歡迎回來，:name',
    'registered' => [
        'title' => '註冊完成',
        'message' => '帳號已建立，驗證信將寄到 :email。',
        'start' => '開始使用',
        'resend' => '重寄驗證信',
    ],
    'verification' => [
        'title' => '請先驗證 Email',
        'notice' => '驗證信已寄到 :email，點開信中的連結即可完成驗證。',
        'done' => 'Email 驗證完成。',
        'sent' => '驗證信已寄到 :email。',
        'already' => '這個帳號已經完成驗證。',
        'disabled' => 'Email 驗證尚未啟用（User 未實作 MustVerifyEmail）。',
    ],
    'logout' => '您已登出。',
    'logout_button' => '登出',
];
