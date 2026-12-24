<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('slug', 140);
            $table->string('description')->nullable();
            $table->string('logo_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['business_id', 'name']);
            $table->unique(['business_id', 'slug']);
            $table->unique(['business_id', 'id']);
        });

        Schema::create('product_attribute_definitions', function (Blueprint $table) {
            $table->id();
            // Null business_id means a shared global definition managed by Platform Admin.
            $table->unsignedBigInteger('business_id')->nullable();
            $table->string('name', 100);
            $table->string('slug', 120);
            $table->string('input_type', 20)->default('text');
            $table->json('options')->nullable();
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['business_id', 'slug']);
            $table->index('business_id');
        });

        Schema::create('product_attribute_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('attribute_definition_id');
            $table->string('value', 500)->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'attribute_definition_id'], 'product_attribute_values_unique');
            $table->index(['business_id', 'product_id']);
            $table->foreign('attribute_definition_id')->references('id')->on('product_attribute_definitions')->cascadeOnDelete();
            $table->foreign(['business_id', 'product_id'])
                ->references(['business_id', 'id'])->on('products')->cascadeOnDelete();
        });

        Schema::create('product_bundles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('bundle_product_id');
            $table->unsignedBigInteger('component_product_id');
            $table->decimal('quantity', 15, 3)->default(1);
            $table->timestamps();

            $table->unique(['business_id', 'bundle_product_id', 'component_product_id'], 'product_bundles_unique');
            $table->foreign(['business_id', 'bundle_product_id'])
                ->references(['business_id', 'id'])->on('products')->cascadeOnDelete();
            $table->foreign(['business_id', 'component_product_id'])
                ->references(['business_id', 'id'])->on('products')->cascadeOnDelete();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedBigInteger('brand_id')->nullable()->after('category_id');
            $table->unsignedBigInteger('business_type_id')->nullable()->after('brand_id');
            $table->unsignedBigInteger('supplier_id')->nullable()->after('business_type_id');
            $table->string('product_type', 30)->default('standard')->after('unit');
            $table->decimal('wholesale_price', 12, 2)->nullable()->after('selling_price');
            $table->decimal('min_selling_price', 12, 2)->nullable()->after('wholesale_price');
            $table->boolean('is_discount_eligible')->default(true)->after('tax_rate');
            $table->boolean('is_tax_exempt')->default(false)->after('is_discount_eligible');
            $table->boolean('track_stock')->default(true)->after('is_tax_exempt');
            $table->decimal('max_stock', 15, 3)->nullable()->after('low_stock_threshold');
            $table->tinyInteger('warranty_months')->nullable()->after('max_stock');

            $table->index(['business_id', 'brand_id']);
            $table->index(['business_id', 'product_type']);
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['business_id', 'brand_id']);
            $table->dropIndex(['business_id', 'product_type']);
            $table->dropColumn([
                'brand_id', 'business_type_id', 'supplier_id', 'product_type', 'wholesale_price',
                'min_selling_price', 'is_discount_eligible', 'is_tax_exempt', 'track_stock',
                'max_stock', 'warranty_months',
            ]);
        });

        Schema::dropIfExists('product_bundles');
        Schema::dropIfExists('product_attribute_values');
        Schema::dropIfExists('product_attribute_definitions');
        Schema::dropIfExists('brands');
    }
};
