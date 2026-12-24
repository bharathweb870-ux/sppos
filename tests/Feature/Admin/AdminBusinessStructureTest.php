<?php

namespace Tests\Feature\Admin;

use App\Models\BusinessCategory;
use App\Models\BusinessType;
use App\Models\PlatformAdmin;
use App\Models\PosTemplate;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminBusinessStructureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BusinessTypeSeeder::class, PermissionSeeder::class, SubscriptionPlanSeeder::class]);
    }

    private function makeAdmin(string $role = PlatformAdmin::ROLE_SUPER_ADMIN): PlatformAdmin
    {
        return PlatformAdmin::query()->create([
            'name' => 'Admin '.$role,
            'email' => $role.'-'.uniqid().'@example.test',
            'password' => 'AdminPassword123!',
            'role' => $role,
        ]);
    }

    public function test_seeder_creates_all_categories_templates_and_45_types(): void
    {
        $this->assertSame(6, BusinessCategory::query()->count());
        $this->assertSame(15, PosTemplate::query()->count());
        $this->assertSame(45, BusinessType::query()->count());

        $legacySlugs = [
            'grocery-store', 'supermarket', 'mobile-phone-shop', 'computer-electronics',
            'clothing-store', 'restaurant', 'cafe', 'bakery', 'hardware-store',
            'pharmacy', 'wholesale-business', 'retail-store', 'general-trading', 'service-business',
        ];

        foreach ($legacySlugs as $slug) {
            $this->assertDatabaseHas('business_types', ['slug' => $slug]);
        }

        // Every type has a category and POS template.
        $this->assertSame(0, BusinessType::query()->whereNull('business_category_id')->count());
        $this->assertSame(0, BusinessType::query()->whereNull('pos_template_id')->count());

        $restaurant = BusinessType::query()->where('slug', 'restaurant')->firstOrFail();
        $this->assertSame('food-beverage', $restaurant->category?->slug);
        $this->assertSame('restaurant-pos', $restaurant->posTemplate?->key);
    }

    public function test_reseeding_keeps_existing_type_ids_and_slugs(): void
    {
        $before = BusinessType::query()->orderBy('id')->pluck('slug', 'id')->all();

        $this->seed(BusinessTypeSeeder::class);

        $after = BusinessType::query()->orderBy('id')->pluck('slug', 'id')->all();

        $this->assertSame($before, $after);
        $this->assertSame(45, BusinessType::query()->count());
        $this->assertSame(6, BusinessCategory::query()->count());
        $this->assertSame(15, PosTemplate::query()->count());
    }

    public function test_super_admin_manages_categories(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'platform_admin');

        $this->get('/admin/business-categories')->assertOk()->assertSee('Business categories');

        $this->post('/admin/business-categories', [
            'name' => 'Test Category',
            'slug' => 'test-category',
            'description' => 'Category for tests.',
            'sort_order' => 9,
            'is_active' => 1,
        ])->assertRedirect(route('admin.business-categories.index'));

        $category = BusinessCategory::query()->where('slug', 'test-category')->firstOrFail();
        $this->assertSame('Test Category', $category->name);

        $this->put('/admin/business-categories/'.$category->id, [
            'name' => 'Updated Category',
            'slug' => 'test-category',
            'description' => 'Updated.',
            'sort_order' => 10,
            'is_active' => 0,
        ])->assertRedirect(route('admin.business-categories.index'));

        $category->refresh();
        $this->assertSame('Updated Category', $category->name);
        $this->assertFalse($category->is_active);

        $this->post('/admin/business-categories/'.$category->id.'/toggle')->assertRedirect();
        $this->assertTrue($category->fresh()->is_active);
    }

    public function test_super_admin_manages_pos_templates(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'platform_admin');

        $this->get('/admin/pos-templates')->assertOk()->assertSee('POS templates');

        $this->post('/admin/pos-templates', [
            'key' => 'test-pos',
            'name' => 'Test POS',
            'description' => 'Template for tests.',
            'layout_key' => 'test_grid',
            'default_modules' => 'restaurant, grocery',
            'default_attributes' => 'size, colour',
            'default_units' => 'pcs, kg',
            'receipt_format' => '80mm',
            'inventory_mode' => 'batch_expiry',
            'is_active' => 1,
        ])->assertRedirect(route('admin.pos-templates.index'));

        $template = PosTemplate::query()->where('key', 'test-pos')->firstOrFail();
        $this->assertSame(['restaurant', 'grocery'], $template->default_modules);
        $this->assertSame(['size', 'colour'], $template->default_attributes);
        $this->assertSame(['pcs', 'kg'], $template->default_units);

        $this->put('/admin/pos-templates/'.$template->id, [
            'key' => 'test-pos',
            'name' => 'Test POS Updated',
            'layout_key' => 'test_grid_v2',
            'default_modules' => 'clothing',
            'default_attributes' => 'size',
            'default_units' => 'pcs',
            'receipt_format' => '58mm',
            'inventory_mode' => 'variant',
            'is_active' => 0,
        ])->assertRedirect(route('admin.pos-templates.index'));

        $template->refresh();
        $this->assertSame('Test POS Updated', $template->name);
        $this->assertSame('58mm', $template->receipt_format);
        $this->assertFalse($template->is_active);

        $this->post('/admin/pos-templates/'.$template->id.'/toggle')->assertRedirect();
        $this->assertTrue($template->fresh()->is_active);
    }

    public function test_super_admin_manages_business_types_without_changing_existing_slug(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'platform_admin');

        $category = BusinessCategory::query()->where('slug', 'retail-fashion')->firstOrFail();
        $template = PosTemplate::query()->where('key', 'barcode-retail-pos')->firstOrFail();

        $this->get('/admin/business-types')->assertOk()->assertSee('Business types');

        $this->post('/admin/business-types', [
            'name' => 'Test Retail Type',
            'slug' => 'test-retail-type',
            'description' => 'Type for tests.',
            'business_category_id' => $category->id,
            'pos_template_id' => $template->id,
            'is_active' => 1,
        ])->assertRedirect(route('admin.business-types.index'));

        $type = BusinessType::query()->where('slug', 'test-retail-type')->firstOrFail();
        $this->assertSame($category->id, (int) $type->business_category_id);
        $this->assertSame($template->id, (int) $type->pos_template_id);

        $this->put('/admin/business-types/'.$type->id, [
            'name' => 'Renamed Retail Type',
            'slug' => 'changed-slug-must-be-ignored',
            'description' => 'Updated.',
            'business_category_id' => $category->id,
            'pos_template_id' => $template->id,
            'is_active' => 0,
        ])->assertRedirect(route('admin.business-types.index'));

        $type->refresh();
        $this->assertSame('Renamed Retail Type', $type->name);
        $this->assertSame('test-retail-type', $type->slug);
        $this->assertFalse($type->is_active);

        // Legacy rows keep their slug after editing.
        $legacy = BusinessType::query()->where('slug', 'grocery-store')->firstOrFail();
        $this->put('/admin/business-types/'.$legacy->id, [
            'name' => 'Grocery Shop Updated',
            'slug' => 'new-grocery-slug',
            'business_category_id' => $category->id,
            'pos_template_id' => $template->id,
            'is_active' => 1,
        ])->assertRedirect(route('admin.business-types.index'));

        $legacy->refresh();
        $this->assertSame('grocery-store', $legacy->slug);
        $this->assertSame('Grocery Shop Updated', $legacy->name);
    }

    public function test_non_super_admin_cannot_manage_business_structure(): void
    {
        foreach ([PlatformAdmin::ROLE_SUPPORT_ADMIN, PlatformAdmin::ROLE_FINANCE_ADMIN] as $role) {
            $admin = $this->makeAdmin($role);
            $this->actingAs($admin, 'platform_admin');

            $this->get('/admin/business-categories')->assertForbidden();
            $this->get('/admin/business-types')->assertForbidden();
            $this->get('/admin/pos-templates')->assertForbidden();
            $this->post('/admin/business-categories', [
                'name' => 'Blocked', 'slug' => 'blocked-'.$role,
            ])->assertForbidden();
        }
    }
}
