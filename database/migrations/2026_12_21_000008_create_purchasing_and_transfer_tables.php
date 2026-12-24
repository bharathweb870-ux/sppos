<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('contact_person', 120)->nullable();
            $table->string('mobile', 30)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('address')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['business_id', 'id']);
            $table->unique(['business_id', 'name']);
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('po_number', 40);
            $table->string('status', 20)->default('draft')->index();
            $table->decimal('total', 14, 2)->default(0);
            $table->string('note', 500)->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'po_number']);
            $table->unique(['business_id', 'id']);
            $table->index(['business_id', 'branch_id']);
            $table->index(['business_id', 'supplier_id']);

            $table->foreign(['business_id', 'branch_id'])
                ->references(['business_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['business_id', 'supplier_id'])
                ->references(['business_id', 'id'])->on('suppliers')->restrictOnDelete();
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('purchase_order_id');
            $table->unsignedBigInteger('product_id');
            $table->string('product_name', 150);
            $table->string('sku', 64);
            $table->string('unit', 20);
            $table->decimal('quantity', 15, 3);
            $table->decimal('unit_cost', 12, 2);
            $table->decimal('line_total', 14, 2)->default(0);
            $table->timestamps();

            $table->index('purchase_order_id');
            $table->index(['business_id', 'product_id']);

            $table->foreign(['business_id', 'purchase_order_id'])
                ->references(['business_id', 'id'])->on('purchase_orders')->cascadeOnDelete();
            $table->foreign(['business_id', 'product_id'])
                ->references(['business_id', 'id'])->on('products')->restrictOnDelete();
        });

        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('from_branch_id');
            $table->unsignedBigInteger('to_branch_id');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('transfer_number', 40);
            $table->string('note', 500)->nullable();
            $table->timestamp('transferred_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'transfer_number']);
            $table->unique(['business_id', 'id']);
            $table->index(['business_id', 'from_branch_id']);
            $table->index(['business_id', 'to_branch_id']);

            $table->foreign(['business_id', 'from_branch_id'])
                ->references(['business_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['business_id', 'to_branch_id'])
                ->references(['business_id', 'id'])->on('branches')->restrictOnDelete();
        });

        Schema::create('stock_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('stock_transfer_id');
            $table->unsignedBigInteger('product_id');
            $table->string('product_name', 150);
            $table->string('sku', 64);
            $table->string('unit', 20);
            $table->decimal('quantity', 15, 3);
            $table->timestamps();

            $table->index('stock_transfer_id');
            $table->index(['business_id', 'product_id']);

            $table->foreign(['business_id', 'stock_transfer_id'])
                ->references(['business_id', 'id'])->on('stock_transfers')->cascadeOnDelete();
            $table->foreign(['business_id', 'product_id'])
                ->references(['business_id', 'id'])->on('products')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_transfer_items');
        Schema::dropIfExists('stock_transfers');
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('suppliers');
    }
};
