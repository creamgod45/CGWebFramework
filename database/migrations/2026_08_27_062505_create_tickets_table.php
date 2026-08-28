<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->string('title');
            $table->string('description')->nullable();
            $table->enum('product', ['core', 'portal', 'mobile', 'integration']);
            $table->enum('category', ['bug', 'question', 'feature', 'billing', 'other']);
            $table->enum('status', ['open', 'progress', 'pending', 'resolved', 'closed'])->default('open');
            $table->unsignedBigInteger('user_id');
            $table->boolean('enable');
            $table->unsignedBigInteger('assign_user_id')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            // 使用者端列表：我的單 → 最近更新
            $table->index(['user_id', 'updated_at']);
            // 管理端列表：狀態分頁 → 最近更新（最熱的那條）
            $table->index(['status', 'updated_at']);
            // 依產品線統計
            $table->index(['product', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};
