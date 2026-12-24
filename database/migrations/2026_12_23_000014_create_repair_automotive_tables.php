<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repair_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('device_type', 60);
            $table->string('brand', 80)->nullable();
            $table->string('model', 120)->nullable();
            $table->string('serial_imei', 120)->nullable();
            $table->string('condition', 60)->nullable();
            $table->string('accessories', 255)->nullable();
            $table->text('complaint')->nullable();
            $table->text('physical_notes')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('expected_completion_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'customer_id']);
            $table->foreign('customer_id')->references('id')->on('customers')->nullOnDelete();
        });

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('registration_number', 60);
            $table->string('make', 80)->nullable();
            $table->string('model', 120)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('vehicle_type', 60)->nullable();
            $table->unsignedInteger('odometer')->nullable();
            $table->string('vin', 60)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'customer_id']);
            $table->unique(['business_id', 'registration_number']);
            $table->foreign('customer_id')->references('id')->on('customers')->nullOnDelete();
        });

        Schema::create('repair_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->string('job_number', 40);
            $table->unsignedBigInteger('repair_device_id')->nullable();
            $table->unsignedBigInteger('vehicle_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('assigned_employee_id')->nullable();
            $table->string('job_type', 30)->default('device'); // device, vehicle
            $table->text('diagnosis')->nullable();
            $table->text('customer_complaint')->nullable();
            $table->string('estimate_status', 20)->default('pending'); // pending, sent, approved, rejected
            $table->decimal('labour_total', 14, 2)->default(0);
            $table->decimal('parts_total', 14, 2)->default(0);
            $table->decimal('additional_charges', 14, 2)->default(0);
            $table->decimal('discount_total', 14, 2)->default(0);
            $table->decimal('tax_total', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->decimal('paid_total', 14, 2)->default(0);
            $table->decimal('due_total', 14, 2)->default(0);
            $table->string('status', 30)->default('received');
            $table->integer('warranty_months')->default(0);
            $table->date('warranty_start')->nullable();
            $table->date('warranty_end')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason', 255)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'job_number']);
            $table->index(['business_id', 'branch_id']);
            $table->index(['business_id', 'status']);
            $table->index(['business_id', 'customer_id']);
            $table->foreign('branch_id')->references('id')->on('branches')->cascadeOnDelete();
            $table->foreign('repair_device_id')->references('id')->on('repair_devices')->nullOnDelete();
            $table->foreign('vehicle_id')->references('id')->on('vehicles')->nullOnDelete();
            $table->foreign('customer_id')->references('id')->on('customers')->nullOnDelete();
            $table->foreign('assigned_employee_id')->references('id')->on('employees')->nullOnDelete();
        });

        Schema::create('repair_job_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('repair_job_id');
            $table->string('type', 20)->default('labour'); // labour, part
            $table->string('description', 255);
            $table->unsignedBigInteger('product_id')->nullable();
            $table->decimal('quantity', 15, 3)->default(1);
            $table->decimal('unit_price', 14, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->boolean('deducted')->default(false);
            $table->timestamps();

            $table->index(['business_id', 'repair_job_id']);
            $table->foreign('repair_job_id')->references('id')->on('repair_jobs')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->nullOnDelete();
        });

        Schema::create('repair_job_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('repair_job_id');
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->unsignedBigInteger('changed_by')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['business_id', 'repair_job_id']);
            $table->foreign('repair_job_id')->references('id')->on('repair_jobs')->cascadeOnDelete();
        });

        Schema::create('repair_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('repair_job_id');
            $table->decimal('amount', 14, 2);
            $table->string('method', 40)->default('cash');
            $table->string('reference', 120)->nullable();
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'repair_job_id']);
            $table->foreign('repair_job_id')->references('id')->on('repair_jobs')->cascadeOnDelete();
        });

        Schema::create('repair_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('repair_job_id');
            $table->string('path', 255);
            $table->string('type', 40)->default('attachment');
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'repair_job_id']);
            $table->foreign('repair_job_id')->references('id')->on('repair_jobs')->cascadeOnDelete();
        });

        Schema::create('repair_warranty_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('repair_job_id');
            $table->date('claim_date');
            $table->text('description')->nullable();
            $table->string('status', 20)->default('open'); // open, approved, rejected, resolved
            $table->unsignedBigInteger('handled_by')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'repair_job_id']);
            $table->foreign('repair_job_id')->references('id')->on('repair_jobs')->cascadeOnDelete();
        });

        Schema::create('vehicle_service_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('vehicle_id');
            $table->unsignedBigInteger('repair_job_id')->nullable();
            $table->date('service_date');
            $table->unsignedInteger('odometer')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'vehicle_id']);
            $table->foreign('vehicle_id')->references('id')->on('vehicles')->cascadeOnDelete();
            $table->foreign('repair_job_id')->references('id')->on('repair_jobs')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_service_history');
        Schema::dropIfExists('repair_warranty_claims');
        Schema::dropIfExists('repair_attachments');
        Schema::dropIfExists('repair_payments');
        Schema::dropIfExists('repair_job_status_history');
        Schema::dropIfExists('repair_job_items');
        Schema::dropIfExists('repair_jobs');
        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('repair_devices');
    }
};
