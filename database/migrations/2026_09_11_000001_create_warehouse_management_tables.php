<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_products', function (Blueprint $table) {
            $table->string('type', 24)->default('material')->after('category');
            $table->unsignedInteger('minimum_stock')->default(0)->after('unit_weight_grams');
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('inventory_product_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_stock_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('number', 40)->unique();
            $table->string('type', 32);
            $table->string('batch_number', 48);
            $table->integer('quantity_delta');
            $table->unsignedInteger('balance_after');
            $table->nullableMorphs('reference');
            $table->text('note')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index(['warehouse_id', 'occurred_at']);
            $table->index(['inventory_product_id', 'occurred_at']);
        });

        Schema::create('material_requests', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('department', 80);
            $table->string('purpose', 180);
            $table->string('status', 24)->default('draft');
            $table->date('needed_at');
            $table->text('notes')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'needed_at']);
            $table->index(['requested_by', 'created_at']);
        });

        Schema::create('material_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inventory_product_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('requested_quantity');
            $table->unsignedInteger('approved_quantity')->default(0);
            $table->unsignedInteger('issued_quantity')->default(0);
            $table->string('note', 180)->nullable();
            $table->timestamps();

            $table->unique(['material_request_id', 'inventory_product_id']);
        });

        Schema::create('bills_of_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('inventory_products')->cascadeOnDelete();
            $table->foreignId('material_id')->constrained('inventory_products')->restrictOnDelete();
            $table->decimal('quantity', 12, 4);
            $table->decimal('scrap_rate', 5, 2)->default(0);
            $table->timestamps();

            $table->unique(['product_id', 'material_id']);
        });

        Schema::create('production_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('product_id')->constrained('inventory_products')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('status', 24)->default('draft');
            $table->unsignedInteger('planned_quantity');
            $table->unsignedInteger('completed_quantity')->default(0);
            $table->date('planned_start_date');
            $table->date('due_date');
            $table->timestamp('released_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'due_date']);
        });

        Schema::create('production_order_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inventory_product_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity_per_unit', 12, 4);
            $table->decimal('scrap_rate', 5, 2)->default(0);
            $table->unsignedInteger('required_quantity');
            $table->unsignedInteger('consumed_quantity')->default(0);
            $table->timestamps();

            $table->unique(['production_order_id', 'inventory_product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_order_materials');
        Schema::dropIfExists('production_orders');
        Schema::dropIfExists('bills_of_materials');
        Schema::dropIfExists('material_request_items');
        Schema::dropIfExists('material_requests');
        Schema::dropIfExists('stock_movements');

        Schema::table('inventory_products', function (Blueprint $table) {
            $table->dropColumn(['type', 'minimum_stock']);
        });
    }
};
