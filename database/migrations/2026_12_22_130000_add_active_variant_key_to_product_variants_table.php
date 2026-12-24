<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicateGroups = DB::table('product_variants')
            ->select('product_id', 'size', 'color', DB::raw('COUNT(*) as duplicate_count'))
            ->whereNull('deleted_at')
            ->groupBy('product_id', 'size', 'color')
            ->having('duplicate_count', '>', 1)
            ->get();

        if ($duplicateGroups->isNotEmpty()) {
            throw new RuntimeException(
                'Active product variants would collide after adding active_variant_key. Run php artisan variants:merge-duplicates --force first.'
            );
        }

        $driver = DB::getDriverName();
        $expression = $driver === 'sqlite'
            ? "CASE WHEN deleted_at IS NULL THEN product_id || '|' || size || '|' || color ELSE NULL END"
            : "CASE WHEN deleted_at IS NULL THEN CONCAT(product_id, '|', size, '|', color) ELSE NULL END";

        if (! Schema::hasColumn('product_variants', 'active_variant_key')) {
            DB::statement("ALTER TABLE product_variants ADD COLUMN active_variant_key VARCHAR(255) GENERATED ALWAYS AS ({$expression}) STORED");
        }

        $indexExists = $this->indexExists('product_variants', 'product_variants_active_variant_key_unique');

        if (Schema::hasIndex('product_variants', 'product_variants_product_size_color_unique')) {
            Schema::table('product_variants', function ($table) {
                $table->dropUnique('product_variants_product_size_color_unique');
            });
        }

        if (! $indexExists) {
            Schema::table('product_variants', function ($table) {
                $table->unique('active_variant_key', 'product_variants_active_variant_key_unique');
            });
        }
    }

    public function down(): void
    {
        $conflicts = DB::table('product_variants')
            ->select('product_id', 'size', 'color', DB::raw('COUNT(*) as duplicate_count'))
            ->groupBy('product_id', 'size', 'color')
            ->having('duplicate_count', '>', 1)
            ->get();

        if ($conflicts->isNotEmpty()) {
            throw new RuntimeException(
                'Cannot restore product_variants_product_size_color_unique because soft-deleted rows conflict. Remove or resolve the conflicts first.'
            );
        }

        if (Schema::hasIndex('product_variants', 'product_variants_active_variant_key_unique')) {
            Schema::table('product_variants', function ($table) {
                $table->dropUnique('product_variants_active_variant_key_unique');
            });
        }

        if (Schema::hasColumn('product_variants', 'active_variant_key')) {
            Schema::table('product_variants', function ($table) {
                $table->dropColumn('active_variant_key');
            });
        }

        if (! Schema::hasIndex('product_variants', 'product_variants_product_size_color_unique')) {
            Schema::table('product_variants', function ($table) {
                $table->unique(['product_id', 'size', 'color'], 'product_variants_product_size_color_unique');
            });
        }
    }

    private function indexExists(string $table, string $index): bool
    {
        try {
            return Schema::hasIndex($table, $index);
        } catch (\Throwable $e) {
            return false;
        }
    }
};
