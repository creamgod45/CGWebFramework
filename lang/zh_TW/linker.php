<?php

/**
 * Linker 的統一失敗訊息。
 * 前端只認 kind，訊息一律由伺服器給 —— 前端不再各自寫一份錯誤文案。
 */
return [
    'validation' => '有欄位需要修正。',
    'policy' => '沒有權限執行這個動作。',
    'expired' => '這個畫面閒置太久了，請重新整理後再試一次。',
    'conflict' => '資料在別的地方被改過了，請重新整理。',
    'busy' => '操作忙碌中，請稍後再試。',
    'not_found' => '找不到這筆資料。',
    'fatal' => '系統發生錯誤，已記錄。',
    'unknown_method' => '不支援的操作。',
    'referer' => '這個請求不是從允許的頁面發出的。',
    'unauthenticated' => '請先登入。',
    'unverified' => '請先完成 Email 驗證。',
    'halted' => '已在 dd() 中斷，內容見除錯面板。',
];
