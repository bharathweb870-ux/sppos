<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_recipes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id');
            $table->string('name', 150)->nullable();
            $table->decimal('yield_quantity', 15, 3)->default(1);
            $table->unsignedBigInteger('yield_unit_id')->nullable();
            $table->string('deduct_timing', 30)->default('at_sale');
            $table->boolean('is_active')->default(true);
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'product_id']);
            $table->unique(['business_id', 'id']);
            $table->foreign(['business_id', 'product_id'])
                ->references(['business_id', 'id'])->on('products')->cascadeOnDelete();
        });

        Schema::create('recipe_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('product_recipe_id');
            $table->unsignedBigInteger('ingredient_product_id');
            $table->decimal('quantity', 15, 3);
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['product_recipe_id', 'ingredient_product_id'], 'recipe_items_unique');
            $table->foreign('product_recipe_id')->references('id')->on('product_recipes')->cascadeOnDelete();
            $table->foreign(['business_id', 'ingredient_product_id'])
                ->references(['business_id', 'id'])->on('products')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recipe_items');
        Schema::dropIfExists('product_recipes');
    }
};
