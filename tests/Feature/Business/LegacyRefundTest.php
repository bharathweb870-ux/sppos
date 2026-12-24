<?php

namespace Tests\Feature\Business;

use App\Models\Branch;
use App\Models\Product;
use App\Models\Refund;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleItemBatchAllocation;
use App\Services\ReportService;
use Illuminate\Support\Facades\DB;

class LegacyRefundTest extends PosTestCase
{
    private function makeLegacyRefund(bool $withAllocation = false, bool $batchTracked = true, ?\App\Models\Business $business = null): Refund
    {
        $business = $business ?? $this->business;
        $product = new Product([
            'name' => 'Legacy Item',
            'sku' => 'LEG-'.uniqid(),
            'unit' => 'pcs',
            'cost_price' => 50,
            'selling_price' => 10,
            'tax_rate' => 0,
            'is_active' => true,
        ]);
        $product->business_id = $business->id;
        $product->save();

        $branch = Branch::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)->firstOrFail();

        if ($batchTracked) {
            DB::table('product_batches')->insert([
                'business_id' => $business->id,
                'product_id' => $product->id,
                'branch_id' => $branch->id,
                'batch_number' => 'B1',
                'quantity' => 5,
                'cost_price' => 5,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $sale = new Sale([
            'branch_id' => $branch->id,
            'user_id' => $this->owner->id,
            'invoice_number' => 'INV-LEG-'.uniqid(),
            'status' => Sale::STATUS_COMPLETED,
            'subtotal' => '10.00',
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'total' => '10.00',
            'paid_total' => '10.00',
            'due_total' => '0.00',
            'change_amount' => '0.00',
            'refunded_total' => '0.00',
            'sold_at' => now(),
        ]);
        $sale->business_id = $business->id;
        $sale->save();

        $item = new SaleItem([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'variant_id' => null,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'unit' => $product->unit,
            'unit_price' => '10.00',
            'quantity' => '1.000',
            'line_subtotal' => '10.00',
            'discount_amount' => '0.00',
            'tax_rate' => '0.00',
            'tax_amount' => '0.00',
            'line_total' => '10.00',
            'serial_ids' => [],
        ]);
        $item->business_id = $business->id;
        $item->save();

        if ($withAllocation && $batchTracked) {
            $batchId = DB::table('product_batches')
                ->where('business_id', $business->id)
                ->where('product_id', $product->id)
                ->value('id');

            SaleItemBatchAllocation::query()->create([
                'business_id' => $business->id,
                'sale_item_id' => $item->id,
                'product_batch_id' => $batchId,
                'quantity' => 1,
            ]);
        }

        $return = new SaleReturn([
            'branch_id' => $branch->id,
            'sale_id' => $sale->id,
            'user_id' => $this->owner->id,
            'return_number' => 'RET-'.uniqid(),
            'total' => 10,
            'restocked' => 1,
            'returned_at' => now(),
        ]);
        $return->business_id = $business->id;
        $return->save();

        $refund = new Refund([

            'return_id' => $return->id,
            'sale_id' => $sale->id,
            'user_id' => $this->owner->id,
            'refund_number' => 'REF-'.uniqid(),
            'method' => 'card',
            'amount' => 10,
            'refunded_at' => now(),
        ]);
        $refund->business_id = $business->id;
        $refund->save();

        return $refund;
    }

    public function test_legacy_refund_count_counts_unallocated_batch_sale(): void
    {
        $this->makeLegacyRefund(false, true);

        $this->assertSame(1, app(ReportService::class)->legacyRefundCount($this->business->id));
    }

    public function test_legacy_refund_count_excludes_allocated_sale(): void
    {
        $this->makeLegacyRefund(true, true);

        $this->assertSame(0, app(ReportService::class)->legacyRefundCount($this->business->id));
    }

    public function test_legacy_refund_count_excludes_non_batch_product(): void
    {
        $this->makeLegacyRefund(false, false);

        $this->assertSame(0, app(ReportService::class)->legacyRefundCount($this->business->id));
    }

    public function test_legacy_refund_count_is_tenant_scoped(): void
    {
        [$otherOwner, $otherBusiness] = app(\App\Services\BusinessProvisioner::class)->register([
            'business_name' => 'Other Biz',
            'business_type_id' => \App\Models\BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'Other Owner',
            'email' => 'other2@example.test',
            'password' => 'Password123!',
            'mobile' => '+10000000003',
            'country' => 'Testland',
            'address' => '3 Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ]);

        $this->makeLegacyRefund(false, true, $otherBusiness);

        $this->assertSame(0, app(ReportService::class)->legacyRefundCount($this->business->id));
    }

    public function test_dashboard_hides_legacy_count_without_reports_permission(): void
    {
        $this->makeLegacyRefund(false, true);

        $cashier = $this->addStaff('cashier3@example.test', ['employee'], [$this->mainBranch->id]);
        $cashier->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($cashier)->get('/dashboard')
            ->assertOk()
            ->assertDontSee('Legacy refunds to review');
    }
}
