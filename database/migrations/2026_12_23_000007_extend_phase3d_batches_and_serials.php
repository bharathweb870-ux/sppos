<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_batches', function (Blueprint $table) {
            $table->date('manufacturing_date')->nullable()->after('batch_number');
            $table->decimal('received_quantity', 15, 3)->default(0)->after('quantity');
            $table->unsignedBigInteger('purchase_order_id')->nullable()->after('cost_price');
            $table->string('purchase_reference', 60)->nullable()->after('purchase_order_id');
            $table->unsignedBigInteger('supplier_id')->nullable()->after('purchase_reference');
            $table->unsignedBigInteger('warehouse_id')->nullable()->after('branch_id');
            $table->string('notes', 500)->nullable()->after('supplier_id');
            $table->index(['business_id', 'manufacturing_date']);
        });

        DB::table('product_batches')->where('received_quantity', 0)->update(['received_quantity' => DB::raw('quantity')]);

        Schema::table('product_serials', function (Blueprint $table) {
            $table->unsignedBigInteger('variant_id')->nullable()->after('product_id');
            $table->string('imei', 120)->nullable()->after('serial_number');
            $table->unsignedBigInteger('supplier_id')->nullable()->after('branch_id');
            $table->unsignedBigInteger('purchase_order_id')->nullable()->after('supplier_id');
            $table->string('purchase_reference', 60)->nullable()->after('purchase_order_id');
            $table->decimal('cost_price', 12, 2)->nullable()->after('purchase_reference');
            $table->decimal('selling_price', 12, 2)->nullable()->after('cost_price');
            $table->date('warranty_start')->nullable()->after('selling_price');
            $table->date('warranty_end')->nullable()->after('warranty_start');
            $table->string('notes', 500)->nullable()->after('warranty_end');
            $table->unique(['business_id', 'imei']);
            $table->index(['business_id', 'variant_id']);
            $table->index(['business_id', 'warranty_end']);
        });
    }

    public function down(): void
    {
        Schema::table('product_serials', function (Blueprint $table) {
            $table->dropUnique(['business_id', 'imei']);
            $table->dropIndex(['business_id', 'variant_id']);
            $table->dropIndex(['business_id', 'warranty_end']);
            $table->dropColumn([
                'variant_id', 'imei', 'supplier_id', 'purchase_order_id', 'purchase_reference',
                'cost_price', 'selling_price', 'warranty_start', 'warranty_end', 'notes',
            ]);
        });

        Schema::table('product_batches', function (Blueprint $table) {
            $table->dropIndex(['business_id', 'manufacturing_date']);
            $table->dropColumn([
                'manufacturing_date', 'received_quantity', 'purchase_order_id', 'purchase_reference',
                'supplier_id', 'warehouse_id', 'notes',
            ]);
        });
    }
};
