<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('module_compatibilities', function (Blueprint $table) {
            $table->id();
            $table->string('module_key', 60);
            $table->unsignedBigInteger('business_type_id');
            $table->boolean('is_compatible')->default(true);
            $table->timestamps();

            $table->unique(['module_key', 'business_type_id']);
            $table->foreign('business_type_id')->references('id')->on('business_types')->cascadeOnDelete();
        });

        Schema::create('product_import_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('filename', 255)->nullable();
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->unsignedInteger('updated_rows')->default(0);
            $table->unsignedInteger('error_rows')->default(0);
            $table->json('errors')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_import_logs');
        Schema::dropIfExists('module_compatibilities');
    }
};
