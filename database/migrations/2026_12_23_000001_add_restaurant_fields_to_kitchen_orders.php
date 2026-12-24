<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kitchen_orders', function (Blueprint $table) {
            $table->string('order_type', 20)->nullable()->after('restaurant_table_id');
            $table->unsignedBigInteger('waiter_id')->nullable()->after('order_type');
            $table->string('customer_name', 120)->nullable()->after('waiter_id');
            $table->string('customer_phone', 30)->nullable()->after('customer_name');
            $table->string('delivery_address', 255)->nullable()->after('customer_phone');
            $table->json('items')->nullable()->after('delivery_address');
            $table->timestamp('kot_printed_at')->nullable()->after('fired_at');

            $table->index(['business_id', 'waiter_id']);
        });
    }

    public function down(): void
    {
        Schema::table('kitchen_orders', function (Blueprint $table) {
            $table->dropIndex(['business_id', 'waiter_id']);
            $table->dropColumn([
                'order_type',
                'waiter_id',
                'customer_name',
                'customer_phone',
                'delivery_address',
                'items',
                'kot_printed_at',
            ]);
        });
    }
};
