<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 100)->unique();
            $table->string('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('pos_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80)->unique();
            $table->string('name', 120);
            $table->string('description')->nullable();
            $table->string('layout_key', 80)->default('standard_grid');
            $table->json('default_modules')->nullable();
            $table->json('default_attributes')->nullable();
            $table->json('default_units')->nullable();
            $table->string('receipt_format', 10)->default('80mm');
            $table->string('inventory_mode', 30)->default('standard');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('business_types', function (Blueprint $table) {
            $table->foreignId('business_category_id')
                ->nullable()
                ->after('slug')
                ->constrained('business_categories')
                ->nullOnDelete();
            $table->foreignId('pos_template_id')
                ->nullable()
                ->after('business_category_id')
                ->constrained('pos_templates')
                ->nullOnDelete();

            $table->index('business_category_id');
            $table->index('pos_template_id');
        });
    }

    public function down(): void
    {
        Schema::table('business_types', function (Blueprint $table) {
            $table->dropForeign(['business_category_id']);
            $table->dropForeign(['pos_template_id']);
        });

        Schema::table('business_types', function (Blueprint $table) {
            $table->dropColumn(['business_category_id', 'pos_template_id']);
        });

        Schema::dropIfExists('pos_templates');
        Schema::dropIfExists('business_categories');
    }
};
