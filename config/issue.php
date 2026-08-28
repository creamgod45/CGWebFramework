<?php

return [
    /*
     * 管理員角色名稱（spatie/laravel-permission）。
     * User 沒有 use HasRoles 時退回 admin_ids 白名單。
     */
    'admin_role' => env('ISSUE_ADMIN_ROLE', 'admin'),

    /*
     * 角色機制還沒接上時的過渡白名單。正式環境應該用角色，
     * 這裡留著是為了讓功能在乾淨的資料庫上也跑得起來。
     */
    'admin_ids' => array_filter(array_map(
        'intval',
        explode(',', (string) env('ISSUE_ADMIN_IDS', ''))
    )),

    /** 管理端表格每頁筆數 */
    'admin_per_page' => (int) env('ISSUE_ADMIN_PER_PAGE', 20),

    /** 使用者端列表每頁筆數 */
    'per_page' => (int) env('ISSUE_PER_PAGE', 10),
];
