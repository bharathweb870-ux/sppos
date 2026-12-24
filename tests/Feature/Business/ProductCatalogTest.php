<?php

namespace Tests\Feature\Business;

use App\Models\Branch;
use App\Models\BusinessType;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\SubscriptionPlan;
use App\Services\BusinessProvisioner;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

class ProductCatalogTest extends PosTestCase
{
    public function test_owner_can_create_list_search_and_edit_products(): void
    {
        $this->actingAs($this->owner)->get('/products')->assertOk()->assertSee('No products yet');

        $category = new Category(['name' => 'Drinks', 'slug' => 'drinks', 'is_active' => true]);
        $category->business_id = $this->business->id;
        $category->save();

        $this->actingAs($this->owner)->get('/products/create')->assertOk()->assertSee('Add product');

        $this->actingAs($this->owner)->post('/products', [
            'name' => 'Cola 500ml',
            'sku' => '',
            'barcode' => '5449000000996',
            'category_id' => $category->id,
            'unit' => 'bottle',
            'cost_price' => '0.80',
            'selling_price' => '1.50',
            'tax_rate' => '10',
            'is_active' => '1',
            'business_id' => 999999,
        ])->assertRedirect();

        $product = Product::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('name', 'Cola 500ml')->firstOrFail();
        $this->assertSame('SKU-00001', $product->sku);
        $this->assertSame('5449000000996', $product->barcode);
        $this->assertSame($category->id, (int) $product->category_id);
        $this->assertSame($this->business->id, $product->business_id);

        // Duplicate SKU in the same business fails.
        $this->actingAs($this->owner)->from('/products/create')->post('/products', [
            'name' => 'Copy Cola',
            'sku' => 'SKU-00001',
            'selling_price' => '2.00',
        ])->assertSessionHasErrors('sku');

        // A category ID that is not in this business is rejected.
        $this->actingAs($this->owner)->from('/products/create')->post('/products', [
            'name' => 'Bad Category',
            'selling_price' => '2.00',
            'category_id' => 999999,
        ])->assertSessionHasErrors('category_id');

        $this->actingAs($this->owner)->get('/products?q=cola')->assertOk()->assertSee('Cola 500ml')->assertDontSee('Bad Category');
        $this->actingAs($this->owner)->get('/products?category_id='.$category->id)->assertOk()->assertSee('Cola 500ml');

        $this->actingAs($this->owner)->get('/products/'.$product->id.'/edit')
            ->assertOk()
            ->assertSee('Edit product: Cola 500ml');

        $this->actingAs($this->owner)->put('/products/'.$product->id, [
            'name' => 'Cola 1L',
            'sku' => 'SKU-00001',
            'barcode' => '5449000000996',
            'category_id' => $category->id,
            'unit' => 'bottle',
            'cost_price' => '1.20',
            'selling_price' => '2.50',
            'tax_rate' => '10',
            // is_active missing means inactive
        ])->assertRedirect(route('products.edit', $product));

        $product->refresh();
        $this->assertSame('Cola 1L', $product->name);
        $this->assertSame('2.50', $product->selling_price);
        $this->assertFalse($product->is_active);
    }

    public function test_stock_adjustment_permission_and_balance(): void
    {
        $product = $this->makeProduct('Rice 1kg', 3.00);

        $this->actingAs($this->owner)->post('/products/'.$product->id.'/stock', [
            'branch_id' => $this->mainBranch->id,
            'quantity' => 25,
            'reason' => 'Opening stock',
        ])->assertRedirect(route('products.edit', $product));

        $balance = StockBalance::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)
            ->where('branch_id', $this->mainBranch->id)
            ->where('product_id', $product->id)
            ->firstOrFail();
        $this->assertSame('25.000', $balance->quantity);

        $this->assertDatabaseHas('stock_movements', [
            'business_id' => $this->business->id,
            'branch_id' => $this->mainBranch->id,
            'product_id' => $product->id,
            'type' => 'adjustment',
            'quantity_change' => '25.000',
        ]);

        $this->actingAs($this->owner)->get('/products/'.$product->id.'/edit')
            ->assertOk()
            ->assertSee('Stock by branch')
            ->assertSee('25');

        // Negative and zero quantities are rejected.
        $this->actingAs($this->owner)->from('/products/'.$product->id.'/edit')->post('/products/'.$product->id.'/stock', [
            'branch_id' => $this->mainBranch->id,
            'quantity' => 0,
        ])->assertSessionHasErrors('quantity');

