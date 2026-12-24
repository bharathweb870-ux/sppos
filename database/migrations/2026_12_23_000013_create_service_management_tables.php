<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_catalogue', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('code', 40)->nullable();
            $table->string('name', 150);
            $table->string('category', 80)->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('duration_minutes')->default(60);
            $table->decimal('base_price', 14, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['business_id', 'is_active']);
            $table->unique(['business_id', 'code']);
        });

        Schema::create('service_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('branch_id');
            $table->string('job_number', 40);
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('service_id')->nullable();
            $table->string('job_type', 40)->default('service'); // service, cleaning
            $table->text('description')->nullable();
            $table->text('address')->nullable();
            $table->string('priority', 20)->default('normal');
            $table->timestamp('scheduled_at')->nullable();
            $table->unsignedBigInteger('assigned_employee_id')->nullable();
            $table->decimal('estimated_cost', 14, 2)->default(0);
            $table->decimal('labour_total', 14, 2)->default(0);
            $table->decimal('materials_total', 14, 2)->default(0);
            $table->decimal('additional_charges', 14, 2)->default(0);
            $table->decimal('discount_total', 14, 2)->default(0);
            $table->decimal('tax_total', 14, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->decimal('paid_total', 14, 2)->default(0);
            $table->decimal('due_total', 14, 2)->default(0);
            $table->string('status', 30)->default('new');
            $table->text('notes')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'job_number']);
            $table->index(['business_id', 'branch_id']);
            $table->index(['business_id', 'status']);
            $table->index(['business_id', 'customer_id']);
            $table->foreign('branch_id')->references('id')->on('branches')->cascadeOnDelete();
            $table->foreign('customer_id')->references('id')->on('customers')->nullOnDelete();
            $table->foreign('service_id')->references('id')->on('service_catalogue')->nullOnDelete();
            $table->foreign('assigned_employee_id')->references('id')->on('employees')->nullOnDelete();
        });

        Schema::create('service_job_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('service_job_id');
            $table->string('type', 20)->default('labour'); // labour, material, charge
            $table->string('description', 255);
            $table->unsignedBigInteger('product_id')->nullable();
            $table->decimal('quantity', 15, 3)->default(1);
            $table->decimal('unit_price', 14, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('total', 14, 2)->default(0);
            $table->timestamps();

            $table->index(['business_id', 'service_job_id']);
            $table->foreign('service_job_id')->references('id')->on('service_jobs')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->nullOnDelete();
        });

        Schema::create('service_job_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('service_job_id');
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->unsignedBigInteger('changed_by')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['business_id', 'service_job_id']);
            $table->foreign('service_job_id')->references('id')->on('service_jobs')->cascadeOnDelete();
        });

        Schema::create('service_job_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('service_job_id');
            $table->decimal('amount', 14, 2);
            $table->string('method', 40)->default('cash');
            $table->string('reference', 120)->nullable();
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'service_job_id']);
            $table->foreign('service_job_id')->references('id')->on('service_jobs')->cascadeOnDelete();
        });

        Schema::create('service_job_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('service_job_id');
            $table->string('path', 255);
            $table->string('type', 40)->default('attachment'); // before, after, document
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'service_job_id']);
            $table->foreign('service_job_id')->references('id')->on('service_jobs')->cascadeOnDelete();
        });

        Schema::create('service_job_cleaning_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('service_job_id')->unique();
            $table->string('job_type', 60)->nullable(); // regular, deep, move-out, etc.
            $table->string('site_name', 150)->nullable();
            $table->text('site_address')->nullable();
            $table->string('property_type', 60)->nullable();
            $table->decimal('area_size', 10, 2)->nullable();
            $table->unsignedBigInteger('team_lead_employee_id')->nullable();
            $table->json('team_member_ids')->nullable();
            $table->string('recurring_rule', 60)->nullable(); // none, daily, weekly, monthly
            $table->date('recurring_until')->nullable();
            $table->json('checklist')->nullable();
            $table->timestamps();

            $table->foreign('service_job_id')->references('id')->on('service_jobs')->cascadeOnDelete();
            $table->foreign('team_lead_employee_id')->references('id')->on('employees')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_job_cleaning_details');
        Schema::dropIfExists('service_job_attachments');
        Schema::dropIfExists('service_job_payments');
        Schema::dropIfExists('service_job_status_history');
        Schema::dropIfExists('service_job_items');
        Schema::dropIfExists('service_jobs');
        Schema::dropIfExists('service_catalogue');
    }
};
