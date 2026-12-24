<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurant_table_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->string('name', 80);
            $table->string('description', 255)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['business_id', 'branch_id', 'name']);
            $table->index(['business_id', 'branch_id']);
            $table->foreign('branch_id')->references('id')->on('branches')->cascadeOnDelete();
        });

        Schema::table('restaurant_tables', function (Blueprint $table) {
            $table->unsignedBigInteger('restaurant_table_section_id')->nullable()->after('branch_id');
            $table->string('table_number', 30)->nullable()->after('name');
            $table->string('description', 255)->nullable()->after('capacity');
            $table->boolean('is_active')->default(true)->after('status');
            $table->timestamp('reserved_at')->nullable()->after('is_active');
            $table->string('reservation_note', 255)->nullable()->after('reserved_at');
            $table->index(['business_id', 'branch_id', 'status']);
            $table->index('restaurant_table_section_id');
        });

        Schema::table('kitchen_orders', function (Blueprint $table) {
            $table->string('order_number', 40)->nullable()->after('id');
            $table->unsignedBigInteger('customer_id')->nullable()->after('restaurant_table_id');
            $table->string('delivery_instructions', 500)->nullable()->after('delivery_address');
            $table->unsignedBigInteger('delivery_staff_id')->nullable()->after('delivery_instructions');
            $table->decimal('delivery_fee', 14, 2)->default(0)->after('delivery_staff_id');
            $table->decimal('subtotal', 14, 2)->default(0)->after('delivery_fee');
            $table->decimal('discount_total', 14, 2)->default(0)->after('subtotal');
            $table->decimal('service_charge_rate', 5, 2)->default(0)->after('discount_total');
            $table->decimal('service_charge_amount', 14, 2)->default(0)->after('service_charge_rate');
            $table->decimal('tax_total', 14, 2)->default(0)->after('service_charge_amount');
            $table->decimal('total', 14, 2)->default(0)->after('tax_total');
            $table->decimal('paid_total', 14, 2)->default(0)->after('total');
            $table->decimal('due_total', 14, 2)->default(0)->after('paid_total');
            $table->string('bill_status', 20)->default('open')->after('due_total');
            $table->timestamp('bill_finalized_at')->nullable()->after('bill_status');
            $table->timestamp('served_at')->nullable()->after('completed_at');
            $table->timestamp('cancelled_at')->nullable()->after('served_at');
            $table->string('cancellation_reason', 500)->nullable()->after('cancelled_at');
            $table->unsignedInteger('kot_sequence')->default(0)->after('kot_printed_at');
            $table->unsignedBigInteger('merged_into_order_id')->nullable()->after('kot_sequence');
            $table->unsignedBigInteger('updated_by')->nullable()->after('merged_into_order_id');

            $table->unique(['business_id', 'order_number']);
            $table->index(['business_id', 'branch_id', 'order_type']);
            $table->index(['business_id', 'bill_status']);
        });

        Schema::create('kitchen_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('kitchen_order_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('product_name', 150);
            $table->string('sku', 64)->nullable();
            $table->string('unit', 20)->nullable();
            $table->decimal('quantity', 15, 3)->default(1);
            $table->decimal('unit_price', 14, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->json('modifiers')->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('kitchen_status', 20)->default('pending');
            $table->unsignedBigInteger('kot_ticket_id')->nullable();
            $table->boolean('is_served')->default(false);
            $table->timestamp('served_at')->nullable();
            $table->unsignedBigInteger('added_by')->nullable();
            $table->unsignedInteger('guest_number')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'kitchen_order_id']);
            $table->index(['business_id', 'kot_ticket_id']);
            $table->foreign('kitchen_order_id')->references('id')->on('kitchen_orders')->cascadeOnDelete();
        });

        Schema::create('kitchen_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('kitchen_order_id');
            $table->string('ticket_number', 40);
            $table->unsignedInteger('sequence')->default(1);
            $table->string('order_number', 40)->nullable();
            $table->string('order_type', 20)->nullable();
            $table->string('table_name', 60)->nullable();
            $table->string('waiter_name', 120)->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('notes', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('accepted_by')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->unsignedBigInteger('preparing_by')->nullable();
            $table->timestamp('preparing_at')->nullable();
            $table->unsignedBigInteger('ready_by')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->unsignedBigInteger('served_by')->nullable();
            $table->timestamp('served_at')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->unsignedInteger('print_count')->default(0);
            $table->timestamp('printed_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'ticket_number']);
            $table->index(['business_id', 'branch_id', 'status']);
            $table->index(['business_id', 'kitchen_order_id']);
            $table->foreign('kitchen_order_id')->references('id')->on('kitchen_orders')->cascadeOnDelete();
        });

        Schema::create('kitchen_ticket_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('kitchen_ticket_id');
            $table->unsignedBigInteger('kitchen_order_item_id')->nullable();
            $table->string('product_name', 150);
            $table->decimal('quantity', 15, 3)->default(1);
            $table->string('unit', 20)->nullable();
            $table->json('modifiers')->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('status', 20)->default('pending');
            $table->timestamp('ready_at')->nullable();
            $table->timestamps();

            $table->index('kitchen_ticket_id');
            $table->foreign('kitchen_ticket_id')->references('id')->on('kitchen_tickets')->cascadeOnDelete();
        });

        Schema::create('waiter_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('kitchen_order_id');
            $table->unsignedBigInteger('from_waiter_id')->nullable();
            $table->unsignedBigInteger('to_waiter_id')->nullable();
            $table->unsignedBigInteger('changed_by')->nullable();
            $table->string('reason', 255)->nullable();
            $table->timestamps();

            $table->index(['business_id', 'kitchen_order_id']);
        });

        Schema::create('restaurant_order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('kitchen_order_id');
            $table->string('type', 40);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'kitchen_order_id']);
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->unsignedBigInteger('kitchen_order_id')->nullable()->after('customer_id');
            $table->unsignedBigInteger('restaurant_table_id')->nullable()->after('kitchen_order_id');
            $table->string('order_type', 20)->nullable()->after('restaurant_table_id');
            $table->unsignedBigInteger('waiter_id')->nullable()->after('order_type');
            $table->decimal('service_charge_amount', 14, 2)->default(0)->after('tax_total');
            $table->decimal('delivery_fee', 14, 2)->default(0)->after('service_charge_amount');
            $table->index(['business_id', 'order_type']);
            $table->index(['business_id', 'kitchen_order_id']);
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->json('modifiers')->nullable()->after('serial_ids');
            $table->string('notes', 500)->nullable()->after('modifiers');
            $table->unsignedInteger('guest_number')->nullable()->after('notes');
        });

        Schema::table('sale_payments', function (Blueprint $table) {
            $table->unsignedBigInteger('order_bill_id')->nullable()->after('sale_id');
            $table->index(['business_id', 'order_bill_id']);
        });

        Schema::table('business_settings', function (Blueprint $table) {
            $table->boolean('service_charge_enabled')->default(false)->after('recipe_deduction_timing');
            $table->decimal('service_charge_rate', 5, 2)->default(0)->after('service_charge_enabled');
            $table->string('restaurant_receipt_width', 5)->default('80')->after('service_charge_rate');
        });
    }

    public function down(): void
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->dropColumn(['service_charge_enabled', 'service_charge_rate', 'restaurant_receipt_width']);
        });
        Schema::table('sale_payments', function (Blueprint $table) {
            $table->dropIndex(['business_id', 'order_bill_id']);
            $table->dropColumn('order_bill_id');
        });
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn(['modifiers', 'notes', 'guest_number']);
        });
        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex(['business_id', 'order_type']);
            $table->dropIndex(['business_id', 'kitchen_order_id']);
            $table->dropColumn([
                'kitchen_order_id', 'restaurant_table_id', 'order_type', 'waiter_id',
                'service_charge_amount', 'delivery_fee',
            ]);
        });
        Schema::dropIfExists('restaurant_order_events');
        Schema::dropIfExists('waiter_assignments');
        Schema::dropIfExists('kitchen_ticket_items');
        Schema::dropIfExists('kitchen_tickets');
        Schema::dropIfExists('kitchen_order_items');
        Schema::table('kitchen_orders', function (Blueprint $table) {
            $table->dropUnique(['business_id', 'order_number']);
            $table->dropIndex(['business_id', 'branch_id', 'order_type']);
            $table->dropIndex(['business_id', 'bill_status']);
            $table->dropColumn([
                'order_number', 'customer_id', 'delivery_instructions', 'delivery_staff_id',
                'delivery_fee', 'subtotal', 'discount_total', 'service_charge_rate',
                'service_charge_amount', 'tax_total', 'total', 'paid_total', 'due_total',
                'bill_status', 'bill_finalized_at', 'served_at', 'cancelled_at',
                'cancellation_reason', 'kot_sequence', 'merged_into_order_id', 'updated_by',
            ]);
        });
        Schema::table('restaurant_tables', function (Blueprint $table) {
            $table->dropIndex(['business_id', 'branch_id', 'status']);
            $table->dropIndex(['restaurant_table_section_id']);
            $table->dropColumn([
                'restaurant_table_section_id', 'table_number', 'description', 'is_active',
                'reserved_at', 'reservation_note',
            ]);
        });
        Schema::dropIfExists('restaurant_table_sections');
    }
};
