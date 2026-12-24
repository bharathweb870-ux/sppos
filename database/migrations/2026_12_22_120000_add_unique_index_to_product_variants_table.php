<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicates = DB::table('product_variants')
            ->select('product_id', 'size', 'color', DB::raw('COUNT(*) as duplicate_count'))
            ->groupBy('product_id', 'size', 'color')
            ->having('duplicate_count', '>', 1)
            ->get();

        if ($duplicates->isNotEmpty()) {
            throw new \RuntimeException(
                'Duplicate product variants exist for product_id/size/color. Run php artisan variants:merge-duplicates --force first.'
            );
        }

        Schema::table('product_variants', function (Blueprint $table) {
            $table->unique(['product_id', 'size', 'color'], 'product_variants_product_size_color_unique');
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropUnique('product_variants_product_size_color_unique');
        });
    }
};