<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_asset_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'name']);
        });

        Schema::create('rental_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->foreignId('category_id')->nullable()->constrained('rental_asset_categories')->nullOnDelete();
            $table->string('asset_code', 60);
            $table->string('name', 150);
            $table->string('serial_number', 120)->nullable();
            $table->text('description')->nullable();
            $table->decimal('hourly_rate', 12, 2)->default(0);
            $table->decimal('daily_rate', 12, 2)->default(0);
            $table->decimal('weekly_rate', 12, 2)->default(0);
            $table->decimal('monthly_rate', 12, 2)->default(0);
            $table->decimal('deposit_amount', 12, 2)->default(0);
            $table->string('status', 30)->default('available'); // available, rented, maintenance, retired
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'asset_code']);
        });

        Schema::create('rental_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('rental_asset_id')->constrained('rental_assets')->cascadeOnDelete();
            $table->dateTime('start_at');
            $table->dateTime('end_at');
            $table->string('rate_type', 20)->default('daily'); // hourly, daily, weekly, monthly
            $table->decimal('rate', 12, 2)->default(0);
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('rental_total', 12, 2)->default(0);
            $table->decimal('deposit_amount', 12, 2)->default(0);
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->string('status', 30)->default('reserved'); // reserved, checked_out, returned, cancelled
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->dateTime('checked_out_at')->nullable();
            $table->dateTime('returned_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'rental_asset_id', 'start_at']);
        });

        Schema::create('rental_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('rental_booking_id')->constrained('rental_bookings')->cascadeOnDelete();
            $table->dateTime('returned_at');
            $table->string('condition_in', 60)->nullable();
            $table->decimal('damage_charges', 12, 2)->default(0);
            $table->decimal('late_fee', 12, 2)->default(0);
            $table->decimal('deposit_refund', 12, 2)->default(0);
            $table->decimal('final_total', 12, 2)->default(0);
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('processed_by')->nullable();
            $table->timestamps();
        });

        Schema::create('rental_agreements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('rental_booking_id')->constrained('rental_bookings')->cascadeOnDelete();
            $table->longText('terms')->nullable();
            $table->dateTime('signed_at')->nullable();
            $table->unsignedBigInteger('signed_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_agreements');
        Schema::dropIfExists('rental_returns');
        Schema::dropIfExists('rental_bookings');
        Schema::dropIfExists('rental_assets');
        Schema::dropIfExists('rental_asset_categories');
    }
};
