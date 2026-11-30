<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 問題單的往返訊息。
 *
 * 跟 issue_revision 分開是刻意的 —— 兩者都是「時間軸」，但性質不同：
 *
 *   issue_revision  誰把哪個欄位從 A 改成 B。系統寫的，稽核用，不能編輯
 *   issue_comment   人對人說的話。使用者寫的，會被讀、會被回
 *
 * 合成一張表的話，「這張單被改過幾次」與「這張單聊了幾句」就分不開，
 * 而那是兩個不同的問題。
 *
 * internal：內部備註。處理者之間的討論，開單者看不到 —— 客服系統的
 * 基本需求（「這客戶很盧，先拖一下」不能給客戶看到）。
 * 過濾在查詢層（Issue::comments()->visibleTo()），不是在模板 if。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('issue_comment', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issue_id')->constrained('issue')->cascadeOnDelete();

            // 人被刪掉時留言要留著，所以 nullOnDelete + 名字快照
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_name', 128);

            $table->text('body');

            // 內部備註。預設 false —— 忘記指定時應該是「大家都看得到」
            // 而不是「偷偷寫的」，前者的失誤比較容易發現
            $table->boolean('internal')->default(false);

            $table->timestamps();

            // 明細頁只有一種查法：這張單的訊息，依時間排
            $table->index(['issue_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issue_comment');
    }
};
