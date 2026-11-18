<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * 表裡已經有資料，NOT NULL 欄位不能直接加（舊列沒有值）。
     * 分三步：先加成可為 null → 用 created_at 回填舊列 → 再改成 NOT NULL。
     */
    public function up(): void
    {
        foreach (['budgets', 'budget_items'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('mouth')->nullable();
                $table->string('year')->nullable();
            });

            // 格式跟 BudgetLinker::create 寫入的一致：mouth = "01".."12"、year = "2026"
            DB::table($name)->whereNull('mouth')->orderBy('id')->each(function ($row) use ($name) {
                $at = $row->created_at ? Carbon\Carbon::parse($row->created_at) : now();

                DB::table($name)->where('id', $row->id)->update([
                    'mouth' => $at->format('m'),
                    'year' => $at->format('Y'),
                ]);
            });

            Schema::table($name, function (Blueprint $table) {
                $table->string('mouth')->nullable(false)->change();
                $table->string('year')->nullable(false)->change();
            });
        }
    }

    public function down(): void
    {
        foreach (['budgets', 'budget_items'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn(['mouth', 'year']);
            });
        }
    }
};
