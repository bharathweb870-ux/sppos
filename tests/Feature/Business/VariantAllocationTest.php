<?php

namespace Tests\Feature\Business;

use App\Models\Branch;
use App\Models\Business;
use App\Models\ProductVariant;
use App\Models\ProductVariantStock;
use App\Models\StockMovement;
use App\Services\ModuleManager;
use App\Services\VariantGenerator;
use Illuminate\Support\Facades\DB;

class VariantAllocationTest extends PosTestCase
{
    private function makeVariant(): int
    {
        $this->switchBusinessType('clothing-store');
        app(ModuleManager::class)->enable($this->business->id, 'clothing');

        $product = $this->makeProduct('Shirt', 100.00);

        app(VariantGenerator::class)->generate($product, ['Size' => ['M']], [
            'stock_quantity' => 0,
        ]);

        return (int) ProductVariant::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('product_id', $product->id)
            ->value('id');
    }

    private function setStock(int $variantId, float $quantity): void
    {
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

    public function test_default_mode_is_add(): void
    {
        $variantId = $this->makeVariant();
        $this->setStock($variantId, 5);

        $movementCountBefore = StockMovement::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('product_variant_id', $variantId)
            ->count();

        $this->actingAs($this->owner)->post(route('variants.stock.allocate'), [
            'variant_id' => $variantId,
            'branch_id' => $this->mainBranch->id,
            'quantity' => 3,
        ])->assertRedirect(route('variants.index'));

        $stock = ProductVariantStock::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('branch_id', $this->mainBranch->id)
            ->where('product_variant_id', $variantId)
            ->firstOrFail();

        $this->assertSame('8.000', number_format((float) $stock->quantity, 3, '.', ''));

        $movement = StockMovement::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('product_variant_id', $variantId)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('adjustment', $movement->type);
        $this->assertSame($variantId, (int) $movement->product_variant_id);
        $this->assertSame($movementCountBefore + 1, StockMovement::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('product_variant_id', $variantId)
            ->count());
    }

    public function test_set_without_reason_is_rejected(): void
    {
        $variantId = $this->makeVariant();
        $this->setStock($variantId, 5);

        $this->actingAs($this->owner)->post(route('variants.stock.allocate'), [
            'product_variant_id' => $variantId,
            'branch_id' => $this->mainBranch->id,
            'mode' => 'set',
            'quantity' => 10,
            'reason' => 'abc',
        ])->assertSessionHasErrors('reason');

        $stock = ProductVariantStock::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('branch_id', $this->mainBranch->id)
            ->where('product_variant_id', $variantId)
            ->firstOrFail();

        $this->assertSame('5.000', number_format((float) $stock->quantity, 3, '.', ''));
    }

    public function test_set_with_reason_sets_quantity(): void
    {
        $variantId = $this->makeVariant();
        $this->setStock($variantId, 5);

        $this->actingAs($this->owner)->post(route('variants.stock.allocate'), [
            'variant_id' => $variantId,
            'branch_id' => $this->mainBranch->id,
            'mode' => 'set',
            'quantity' => 10,
            'reason' => 'Manual correction',
        ])->assertRedirect(route('variants.index'));

        $stock = ProductVariantStock::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('branch_id', $this->mainBranch->id)
            ->where('product_variant_id', $variantId)
            ->firstOrFail();

        $this->assertSame('10.000', number_format((float) $stock->quantity, 3, '.', ''));

        $movement = StockMovement::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('product_variant_id', $variantId)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('Manual correction', $movement->reason);
    }

    public function test_other_business_branch_is_rejected(): void
    {
        $variantId = $this->makeVariant();
        $this->setStock($variantId, 5);

        [$otherOwner, $otherBusiness] = app(\App\Services\BusinessProvisioner::class)->register([
            'business_name' => 'Other Biz',
            'business_type_id' => \App\Models\BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'Other Owner',
            'email' => 'other@example.test',
            'password' => 'Password123!',
            'mobile' => '+10000000002',
            'country' => 'Testland',
            'address' => '2 Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ]);

        $otherBranch = Branch::query()->withoutGlobalScope('business')
            ->where('business_id', $otherBusiness->id)
            ->firstOrFail();

        $this->actingAs($this->owner)->post(route('variants.stock.allocate'), [
            'variant_id' => $variantId,
            'branch_id' => $otherBranch->id,
            'quantity' => 3,
        ])->assertStatus(404);

        $stock = ProductVariantStock::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('branch_id', $this->mainBranch->id)
            ->where('product_variant_id', $variantId)
            ->firstOrFail();

        $this->assertSame('5.000', number_format((float) $stock->quantity, 3, '.', ''));
    }

    public function test_staff_without_branch_access_is_rejected(): void
    {
        $variantId = $this->makeVariant();
        $this->setStock($variantId, 5);

        $cashier = $this->addStaff('cashier2@example.test', ['cashier'], []);

        $this->actingAs($cashier)->post(route('variants.stock.allocate'), [
            'variant_id' => $variantId,
            'branch_id' => $this->mainBranch->id,
            'quantity' => 3,
        ])->assertForbidden();

        $stock = ProductVariantStock::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('branch_id', $this->mainBranch->id)
            ->where('product_variant_id', $variantId)
            ->firstOrFail();

        $this->assertSame('5.000', number_format((float) $stock->quantity, 3, '.', ''));
    }

    public function test_negative_result_is_rejected(): void
    {
        $variantId = $this->makeVariant();
        $this->setStock($variantId, 2);

        $this->actingAs($this->owner)->post(route('variants.stock.allocate'), [
            'variant_id' => $variantId,
            'branch_id' => $this->mainBranch->id,
            'quantity' => -5,
        ])->assertSessionHasErrors('quantity');

        $stock = ProductVariantStock::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('branch_id', $this->mainBranch->id)
            ->where('product_variant_id', $variantId)
            ->firstOrFail();

        $this->assertSame('2.000', number_format((float) $stock->quantity, 3, '.', ''));
    }
}
