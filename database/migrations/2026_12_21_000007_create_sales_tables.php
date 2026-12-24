<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('type', 20);
            $table->unsignedInteger('next_number')->default(1);
            $table->timestamps();

            $table->unique(['business_id', 'type']);
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('invoice_number', 40);
            $table->string('idempotency_key', 64)->nullable();
            $table->string('status', 30)->default('completed')->index();
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('discount_total', 14, 2)->default(0);
            $table->decimal('tax_total', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->decimal('paid_total', 14, 2)->default(0);
            $table->decimal('due_total', 14, 2)->default(0);
            $table->decimal('refunded_total', 14, 2)->default(0);
            $table->string('note', 500)->nullable();
            $table->timestamp('sold_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'invoice_number']);
            $table->unique(['business_id', 'idempotency_key']);
            $table->unique(['business_id', 'id']);
            $table->index(['business_id', 'branch_id', 'sold_at']);
            $table->index(['business_id', 'customer_id']);

            $table->foreign(['business_id', 'branch_id'])
                ->references(['business_id', 'id'])->on('branches')->restrictOnDelete();
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('product_id');
            $table->string('product_name', 150);
            $table->string('sku', 64);
            $table->string('unit', 20);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('quantity', 15, 3);
            $table->decimal('line_subtotal', 14, 2)->default(0);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('tax_amount', 14, 2)->default(0);
            $table->decimal('line_total', 14, 2)->default(0);
            $table->timestamps();

            $table->index('sale_id');
            $table->index(['business_id', 'product_id']);

            $table->foreign(['business_id', 'sale_id'])
                ->references(['business_id', 'id'])->on('sales')->cascadeOnDelete();
            $table->foreign(['business_id', 'product_id'])
                ->references(['business_id', 'id'])->on('products')->restrictOnDelete();
        });

        Schema::create('sale_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('sale_id');
            $table->string('method', 30);
            $table->decimal('amount', 14, 2);
            $table->string('reference', 100)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index('sale_id');

            $table->foreign(['business_id', 'sale_id'])
                ->references(['business_id', 'id'])->on('sales')->cascadeOnDelete();
        });

        Schema::create('held_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->json('cart');
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->index(['business_id', 'user_id']);

            $table->foreign(['business_id', 'branch_id'])
                ->references(['business_id', 'id'])->on('branches')->restrictOnDelete();
        });

        Schema::create('returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('sale_id');
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('return_number', 40);
            $table->decimal('total', 14, 2)->default(0);
            $table->string('reason', 255)->nullable();
            $table->boolean('restocked')->default(true);
            $table->timestamp('returned_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'return_number']);
            $table->unique(['business_id', 'id']);
            $table->index('sale_id');

            $table->foreign(['business_id', 'branch_id'])
                ->references(['business_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['business_id', 'sale_id'])
                ->references(['business_id', 'id'])->on('sales')->restrictOnDelete();
        });

        Schema::create('return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('return_id');
            $table->unsignedBigInteger('sale_item_id');
            $table->unsignedBigInteger('product_id');
            $table->string('product_name', 150);
            $table->decimal('quantity', 15, 3);
            $table->decimal('line_total', 14, 2)->default(0);
            $table->timestamps();

            $table->index('return_id');
            $table->index('sale_item_id');

            $table->foreign(['business_id', 'return_id'])
                ->references(['business_id', 'id'])->on('returns')->cascadeOnDelete();
            $table->foreign(['business_id', 'product_id'])
                ->references(['business_id', 'id'])->on('products')->restrictOnDelete();
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('return_id');
            $table->unsignedBigInteger('sale_id');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('refund_number', 40);
            $table->string('method', 30);
            $table->decimal('amount', 14, 2);
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'refund_number']);
            $table->index('sale_id');

            $table->foreign(['business_id', 'return_id'])
                ->references(['business_id', 'id'])->on('returns')->cascadeOnDelete();
            $table->foreign(['business_id', 'sale_id'])
                ->references(['business_id', 'id'])->on('sales')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('return_items');
        Schema::dropIfExists('returns');
        Schema::dropIfExists('held_sales');
        Schema::dropIfExists('sale_payments');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
        Schema::dropIfExists('invoice_sequences');
    }
};
