<?php

return [
    // 選單標籤：建立 issue 群組後 __('issue.index') 從這裡解析
    'index' => '問題單',

    'view' => '檢視',
    'edit' => '編輯',
    'save' => '儲存變更',
    'submit' => '送出問題單',
    'cancel' => '取消編輯',
    'back' => '回到列表',
    'empty' => '沒有符合的問題單。',
    'unassigned' => '尚未指派',
    'no_customer' => '不指定客戶',
    'no_revisions' => '還沒有編輯紀錄。',
    'existing_files' => '已上傳的附件',
    'conversation' => '往返訊息',
    'no_comments' => '還沒有訊息。',
    'reply_placeholder' => '輸入回覆內容…',
    'reply' => '送出回覆',
    'replied' => '已送出回覆。',
    'internal_note' => '內部備註（開單者看不到）',
    'internal_badge' => '內部',
    'closed_no_comment' => '這張單已結案，不能再回覆。',
    'revisions' => '編輯紀錄',
    'updated_at' => '更新於 :date',
    'files_count' => '附件 :count',
    'revisions_count' => '異動 :count',
    'missing' => '找不到這張問題單。',

    'mode' => [
        'create' => '開立問題單',
        'edit' => '編輯 :code',
    ],

    'field' => [
        'code' => '單號',
        'subject' => '主旨',
        'description' => '問題描述',
        'product' => '產品',
        'category' => '問題種類',
        'customer' => '客戶',
        'files' => '附件',
        'status' => '狀態',
        'handler' => '處理者',
        'assignees' => '接手者',
        'reporter' => '開單者',
        'updated_at' => '更新時間',
    ],

    'product' => [
        'core' => '核心系統',
        'portal' => '入口網',
        'mobile' => '行動版',
        'integration' => '介接',
    ],

    'category' => [
        'bug' => '程式問題',
        'question' => '使用問題',
        'feature' => '功能需求',
        'billing' => '帳務',
        'other' => '其他',
    ],

    'status' => [
        'open' => '待處理',
        'progress' => '處理中',
        'pending' => '等待回覆',
        'resolved' => '已處理',
        'closed' => '已結案',
    ],

    'filter' => [
        'keyword' => '搜尋',
        'keyword_hint' => '單號、主旨或內容',
        'any' => '全部',
        'matched' => '符合 ',
    ],

    'created' => '已建立問題單 :code。',
    'updated' => '已更新問題單 :code。',
    'assigned' => ':code 的處理者改為 :name。',
    'status_changed' => '狀態已改為 :status。',
    'transition_denied' => '不能從「:from」直接改成「:to」。',
    'confirm_status' => '確定要把狀態改成「:status」嗎？',

    'validation' => [
        'product' => '請選擇有效的產品',
        'category' => '請選擇有效的問題種類',
        'customer' => '這個客戶不屬於你',
        'status' => '不支援的狀態',
        'handler' => '找不到這個處理者',
    ],

    'revision' => [
        'by_comment' => '因回覆而變更',
        'created' => '建立問題單',
    ],

    'admin' => [
        'title' => '問題單管理',
        'actions' => '動作',
        'selected' => '已選取 ',
        'bulk_status' => '批次改狀態',
        'bulk_assign' => '批次指派',
        'bulk_delete' => '批次刪除',
        'apply' => '套用',
        'confirm_delete' => '確定要刪除選取的問題單嗎？此操作無法復原。',
    ],

    'bulk_result' => '完成 :done 筆，跳過 :skipped 筆。',
];
