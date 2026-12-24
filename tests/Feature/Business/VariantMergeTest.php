<?php

namespace Tests\Feature\Business;

use App\Models\ProductVariant;
use App\Models\ProductVariantStock;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;

class VariantMergeTest extends PosTestCase
{
    private function seedDuplicates(): array
    {
        if (\Illuminate\Support\Facades\Schema::hasIndex('product_variants', 'product_variants_active_variant_key_unique')) {
            \Illuminate\Support\Facades\Schema::table('product_variants', function ($table) {
                $table->dropUnique('product_variants_active_variant_key_unique');
            });
        }

        $product = $this->makeProduct('Shirt', 100.00);

        $keeperId = DB::table('product_variants')->insertGetId([
            'business_id' => $this->business->id,
            'product_id' => $product->id,
            'size' => 'M',
            'color' => 'Red',
            'sku' => 'KEEPER-SKU',
            'stock_quantity' => 2,
            'price_adjustment' => 0,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $duplicateId = DB::table('product_variants')->insertGetId([
            'business_id' => $this->business->id,
            'product_id' => $product->id,
            'size' => 'M',
            'color' => 'Red',
            'sku' => 'DUPLICATE-SKU',
            'stock_quantity' => 3,
            'price_adjustment' => 0,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([$keeperId => 2, $duplicateId => 3] as $variantId => $quantity) {
            ProductVariantStock::query()->updateOrCreate(
                [
                    'branch_id' => $this->mainBranch->id,
                    'product_variant_id' => $variantId,
                ],
                [
                    'business_id' => $this->business->id,
                    'quantity' => $quantity,
                ]
            );
        }

        return [$product, $keeperId, $duplicateId];
    }

    public function test_merge_dry_run_changes_nothing(): void
    {
        [$product, $keeperId, $duplicateId] = $this->seedDuplicates();

        $duplicateBefore = ProductVariant::withTrashed()->find($duplicateId);

        $this->artisan('variants:merge-duplicates')
            ->expectsOutputToContain('Dry run')
            ->assertSuccessful();

        $duplicateAfter = ProductVariant::withTrashed()->find($duplicateId);

        $this->assertNull($duplicateBefore->deleted_at);
        $this->assertNull($duplicateAfter->deleted_at);
        $this->assertSame($keeperId, (int) DB::table('product_variants')->where('id', $keeperId)->value('id'));
    }

    public function test_merge_force_merges_and_is_idempotent(): void
    {
        [$product, $keeperId, $duplicateId] = $this->seedDuplicates();

        $this->artisan('variants:merge-duplicates --force')->assertSuccessful();

        $duplicate = ProductVariant::withTrashed()->find($duplicateId);
        $this->assertNotNull($duplicate->deleted_at);
        $this->assertSame($keeperId, (int) $duplicate->merged_into_variant_id);

        $keeperStock = ProductVariantStock::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('branch_id', $this->mainBranch->id)
            ->where('product_variant_id', $keeperId)
            ->firstOrFail();

        $duplicateStock = ProductVariantStock::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('branch_id', $this->mainBranch->id)
            ->where('product_variant_id', $duplicateId)
            ->firstOrFail();

        $this->assertSame('5.000', number_format((float) $keeperStock->quantity, 3, '.', ''));
        $this->assertSame('0.000', number_format((float) $duplicateStock->quantity, 3, '.', ''));

        $movement = StockMovement::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('type', 'variant_merge')
            ->where('product_variant_id', $keeperId)
            ->firstOrFail();

        $this->assertSame($duplicateId, (int) $movement->reference_id);

        $this->artisan('variants:merge-duplicates --force')
            ->expectsOutputToContain('No duplicate product variants found.')
            ->assertSuccessful();
    }

    public function test_cart_checkout_using_merged_variant_resolves_to_keeper(): void
    {
        app(\App\Services\ModuleManager::class)->enable($this->business->id, 'clothing');

        [$product, $keeperId, $duplicateId] = $this->seedDuplicates();

        $this->artisan('variants:merge-duplicates --force')->assertSuccessful();

        $this->addStock($product, 10);

        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);

        session(['pos_cart' => [
            'items' => [$product->id.':'.$duplicateId => [
                'product_id' => $product->id,
                'quantity' => 1,
                'discount' => 0,
                'variant_id' => $duplicateId,
                'serial_ids' => [],
            ]],
            'customer_id' => null,
            'key' => (string) \Illuminate\Support\Str::uuid(),
        ]]);

        $this->actingAs($cashier)->post('/pos/checkout', [
            'payments' => [['method' => 'cash', 'amount' => 100]],
        ])->assertRedirect();

        $sale = Sale::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->firstOrFail();

        $item = $sale->items()->withoutGlobalScope('business')->firstOrFail();
        $this->assertSame($duplicateId, (int) $item->variant_id);

        $keeperStock = ProductVariantStock::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('branch_id', $this->mainBranch->id)
            ->where('product_variant_id', $keeperId)
            ->firstOrFail();

        $this->assertSame('4.000', number_format((float) $keeperStock->quantity, 3, '.', ''));
    }

    public function test_refund_restock_uses_keeper_stock(): void
    {
        app(\App\Services\ModuleManager::class)->enable($this->business->id, 'clothing');

        [$product, $keeperId, $duplicateId] = $this->seedDuplicates();

        $this->artisan('variants:merge-duplicates --force')->assertSuccessful();

        $this->addStock($product, 10);

        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);

        session(['pos_cart' => [
            'items' => [$product->id.':'.$duplicateId => [
                'product_id' => $product->id,
                'quantity' => 2,
                'discount' => 0,
                'variant_id' => $duplicateId,
                'serial_ids' => [],
            ]],
            'customer_id' => null,
            'key' => (string) \Illuminate\Support\Str::uuid(),
        ]]);

        $this->actingAs($cashier)->post('/pos/checkout', [
            'payments' => [['method' => 'cash', 'amount' => 200]],
        ])->assertRedirect();

        $sale = Sale::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->firstOrFail();

        $item = $sale->items()->withoutGlobalScope('business')->firstOrFail();

        $this->actingAs($this->owner)->post('/sales/'.$sale->id.'/refund', [
            'items' => [$item->id => 2],
            'method' => 'card',
            'restock' => '1',
        ])->assertRedirect(route('sales.show', $sale));

        $keeperStock = ProductVariantStock::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('branch_id', $this->mainBranch->id)
            ->where('product_variant_id', $keeperId)
            ->firstOrFail();

        $this->assertSame('5.000', number_format((float) $keeperStock->quantity, 3, '.', ''));
    }

    public function test_sale_history_keeps_original_sku_snapshot(): void
    {
        [$product, $keeperId, $duplicateId] = $this->seedDuplicates();

        $sale = new Sale([
            'branch_id' => $this->mainBranch->id,
            'user_id' => $this->owner->id,
            'invoice_number' => 'INV-SNAP',
            'status' => Sale::STATUS_COMPLETED,
            'subtotal' => '100.00',
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'total' => '100.00',
            'paid_total' => '100.00',
            'due_total' => '0.00',
            'change_amount' => '0.00',
            'refunded_total' => '0.00',
            'sold_at' => now(),
        ]);
        $sale->business_id = $this->business->id;
        $sale->save();

        $item = new SaleItem([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'variant_id' => $duplicateId,
            'product_name' => $product->name.' (M Red)',
            'sku' => 'DUPLICATE-SKU',
            'unit' => $product->unit,
            'unit_price' => '100.00',
            'quantity' => '1.000',
            'line_subtotal' => '100.00',
            'discount_amount' => '0.00',
            'tax_rate' => '0.00',
            'tax_amount' => '0.00',
            'line_total' => '100.00',
            'serial_ids' => [],
        ]);
        $item->business_id = $this->business->id;
        $item->save();

        $this->artisan('variants:merge-duplicates --force')->assertSuccessful();

        $item->refresh();
        $this->assertSame('DUPLICATE-SKU', (string) $item->sku);
    }
}
