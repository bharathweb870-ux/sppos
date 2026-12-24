<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $variants = DB::table('product_variants')->get();

        foreach ($variants as $variant) {
            $hasRows = DB::table('product_variant_stocks')
                ->where('product_variant_id', $variant->id)
                ->exists();

            if (! $hasRows) {
                $branchId = DB::table('branches')
                    ->where('business_id', $variant->business_id)
                    ->orderByDesc('is_default')
                    ->orderBy('id')
                    ->value('id');

                if ($branchId !== null) {
                    DB::table('product_variant_stocks')->insert([
                        'business_id' => $variant->business_id,
                        'branch_id' => $branchId,
                        'product_variant_id' => $variant->id,
                        'quantity' => $variant->stock_quantity ?? 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            $sum = (string) DB::table('product_variant_stocks')
                ->where('product_variant_id', $variant->id)
                ->sum('quantity');

            DB::table('product_variants')
                ->where('id', $variant->id)
                ->update(['stock_quantity' => $sum]);
        }
    }

    public function down(): void
    {
        // No safe automatic reversal; leave branch rows in place.
    }
};