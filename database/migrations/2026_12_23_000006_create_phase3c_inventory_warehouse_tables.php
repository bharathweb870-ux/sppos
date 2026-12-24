<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->string('name', 120);
            $table->string('code', 40);
            $table->string('address')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['business_id', 'code']);
            $table->unique(['business_id', 'id']);
            $table->foreign(['business_id', 'branch_id'])
                ->references(['business_id', 'id'])->on('branches')->restrictOnDelete();
        });

        Schema::create('warehouse_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('warehouse_id');
            $table->string('code', 40);
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['warehouse_id', 'code']);
            $table->foreign('warehouse_id')->references('id')->on('warehouses')->cascadeOnDelete();
        });

        Schema::create('warehouse_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('warehouse_location_id')->nullable();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('product_variant_id')->nullable();
            $table->decimal('quantity', 15, 3)->default(0);
            $table->decimal('reserved_quantity', 15, 3)->default(0);
            $table->timestamps();

            $table->index(['business_id', 'warehouse_id', 'product_id'], 'warehouse_stocks_lookup');
            $table->foreign(['business_id', 'warehouse_id'])
                ->references(['business_id', 'id'])->on('warehouses')->cascadeOnDelete();
            $table->foreign(['business_id', 'product_id'])
                ->references(['business_id', 'id'])->on('products')->restrictOnDelete();
        });

        Schema::create('warehouse_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('from_warehouse_id');
            $table->unsignedBigInteger('to_warehouse_id');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->unsignedBigInteger('received_by')->nullable();
            $table->string('transfer_number', 40);
            $table->string('status', 20)->default('draft')->index();
            $table->boolean('requires_approval')->default(false);
            $table->string('note', 500)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'transfer_number']);
            $table->unique(['business_id', 'id']);
            $table->foreign(['business_id', 'from_warehouse_id'])
                ->references(['business_id', 'id'])->on('warehouses')->restrictOnDelete();
            $table->foreign(['business_id', 'to_warehouse_id'])
                ->references(['business_id', 'id'])->on('warehouses')->restrictOnDelete();
        });

        Schema::create('warehouse_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('warehouse_transfer_id');
            $table->unsignedBigInteger('product_id');
            $table->string('product_name', 150);
            $table->string('sku', 64);
            $table->string('unit', 20);
            $table->decimal('quantity', 15, 3);
            $table->decimal('dispatched_quantity', 15, 3)->default(0);
            $table->decimal('received_quantity', 15, 3)->default(0);
            $table->decimal('discrepancy_quantity', 15, 3)->default(0);
            $table->string('discrepancy_note', 255)->nullable();
            $table->timestamps();

            $table->foreign('warehouse_transfer_id')->references('id')->on('warehouse_transfers')->cascadeOnDelete();
            $table->foreign(['business_id', 'product_id'])
                ->references(['business_id', 'id'])->on('products')->restrictOnDelete();
        });

        Schema::table('stock_balances', function (Blueprint $table) {
            $table->decimal('reserved_quantity', 15, 3)->default(0)->after('quantity');
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->unsignedBigInteger('warehouse_id')->nullable()->after('branch_id');
            $table->unsignedBigInteger('warehouse_location_id')->nullable()->after('warehouse_id');
            $table->decimal('balance_after', 15, 3)->nullable()->after('quantity_change');
            $table->unsignedBigInteger('product_batch_id')->nullable()->after('reference_id');
            $table->unsignedBigInteger('product_serial_id')->nullable()->after('product_batch_id');
            $table->index(['business_id', 'warehouse_id']);
        });

        Schema::table('business_settings', function (Blueprint $table) {
            $table->boolean('allow_negative_stock')->default(false)->after('receipt_footer');
            $table->string('stock_deduction_method', 10)->default('fefo')->after('allow_negative_stock');
            $table->boolean('allow_expired_sale')->default(false)->after('stock_deduction_method');
            $table->boolean('require_transfer_approval')->default(false)->after('allow_expired_sale');
            $table->string('recipe_deduction_timing', 30)->default('at_sale')->after('require_transfer_approval');
        });
    }

    public function down(): void
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->dropColumn([
                'allow_negative_stock', 'stock_deduction_method', 'allow_expired_sale',
                'require_transfer_approval', 'recipe_deduction_timing',
            ]);
        });
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex(['business_id', 'warehouse_id']);
            $table->dropColumn(['warehouse_id', 'warehouse_location_id', 'balance_after', 'product_batch_id', 'product_serial_id']);
        });
        Schema::table('stock_balances', function (Blueprint $table) {
            $table->dropColumn('reserved_quantity');
        });
        Schema::dropIfExists('warehouse_transfer_items');
        Schema::dropIfExists('warehouse_transfers');
        Schema::dropIfExists('warehouse_stocks');
        Schema::dropIfExists('warehouse_locations');
        Schema::dropIfExists('warehouses');
    }
};
