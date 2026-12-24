<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $query = DB::table('product_variants');

        if (Schema::hasColumn('product_variants', 'deleted_at')) {
            $query->whereNull('deleted_at');
        }

        $duplicates = $query
            ->select('product_id', DB::raw("COALESCE(size, '') as size"), DB::raw("COALESCE(color, '') as color"), DB::raw('COUNT(*) as duplicate_count'))
            ->groupBy('product_id', DB::raw("COALESCE(size, '')"), DB::raw("COALESCE(color, '')"))
            ->having('duplicate_count', '>', 1)
            ->get();

        if ($duplicates->isNotEmpty()) {
            throw new \RuntimeException(
                'Duplicate product variants would collide after normalizing NULL size or color to an empty string. Run php artisan variants:merge-duplicates --force first.'
            );
        }

        DB::table('product_variants')->whereNull('size')->update(['size' => '']);
        DB::table('product_variants')->whereNull('color')->update(['color' => '']);

        Schema::table('product_variants', function (Blueprint $table) {
            $table->string('size', 40)->nullable(false)->default('')->change();
            $table->string('color', 40)->nullable(false)->default('')->change();
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->string('size', 40)->nullable()->default(null)->change();
            $table->string('color', 40)->nullable()->default(null)->change();
        });
    }
};