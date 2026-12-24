<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->json('attributes')->nullable()->after('color');
            $table->decimal('selling_price', 12, 2)->nullable()->after('price_adjustment');
            $table->decimal('cost_price', 12, 2)->nullable()->after('selling_price');
            $table->decimal('reorder_level', 12, 3)->nullable()->after('stock_quantity');
            $table->boolean('is_active')->default(true)->after('reorder_level');
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropColumn(['attributes', 'selling_price', 'cost_price', 'reorder_level', 'is_active']);
        });
    }
};