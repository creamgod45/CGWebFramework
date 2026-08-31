<?php

return [
    // 選單標籤：建立 ticket 群組後 __('ticket.index') 從這裡解析
    'index' => '工單',

    'create' => '開新工單',
    'create_quick' => '快速開單',
    'view' => '檢視',
    'preview' => '快速預覽',
    'preview_hint' => '從左邊的清單挑一張單，明細會顯示在這裡。',
    'back' => '回到列表',
    'empty' => '沒有符合的工單。',
    'unassigned' => '尚未指派',
    'disabled' => '已停用',
    'updated_at' => '更新於 :date',
    'created' => '已建立工單 :code。',
    'yes' => '是',
    'no' => '否',

    'field' => [
        'code' => '單號',
        'title' => '主旨',
        'description' => '問題描述',
        'product' => '產品',
        'category' => '問題種類',
        'status' => '狀態',
        'enable' => '立即生效',
        'reporter' => '開單者',
        'assignee' => '處理者',
        'updated_at' => '更新時間',
    ],

    'filter' => [
        'keyword' => '關鍵字',
        'keyword_hint' => '單號、主旨或內容',
        'any' => '不限',
        'matched' => '符合 ',
    ],

    'wizard' => [
        'title' => '開新工單',
        'step1' => '產品與分類',
        'step1_hint' => '先決定影響範圍',
        'step2' => '主旨與描述',
        'step2_hint' => '把問題說清楚',
        'step3' => '確認送出',
        'step3_hint' => '再看一次就送出',
        'next' => '下一步',
        'back' => '上一步',
        'submit' => '送出工單',
        'restart' => '重新填寫',
        'restart_confirm' => '目前填的內容會全部清掉，確定嗎？',
        'local_title' => '快速開單（本地版）',
        'local_note' => '這個版本在按下送出之前不會連線。送出時才一次驗證，有問題會把你帶回出錯的那一步。',
        'mode' => [
            'server' => '伺服器版：每一步都送去驗證，跳步跳不過去',
            'local' => '本地版：送出前不連線，草稿只活在這個分頁',
        ],
    ],

    'guide' => [
        'open' => '開單說明',
        'title' => '開單流程',
        'step1' => '選好產品與問題種類 —— 這決定單子會分派給誰。',
        'step2' => '主旨寫一句話講完，描述放重現步驟與預期結果。',
        'step3' => '確認頁會把填過的東西列出來，沒問題再送出。',
        'note' => '每一步的欄位都由伺服器驗過，前端跳步不會生效。',
    ],

    'validation' => [
        'product' => '請選擇產品。',
        'category' => '請選擇問題種類。',
        'title' => '主旨必填，且不超過 160 個字。',
        'description' => '問題描述不能超過 255 個字。',
    ],
];
