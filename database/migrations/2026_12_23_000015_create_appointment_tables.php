<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('category', 80)->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('duration_minutes')->default(30);
            $table->decimal('price', 12, 2)->default(0);
            $table->decimal('deposit_amount', 12, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['business_id', 'name']);
        });

        Schema::create('appointment_staff', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('display_name', 150)->nullable();
            $table->string('color', 20)->nullable();
            $table->text('skills')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['business_id', 'user_id']);
        });

        Schema::create('appointment_staff_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('appointment_staff_id')->constrained('appointment_staff')->cascadeOnDelete();
            $table->foreignId('appointment_service_id')->constrained('appointment_services')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['appointment_staff_id', 'appointment_service_id'], 'appt_staff_svc_unique');
        });

        Schema::create('appointment_working_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('appointment_staff_id')->constrained('appointment_staff')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->tinyInteger('day_of_week'); // 0-6
            $table->time('start_time');
            $table->time('end_time');
            $table->timestamps();
        });

        Schema::create('appointment_breaks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('appointment_staff_id')->constrained('appointment_staff')->cascadeOnDelete();
            $table->date('break_date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('reason', 150)->nullable();
            $table->timestamps();
        });

        Schema::create('appointment_leave', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('appointment_staff_id')->constrained('appointment_staff')->cascadeOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('reason', 150)->nullable();
            $table->timestamps();
        });

        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('appointment_staff_id')->constrained('appointment_staff')->cascadeOnDelete();
            $table->foreignId('appointment_service_id')->nullable()->constrained('appointment_services')->nullOnDelete();
            $table->dateTime('start_at');
            $table->dateTime('end_at');
            $table->unsignedInteger('duration_minutes')->default(30);
            $table->string('status', 30)->default('booked');
            $table->decimal('price', 12, 2)->default(0);
            $table->decimal('deposit_amount', 12, 2)->default(0);
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->dateTime('no_show_at')->nullable();
            $table->unsignedBigInteger('rescheduled_from')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'appointment_staff_id', 'start_at']);
            $table->index(['business_id', 'branch_id', 'start_at']);
        });

        Schema::create('appointment_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('appointment_id')->constrained('appointments')->cascadeOnDelete();
            $table->string('channel', 30)->default('email');
            $table->dateTime('scheduled_at');
            $table->dateTime('sent_at')->nullable();
            $table->string('status', 20)->default('pending');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_reminders');
        Schema::dropIfExists('appointments');
        Schema::dropIfExists('appointment_leave');
        Schema::dropIfExists('appointment_breaks');
        Schema::dropIfExists('appointment_working_hours');
        Schema::dropIfExists('appointment_staff_services');
        Schema::dropIfExists('appointment_staff');
        Schema::dropIfExists('appointment_services');
    }
};
