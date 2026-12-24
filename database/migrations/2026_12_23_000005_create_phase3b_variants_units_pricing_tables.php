<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            // Null business_id means a shared global unit definition.
            $table->unsignedBigInteger('business_id')->nullable();
            $table->string('name', 80);
            $table->string('abbreviation', 20);
            $table->string('category', 30)->default('count');
            $table->boolean('is_base')->default(false);
            $table->decimal('conversion_factor', 18, 6)->default(1);
            $table->boolean('allows_decimal')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['business_id', 'category']);
            $table->index(['business_id', 'abbreviation']);
        });

        // Seed shared global unit definitions (business_id null).
        $now = now();
        $units = [
            // category, name, abbreviation, base, factor, decimal
            ['count', 'Piece', 'pcs', true, '1', true],
            ['count', 'Dozen', 'dz', false, '12', true],
            ['count', 'Box', 'box', false, '1', true],
            ['count', 'Carton', 'ctn', false, '12', true],
            ['count', 'Pack', 'pack', false, '1', true],
            ['weight', 'Kilogram', 'kg', true, '1', true],
            ['weight', 'Gram', 'g', false, '0.001', true],
            ['volume', 'Litre', 'l', true, '1', true],
            ['volume', 'Millilitre', 'ml', false, '0.001', true],
            ['volume', 'Bottle', 'btl', false, '1', true],
            ['length', 'Metre', 'm', true, '1', true],
            ['length', 'Centimetre', 'cm', false, '0.01', true],
            ['length', 'Roll', 'roll', false, '1', true],
            ['weight', 'Bag', 'bag', false, '1', true],
        ];

        $rows = [];
        foreach ($units as [$category, $name, $abbr, $isBase, $factor, $decimal]) {
            $rows[] = [
                'business_id' => null,
                'name' => $name,
                'abbreviation' => $abbr,
                'category' => $category,
                'is_base' => $isBase,
                'conversion_factor' => $factor,
                'allows_decimal' => $decimal,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('units')->insert($rows);

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedBigInteger('unit_id')->nullable()->after('unit');
            $table->unsignedBigInteger('purchase_unit_id')->nullable()->after('unit_id');
            $table->unsignedBigInteger('selling_unit_id')->nullable()->after('purchase_unit_id');
        });

        Schema::create('product_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('unit_id');
            $table->decimal('conversion_factor', 18, 6);
            $table->boolean('is_purchase')->default(false);
            $table->boolean('is_selling')->default(false);
            $table->boolean('is_base')->default(false);
            $table->timestamps();

            $table->unique(['product_id', 'unit_id']);
            $table->foreign('unit_id')->references('id')->on('units')->restrictOnDelete();
            $table->foreign(['business_id', 'product_id'])
                ->references(['business_id', 'id'])->on('products')->cascadeOnDelete();
        });

        Schema::create('price_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('description')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'name']);
            $table->unique(['business_id', 'id']);
        });

        Schema::create('price_list_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('price_list_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('variant_id')->nullable();
            $table->decimal('min_quantity', 15, 3)->default(1);
            $table->decimal('max_quantity', 15, 3)->nullable();
            $table->decimal('price', 12, 2);
            $table->timestamps();

            $table->index(['business_id', 'price_list_id', 'product_id'], 'price_list_items_lookup');
            $table->foreign(['business_id', 'price_list_id'])
                ->references(['business_id', 'id'])->on('price_lists')->cascadeOnDelete();
            $table->foreign(['business_id', 'product_id'])
                ->references(['business_id', 'id'])->on('products')->cascadeOnDelete();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->unsignedBigInteger('price_list_id')->nullable()->after('customer_group');
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->string('combination_key', 64)->nullable()->after('attributes');
            $table->index(['business_id', 'product_id', 'combination_key'], 'variant_combination_lookup');
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropIndex('variant_combination_lookup');
            $table->dropColumn('combination_key');
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('price_list_id');
        });
        Schema::dropIfExists('price_list_items');
        Schema::dropIfExists('price_lists');
        Schema::dropIfExists('product_units');
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['unit_id', 'purchase_unit_id', 'selling_unit_id']);
        });
        Schema::dropIfExists('units');
    }
};
