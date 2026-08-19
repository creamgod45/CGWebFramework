<?php

return [
    // 選單標籤：建立 note 群組後 __('note.index') 會從這裡解析
    'index' => '筆記',
    'view' => '檢視',
    'edit' => '編輯',
    'delete' => '刪除',
    'back' => '回到列表',
    'save' => '儲存',
    'cancel' => '取消編輯',
    'archive_action' => '封存',
    'unarchive' => '取消封存',
    'archived_badge' => '已封存',

    'list' => '筆記（共 :count 篇）',
    'empty' => '還沒有任何筆記。',
    'updated_at' => '更新於 :date',
    'count_prefix' => '內容字數：',
    'count_suffix' => ' 字',

    'mode' => [
        'create' => '新增筆記',
        'edit' => '編輯「:title」',
    ],

    'field' => [
        'title' => '標題',
        'body' => '內容',
        'notebook' => '分類',
        'no_notebook' => '未分類',
        'tags' => '標籤',
        'tags_hint' => '以逗號分隔，最多 10 個',
        'pinned' => '釘選在最上面',
    ],

    'filter' => [
        'keyword' => '搜尋',
        'keyword_hint' => '標題或內容',
        'notebook' => '分類',
        'all_notebooks' => '全部分類',
        'archived' => '只看已封存',
        'compact' => '精簡模式',
        'searching' => '目前搜尋：',
    ],

    'created' => '已建立筆記「:title」。',
    'updated' => '已更新筆記「:title」。',
    'deleted' => '已刪除筆記「:title」。',
    'archived' => '已封存「:title」。',
    'unarchived' => '已取消封存「:title」。',
    'confirm_delete' => '確定要刪除「:title」嗎？此操作無法復原。',
];
