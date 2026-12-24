<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->index(['business_id', 'user_id', 'sold_at'], 'sales_business_user_sold_index');
            $table->index(['business_id', 'status', 'sold_at'], 'sales_business_status_sold_index');
        });

        Schema::table('sale_payments', function (Blueprint $table) {
            $table->index(['business_id', 'method'], 'sale_payments_business_method_index');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->index(['business_id', 'is_active', 'name'], 'products_business_active_name_index');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->index(['business_id', 'is_active', 'name'], 'customers_business_active_name_index');
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->index(['business_id', 'status'], 'purchase_orders_business_status_index');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropIndex('purchase_orders_business_status_index');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex('customers_business_active_name_index');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_business_active_name_index');
        });

        Schema::table('sale_payments', function (Blueprint $table) {
            $table->dropIndex('sale_payments_business_method_index');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex('sales_business_user_sold_index');
            $table->dropIndex('sales_business_status_sold_index');
        });
    }
};
