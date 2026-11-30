<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 問題單。
 *
 * 四張表，命名照這個專案的規則：實體表以模組名開頭，中間表一律 pivot_ 開頭。
 *
 *   issue                 —— 單本體
 *   issue_revision        —— 編輯紀錄（誰在什麼時候把哪個欄位從 A 改成 B）
 *   pivot_issue_assignee  —— 接手者，多對多（處理者只有一個，接手者可以很多）
 *   pivot_issue_file      —— 附件，指向既有的 file 表
 *
 * 幾個刻意的決定：
 *
 *   - 處理者（handler_id）與接手者（pivot）是**兩件事**。處理者是「這張單
 *     現在歸誰」，只能有一個，是責任歸屬；接手者是「有誰參與過」，會累積。
 *     混成一個欄位的話，「轉單之後前一個人就查不到自己處理過什麼」。
 *
 *   - 編輯紀錄獨立成表而不是塞 JSON 欄位：要能回答「這個欄位被誰改過幾次」，
 *     那是查詢，不是顯示。塞 JSON 就只能整包撈出來在 PHP 裡爬。
 *
 *   - 附件走既有的 file 表（FileDrop 上傳完會建立資料列），中間表只存關聯。
 *     檔案的擁有權與生命週期不重新發明一套。
 *
 *   - code 是給人看的單號（ISS-000123），跟 id 分開：id 會出現在網址與
 *     API，單號會出現在信件與電話裡，兩者的穩定性需求不同。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('issue', function (Blueprint $table) {
            $table->id();

            // 給人看的單號。unique 讓它可以直接當查詢入口
            $table->string('code', 16)->unique();

            // 開單的人。cascade：使用者被刪，他開的單也沒有意義
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();

            // 客戶欄位。客戶被刪時單留著（歷史紀錄），所以 nullOnDelete
            $table->foreignId('customer_id')->nullable()->constrained('customer')->nullOnDelete();

            // 處理者：這張單現在歸誰。離職時把人刪掉不該連單一起刪
            $table->foreignId('handler_id')->nullable()->constrained('users')->nullOnDelete();

            $table->enum('product', ['core', 'portal', 'mobile', 'integration']);
            $table->enum('category', ['bug', 'question', 'feature', 'billing', 'other']);
            $table->enum('status', ['open', 'progress', 'pending', 'resolved', 'closed'])->default('open');

            $table->string('subject', 160);
            $table->text('description');

            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            // 使用者端列表：我的單 → 最近更新
            $table->index(['user_id', 'updated_at']);
            // 管理端列表：狀態分頁 → 最近更新（最熱的那條）
            $table->index(['status', 'updated_at']);
            // 「我負責的單」
            $table->index(['handler_id', 'status']);
            // 依產品線統計
            $table->index(['product', 'status']);
        });

        Schema::create('issue_revision', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issue_id')->constrained('issue')->cascadeOnDelete();
            // 改動者。人被刪掉時紀錄要留著，所以 nullOnDelete + 另存名字快照
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_name', 128);

            // 一次儲存可能改好幾個欄位，整批存成一筆
            $table->json('changes');
            $table->string('note', 255)->nullable();

            $table->timestamp('created_at')->useCurrent();

            $table->index(['issue_id', 'created_at']);
        });

        Schema::create('pivot_issue_assignee', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issue_id')->constrained('issue')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['issue_id', 'user_id']);
            // 「這個人接手過哪些單」
            $table->index('user_id');
        });

        Schema::create('pivot_issue_file', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issue_id')->constrained('issue')->cascadeOnDelete();
            $table->foreignId('file_id')->constrained('file')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['issue_id', 'file_id']);
        });
    }

    public function down(): void
    {
        // 先刪有外鍵的那一端
        Schema::dropIfExists('pivot_issue_file');
        Schema::dropIfExists('pivot_issue_assignee');
        Schema::dropIfExists('issue_revision');
        Schema::dropIfExists('issue');
    }
};
