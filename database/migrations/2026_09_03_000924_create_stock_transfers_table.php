<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_id');
            $table->string('number', 32)->unique();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('source_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('destination_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->string('status', 24)->default('pending');
            $table->string('shipping_method', 24);
            $table->string('reason', 160);
            $table->text('notes')->nullable();
            $table->unsignedInteger('total_quantity');
            $table->unsignedBigInteger('total_weight_grams');
            $table->decimal('estimated_shipping_cost', 12, 2);
            $table->date('expected_arrival_date');
            $table->timestamps();

            $table->unique(['requested_by', 'request_id']);
            $table->index(['requested_by', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_transfers');
    }
};