        // Cashier has inventory.view only, so cannot adjust stock.
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->actingAs($cashier)->post('/products/'.$product->id.'/stock', [
            'branch_id' => $this->mainBranch->id,
            'quantity' => 5,
        ])->assertForbidden();

        // Cashier can view the product list but cannot create or edit products.
        $this->actingAs($cashier)->get('/products')->assertForbidden();
        $this->actingAs($cashier)->get('/products/create')->assertForbidden();
        $this->actingAs($cashier)->post('/products', ['name' => 'No', 'selling_price' => 1])->assertForbidden();
        $this->actingAs($cashier)->get('/products/'.$product->id.'/edit')->assertForbidden();
    }

    public function test_products_with_history_cannot_be_deleted_and_clean_products_can(): void
    {
        $clean = $this->makeProduct('Clean Item', 5.00);
        $this->actingAs($this->owner)->delete('/products/'.$clean->id)->assertRedirect(route('products.index'));
        $this->assertDatabaseMissing('products', ['id' => $clean->id]);

        $used = $this->makeProduct('Used Item', 5.00);
        $this->addStock($used, 3);

        $this->actingAs($this->owner)->from('/products/'.$used->id.'/edit')
            ->delete('/products/'.$used->id)
            ->assertSessionHasErrors('product');
        $this->assertDatabaseHas('products', ['id' => $used->id]);
        $this->assertSame(1, StockMovement::query()->withoutGlobalScope('business')->where('product_id', $used->id)->count());
    }

    public function test_categories_crud_and_delete_rules(): void
    {
        $this->actingAs($this->owner)->get('/categories')->assertOk()->assertSee('No categories yet');

        $this->actingAs($this->owner)->post('/categories', [
            'name' => 'Snacks',
            'description' => 'Quick bites',
            'is_active' => '1',
        ])->assertRedirect(route('categories.index'));

        $category = Category::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('name', 'Snacks')->firstOrFail();
        $this->assertSame('snacks', $category->slug);

        // Duplicate category name in the same business fails.
        $this->actingAs($this->owner)->from('/categories/create')->post('/categories', [
            'name' => 'Snacks',
        ])->assertSessionHasErrors('name');

        $this->actingAs($this->owner)->get('/categories/'.$category->id.'/edit')->assertOk()->assertSee('Edit category: Snacks');

        $this->actingAs($this->owner)->put('/categories/'.$category->id, [
            'name' => 'Snacks & Sweets',
            'description' => 'Updated',
            'is_active' => '1',
        ])->assertRedirect(route('categories.index'));
        $this->assertSame('Snacks & Sweets', $category->fresh()->name);

        $product = $this->makeProduct('Chips', 1.00, 0.0, null, $category->id);
        $this->actingAs($this->owner)->from('/categories/'.$category->id.'/edit')
            ->delete('/categories/'.$category->id)
            ->assertSessionHasErrors('category');
        $this->assertDatabaseHas('categories', ['id' => $category->id]);

        // Moving the product out lets the category be deleted.
        $product->category_id = null;
        $product->save();

        $this->actingAs($this->owner)->delete('/categories/'.$category->id)->assertRedirect(route('categories.index'));
        $this->assertDatabaseMissing('categories', ['id' => $category->id]);

        // Cashier cannot manage categories.
        $cashier = $this->addStaff('cashier2@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->actingAs($cashier)->post('/categories', ['name' => 'Nope'])->assertForbidden();
    }

    public function test_product_plan_limit_is_enforced(): void
    {
        SubscriptionPlan::query()->where('slug', 'trial')->firstOrFail()->update(['max_products' => 1]);

        $this->actingAs($this->owner)->post('/products', [
            'name' => 'First',
            'selling_price' => '5.00',
        ])->assertRedirect();

        $this->actingAs($this->owner)->from('/products/create')->post('/products', [
            'name' => 'Second',
            'selling_price' => '5.00',
        ])->assertSessionHasErrors('name');

        $this->assertSame(1, Product::query()->withoutGlobalScope('business')->where('business_id', $this->business->id)->count());
    }

    public function test_cross_tenant_product_and_category_actions_are_blocked(): void
    {
        $product = $this->makeProduct('Private Product', 9.00);
        $category = new Category(['name' => 'Private Category', 'slug' => 'private', 'is_active' => true]);
        $category->business_id = $this->business->id;
        $category->save();

        [$otherOwner, $otherBusiness] = app(BusinessProvisioner::class)->register([
            'business_name' => 'Other POS Biz',
            'business_type_id' => BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'Other Owner',
            'email' => 'other@example.test',
            'password' => 'Password123!',
            'mobile' => '+10000000002',
            'country' => 'Testland',
            'address' => '2 Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ]);
        $otherOwner->forceFill(['email_verified_at' => now()])->save();

        $plan = \App\Models\SubscriptionPlan::query()->where('slug', 'trial')->firstOrFail();
        $subscription = new \App\Models\Subscription([
            'subscription_plan_id' => $plan->id,
            'status' => \App\Models\Subscription::STATUS_TRIAL,
            'billing_cycle' => 'monthly',
            'starts_at' => now(),
            'trial_ends_at' => now()->addDays((int) $plan->trial_days),
        ]);
        $subscription->business_id = $otherBusiness->id;
        $subscription->save();

        $this->actingAs($otherOwner)->get('/products')->assertOk()->assertDontSee('Private Product');
        $this->actingAs($otherOwner)->get('/products/'.$product->id.'/edit')->assertNotFound();
        $this->actingAs($otherOwner)->put('/products/'.$product->id, ['name' => 'Stolen', 'selling_price' => 1])->assertNotFound();
        $this->actingAs($otherOwner)->delete('/products/'.$product->id)->assertNotFound();
        $this->actingAs($otherOwner)->post('/products/'.$product->id.'/stock', [
            'branch_id' => $this->mainBranch->id, 'quantity' => 5,
        ])->assertNotFound();

        $this->actingAs($otherOwner)->get('/categories/'.$category->id.'/edit')->assertNotFound();
        $this->actingAs($otherOwner)->put('/categories/'.$category->id, ['name' => 'Stolen'])->assertNotFound();
        $this->actingAs($otherOwner)->delete('/categories/'.$category->id)->assertNotFound();

        $this->assertSame('Private Product', $product->fresh()->name);
        $this->assertSame('Private Category', $category->fresh()->name);
        $this->assertSame(0, StockBalance::query()->withoutGlobalScope('business')->where('product_id', $product->id)->count());
    }

    public function test_product_business_type_is_locked_to_the_active_business_type(): void
    {
        $this->switchBusinessType('restaurant');
        $this->business->refresh();

        $restaurant = BusinessType::query()->where('slug', 'restaurant')->firstOrFail();
        $pharmacy = BusinessType::query()->where('slug', 'pharmacy')->firstOrFail();
        $this->assertSame((int) $restaurant->id, (int) $this->business->business_type_id);

        // The Add Product form shows only the active business type, as read-only text.
        $this->actingAs($this->owner)->get('/products/create')
            ->assertOk()
            ->assertSee('Business type')
            ->assertSee('Restaurant')
            ->assertDontSee('Pharmacy')
            ->assertDontSee('name="business_type_id"', false);

        // A posted business_type_id from another type is rejected.
        $this->actingAs($this->owner)->from('/products/create')->post('/products', [
            'name' => 'Wrong Type Product',
            'selling_price' => '10.00',
            'business_type_id' => $pharmacy->id,
        ])->assertSessionHasErrors('business_type_id');

        $this->assertSame(0, Product::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('name', 'Wrong Type Product')->count());

        // Without the field, the product gets the active business type automatically.
        $this->actingAs($this->owner)->post('/products', [
            'name' => 'Chicken Kothu',
            'selling_price' => '750.00',
        ])->assertRedirect();

        $product = Product::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('name', 'Chicken Kothu')->firstOrFail();
        $this->assertSame((int) $restaurant->id, (int) $product->business_type_id);

        // Posting the same active business type is accepted and stays unchanged.
        $this->actingAs($this->owner)->put('/products/'.$product->id, [
            'name' => 'Chicken Kothu',
            'selling_price' => '750.00',
            'business_type_id' => $restaurant->id,
            'is_active' => '1',
        ])->assertRedirect(route('products.edit', $product));
        $this->assertSame((int) $restaurant->id, (int) $product->fresh()->business_type_id);

        // Changing a product to another business type through update is rejected.
        $this->actingAs($this->owner)->from('/products/'.$product->id.'/edit')->put('/products/'.$product->id, [
            'name' => 'Chicken Kothu Changed',
            'selling_price' => '750.00',
            'business_type_id' => $pharmacy->id,
            'is_active' => '1',
        ])->assertSessionHasErrors('business_type_id');

        $product->refresh();
        $this->assertSame('Chicken Kothu', $product->name);
        $this->assertSame((int) $restaurant->id, (int) $product->business_type_id);

        // The Edit Product form also hides other business types.
        $this->actingAs($this->owner)->get('/products/'.$product->id.'/edit')
            ->assertOk()
            ->assertSee('Restaurant')
            ->assertDontSee('Pharmacy')
            ->assertDontSee('name="business_type_id"', false);
    }
}
