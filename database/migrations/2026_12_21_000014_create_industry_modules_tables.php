<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Grocery: product batches with expiry
        Schema::create('product_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('batch_number', 60)->nullable();
            $table->date('expiry_date')->nullable();
            $table->decimal('quantity', 15, 3)->default(0);
            $table->decimal('cost_price', 12, 2)->default(0);
            $table->timestamps();

            $table->index(['business_id', 'product_id']);
            $table->index(['business_id', 'branch_id']);
            $table->index(['business_id', 'expiry_date']);
        });

        // Restaurant: tables
        Schema::create('restaurant_tables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->string('name', 60);
            $table->unsignedSmallInteger('capacity')->default(4);
            $table->string('status', 20)->default('free')->index();
            $table->timestamps();

            $table->index(['business_id', 'branch_id']);
        });

        // Restaurant: kitchen orders
        Schema::create('kitchen_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('restaurant_table_id')->nullable();
            $table->unsignedBigInteger('sale_id')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->string('notes', 500)->nullable();
            $table->timestamp('fired_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'branch_id']);
            $table->index(['business_id', 'status']);
        });

        // Clothing: product variants
        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id');
            $table->string('size', 40)->nullable();
            $table->string('color', 40)->nullable();
            $table->string('sku', 64)->nullable();
            $table->string('barcode', 64)->nullable();
            $table->decimal('price_adjustment', 12, 2)->default(0);
            $table->decimal('stock_quantity', 15, 3)->default(0);
            $table->timestamps();

            $table->index(['business_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('kitchen_orders');
        Schema::dropIfExists('restaurant_tables');
        Schema::dropIfExists('product_batches');
    }
};
