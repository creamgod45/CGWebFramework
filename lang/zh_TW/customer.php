<?php

return [
    // 選單標籤原本放在 lang/*.json；建立 customer 群組後 __('customer.index')
    // 會改從這個檔案解析，所以這兩個 key 必須保留
    'index' => '客戶',
    'create' => '建立客戶',

    'list' => '客戶清單（共 :count 筆）',
    'empty' => '還沒有任何客戶。',
    'view' => '檢視',
    'noscript' => '這個頁面需要 JavaScript 才能顯示明細。',
    'back' => '回到清單',
    'created_at' => '建立於 :date',
    'edit' => '編輯',
    'delete' => '刪除',
    'cancel' => '取消編輯',
    'save' => '儲存變更',
    'confirm_delete' => '確定要刪除「:name」嗎？此操作無法復原。',
    'created' => '已建立客戶「:name」。',
    'updated' => '已更新客戶「:name」。',
    'deleted' => '已刪除客戶「:name」。',
    'mode' => [
        'create' => '新增客戶',
        'edit' => '編輯「:name」',
    ],
    'search' => '搜尋客戶',
    'search_hint' => '姓名或電子信箱',
    'search_result' => '符合 :count',
    'missing' => '找不到這筆客戶。',
    'validation' => [
        'email_taken' => '這個電子信箱已經被使用',
        'name' => '請輸入客戶名稱',
        'email' => '請輸入電子信箱',
    ],
];
