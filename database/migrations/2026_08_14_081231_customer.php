<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('customer', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('country')->nullable();
            $table->string('zip_code')->nullable();
            $table->string('avatar')->nullable();
            $table->bigInteger('user_id');
            $table->timestamps();
        });

        Schema::create('file', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['image', 'document', 'audio', 'video', 'archive', 'executable', 'other']);
            $table->string('disk');
            $table->string('path');
            $table->string('filename');
            $table->string('extension');
            $table->string('store_name');
            $table->string('original_name');
            $table->string('size');
            $table->string('mime_type');
            $table->bigInteger('user_id');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer');
    }
};
