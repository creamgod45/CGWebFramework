<?php

return [
    'drop' => '把檔案拖進來，或',
    'browse' => '選擇檔案',
    'upload' => '開始上傳',
    'upload_all' => '全部上傳（:count）',
    'cancel' => '中斷',
    'retry' => '重試',
    'remove' => '移除',
    'rename' => '重新命名',
    'rename_hint' => '顯示名稱',
    'empty' => '尚未選擇檔案',
    'queue' => '佇列：:done / :total',

    'columns' => [
        'name' => '檔名',
        'size' => '大小',
        'status' => '狀態',
        'actions' => '操作',
    ],

    'status' => [
        'idle' => '待處理',
        'invalid' => '不符合條件',
        'queued' => '等待上傳',
        'uploading' => '上傳中',
        'paused' => '已暫停',
        'finalizing' => '處理中',
        'done' => '完成',
        'failed' => '失敗',
        'cancelled' => '已中斷',
    ],

    'errors' => [
        'too_many' => '最多只能上傳 :max 個檔案',
        'too_large' => '檔案超過 :max',
        'bad_type' => '不支援的檔案格式',
        'offset' => '傳輸位置不同步，已自動續傳',
        'network' => '連線中斷',
        'server' => '伺服器錯誤（:status）',
        'aborted' => '已由使用者中斷',
    ],

    'server_busy' => '伺服器忙碌中，稍候繼續…',

    'guard' => [
        'blocked' => '還有檔案正在上傳，請等待完成或先移除再送出。',
        'blocked_failed' => '有檔案上傳失敗，請重試或移除後再送出。',
    ],
];
