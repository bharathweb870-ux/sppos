<?php

namespace Tests\Feature\Business;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\ModuleManager;
use App\Services\VariantGenerator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class VariantIndexTest extends PosTestCase
{
    public function test_active_variant_unique_rejects_second_active_row(): void
    {
        $product = $this->makeProduct('Shirt', 100.00);

        DB::table('product_variants')->insert([
            'business_id' => $this->business->id,
            'product_id' => $product->id,
            'size' => 'M',
            'color' => 'Red',
            'sku' => 'V-1',
            'stock_quantity' => 0,
            'price_adjustment' => 0,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->expectException(QueryException::class);

        DB::table('product_variants')->insert([
            'business_id' => $this->business->id,
            'product_id' => $product->id,
            'size' => 'M',
            'color' => 'Red',
            'sku' => 'V-2',
            'stock_quantity' => 0,
            'price_adjustment' => 0,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_soft_deleted_variant_frees_active_unique_key(): void
    {
        $product = $this->makeProduct('Shirt', 100.00);

        $id = DB::table('product_variants')->insertGetId([
            'business_id' => $this->business->id,
            'product_id' => $product->id,
            'size' => 'M',
            'color' => 'Red',
            'sku' => 'V-1',
            'stock_quantity' => 0,
            'price_adjustment' => 0,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('product_variants')
            ->where('id', $id)
            ->update(['deleted_at' => now(), 'merged_into_variant_id' => null]);

        DB::table('product_variants')->insert([
            'business_id' => $this->business->id,
            'product_id' => $product->id,
            'size' => 'M',
            'color' => 'Red',
            'sku' => 'V-2',
            'stock_quantity' => 0,
            'price_adjustment' => 0,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame(2, DB::table('product_variants')->where('product_id', $product->id)->count());
    }

    public function test_null_size_and_color_are_normalized_and_not_duplicated(): void
    {
        $this->switchBusinessType('clothing-store');
        app(ModuleManager::class)->enable($this->business->id, 'clothing');

        $product = $this->makeProduct('Shirt', 100.00);

        $this->actingAs($this->owner)->post('/variants', [
            'product_id' => $product->id,
            'size' => null,
            'color' => null,
        ])->assertRedirect(route('variants.index'));

        $variant = ProductVariant::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('product_id', $product->id)
            ->firstOrFail();

        $this->assertSame('', (string) $variant->size);
        $this->assertSame('', (string) $variant->color);

        $countBefore = ProductVariant::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('product_id', $product->id)
            ->count();

        try {
            $this->actingAs($this->owner)->post('/variants', [
                'product_id' => $product->id,
                'size' => null,
                'color' => null,
            ]);
        } catch (\Throwable $e) {
        }

        $countAfter = ProductVariant::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('product_id', $product->id)
            ->count();

        $this->assertSame($countBefore, $countAfter);
    }

    public function test_variant_generator_does_not_duplicate_existing_combination(): void
    {
        $this->switchBusinessType('clothing-store');
        app(ModuleManager::class)->enable($this->business->id, 'clothing');

        $product = $this->makeProduct('Shirt', 100.00);

        app(VariantGenerator::class)->generate($product, ['Size' => ['M']], [
            'stock_quantity' => 2,
        ]);

        app(VariantGenerator::class)->generate($product, ['Size' => ['M']], [
            'stock_quantity' => 9,
        ]);

        $count = ProductVariant::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('product_id', $product->id)
            ->where('size', 'M')
            ->where('color', '')
            ->count();

        $this->assertSame(1, $count);
    }
}
