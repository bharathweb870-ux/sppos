<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('kitchen_order_id');
            $table->unsignedBigInteger('sale_id')->nullable();
            $table->string('bill_number', 40);
            $table->string('split_mode', 20)->nullable();
            $table->string('guest_label', 60)->nullable();
            $table->string('status', 20)->default('open');
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('discount_total', 14, 2)->default(0);
            $table->decimal('service_charge', 14, 2)->default(0);
            $table->decimal('tax_total', 14, 2)->default(0);
            $table->decimal('delivery_fee', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->decimal('paid_total', 14, 2)->default(0);
            $table->decimal('due_total', 14, 2)->default(0);
            $table->boolean('is_primary')->default(false);
            $table->string('notes', 255)->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'bill_number']);
            $table->index(['business_id', 'kitchen_order_id']);
            $table->index(['business_id', 'status']);
            $table->foreign('kitchen_order_id')->references('id')->on('kitchen_orders')->cascadeOnDelete();
        });

        Schema::create('order_bill_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('order_bill_id');
            $table->unsignedBigInteger('kitchen_order_item_id')->nullable();
            $table->string('product_name', 150);
            $table->decimal('quantity', 15, 3)->default(1);
            $table->decimal('unit_price', 14, 2)->default(0);
            $table->json('modifiers')->nullable();
            $table->decimal('line_total', 14, 2)->default(0);
            $table->timestamps();

            $table->index(['business_id', 'order_bill_id']);
            $table->foreign('order_bill_id')->references('id')->on('order_bills')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_bill_items');
        Schema::dropIfExists('order_bills');
    }
};
