<?php

return [
    // 選單標籤原本在 lang/*.json；建立 file 群組後 __('file.index')
    // 會改從這個檔案解析，所以這兩個 key 必須保留
    'index' => '檔案',
    'create' => '上傳檔案',

    'list' => '檔案清單（共 :count 筆）',
    'empty' => '還沒有任何檔案。',
    'upload' => '上傳',
    'view' => '檢視',
    'edit' => '重新命名',
    'delete' => '刪除',
    'download' => '下載',
    'save' => '儲存',
    'cancel' => '取消',
    'back' => '回到清單',
    'uploaded_at' => '上傳於 :date',
    'no_preview' => '這個格式沒有內建預覽，請下載後開啟。',
    'missing' => '資料庫有這筆記錄，但磁碟上找不到檔案。可能已被手動刪除。',
    'noscript' => '這個頁面需要 JavaScript 才能顯示明細。',
    'confirm_delete' => '確定要刪除「:name」嗎？檔案會從磁碟上移除，無法復原。',
    'updated' => '已更新「:name」。',
    'deleted' => '已刪除「:name」。',

    'mode' => [
        'create' => '上傳新檔案',
        'edit' => '重新命名「:name」',
    ],

    'fields' => [
        'name' => '顯示名稱',
        'stored' => '實際存檔名',
        'type' => '類別',
        'mime' => 'MIME',
        'size' => '大小',
        'disk' => '儲存位置',
    ],

    'validation' => [
        'name' => '請輸入顯示名稱',
    ],
];
