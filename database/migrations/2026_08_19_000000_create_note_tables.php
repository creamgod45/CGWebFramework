<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notebook 小筆記系統。
 *
 * 四張表：
 *   notebook        —— 分類。每個使用者一組，刪掉時底下的筆記回到「未分類」
 *   note            —— 筆記本體
 *   note_tag        —— 標籤。同一個使用者底下名稱唯一
 *   pivot_note_tag  —— 多對多中間表
 *
 * 幾個刻意的決定：
 *   - user_id 每張表都存一份。反正查詢一律
 *     以「這個使用者的資料」為範圍，多一個欄位省掉每次 join 回去確認擁有權。
 *   - archived_at 而不是 soft delete：封存跟刪除是兩回事，使用者要看得到
 *     自己封存的東西。真的刪除就是 DELETE。
 *   - body 用 text（65535 bytes）。longtext 的話要考慮的是傳輸與渲染成本，
 *     不是儲存；先用 text，超過再說。
 *   - 排序鍵 (user_id, pinned, updated_at) 做成複合索引：列表永遠是
 *     「我的 → 釘選優先 → 最近更新」，這是唯一的熱路徑。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notebook', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 64);
            // 前端只認這幾個色票，存字串比存 hex 好驗證
            $table->enum('color', ['slate', 'red', 'amber', 'green', 'blue', 'violet'])->default('slate');
            $table->timestamps();

            // 同一個使用者底下名稱不重複；不同使用者可以都叫「工作」
            $table->unique(['user_id', 'name']);
        });

        Schema::create('note', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // 分類被刪掉時筆記留著，回到「未分類」
            $table->foreignId('notebook_id')->nullable()->constrained('notebook')->nullOnDelete();
            $table->string('title', 128);
            $table->text('body')->nullable();
            $table->boolean('pinned')->default(false);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            // 列表的唯一熱路徑：我的 → 釘選優先 → 最近更新
            $table->index(['user_id', 'pinned', 'updated_at']);
            // 封存清單與「未封存」過濾都會用到
            $table->index(['user_id', 'archived_at']);
        });

        // 命名規則：實體表以 note_ 開頭歸戶到這個模組，中間表一律 pivot_ 開頭，
        // 一眼就分得出「有沒有自己的生命週期」
        Schema::create('note_tag', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 32);
            $table->timestamps();

            $table->unique(['user_id', 'name']);
        });

        Schema::create('pivot_note_tag', function (Blueprint $table) {
            $table->id();
            $table->foreignId('note_id')->constrained('note')->cascadeOnDelete();
            $table->foreignId('note_tag_id')->constrained('note_tag')->cascadeOnDelete();

            // 同一個標籤不要貼兩次
            $table->unique(['note_id', 'note_tag_id']);
            // 「這個標籤有哪些筆記」的反向查詢
            $table->index('note_tag_id');
        });
    }

    public function down(): void
    {
        // 先刪有外鍵的那一端
        Schema::dropIfExists('pivot_note_tag');
        Schema::dropIfExists('note_tag');
        Schema::dropIfExists('note');
        Schema::dropIfExists('notebook');
    }
};
