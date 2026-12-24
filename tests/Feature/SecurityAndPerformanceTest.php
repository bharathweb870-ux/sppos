<?php

namespace Tests\Feature;

use App\Models\BusinessType;
use App\Models\Permission;
use App\Models\Role;
use App\Services\BusinessProvisioner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Business\PosTestCase;

class SecurityAndPerformanceTest extends PosTestCase
{
    public function test_security_headers_are_sent_on_app_pages(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        $this->actingAs($this->owner)->get('/dashboard')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }

    public function test_pos_product_grid_query_count_does_not_grow_with_products(): void
    {
        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);
        $this->openRegister($cashier, $this->mainBranch, 0);

        $first = $this->makeProduct('First Item', 10.00);
        $this->addStock($first, 5);

        DB::enableQueryLog();
        $this->actingAs($cashier)->get('/pos')->assertOk()->assertSee('First Item');
        $firstCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        for ($i = 0; $i < 5; $i++) {
            $extra = $this->makeProduct('Extra Item '.$i, 12.00);
            $this->addStock($extra, 4);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($cashier)->get('/pos')->assertOk()->assertSee('Extra Item 4');
        $secondCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($firstCount, $secondCount, 'Product cards must not run one stock query per product.');
    }

    public function test_product_images_are_tenant_scoped_and_permission_checked(): void
    {
        Storage::fake('local');

        $product = $this->makeProduct('Image Item', 20.00);
        $product->forceFill(['image_path' => 'products/test/image.jpg'])->save();
        Storage::disk('local')->put('products/test/image.jpg', 'fake-image-content');

        $cashier = $this->addStaff('cashier@example.test', ['cashier'], [$this->mainBranch->id]);

        $this->actingAs($this->owner)->get('/products/'.$product->id.'/image')->assertOk();
        $this->actingAs($cashier)->get('/products/'.$product->id.'/image')->assertOk();

        // A role without products.view or sales.create cannot read product images.
        $role = new Role([
            'name' => 'Report Viewer',
            'slug' => 'report-viewer',
            'description' => 'Reports only.',
            'interface' => Role::INTERFACE_ADMIN,
            'is_system' => false,
        ]);
        $role->business_id = $this->business->id;
        $role->save();
        $role->permissions()->sync([Permission::query()->where('slug', 'reports.view')->value('id')]);

        $viewer = $this->addStaff('viewer@example.test', ['report-viewer'], [$this->mainBranch->id]);
        $this->actingAs($viewer)->get('/products/'.$product->id.'/image')->assertForbidden();

        // Another business cannot read this tenant's product image.
        [$otherOwner] = app(BusinessProvisioner::class)->register([
            'business_name' => 'Other Image Biz',
            'business_type_id' => BusinessType::query()->firstOrFail()->id,
            'owner_name' => 'Other Owner',
            'email' => 'other-image@example.test',
            'password' => 'Password123!',
            'mobile' => '+10000000088',
            'country' => 'Testland',
            'address' => '88 Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ]);
        $otherOwner->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($otherOwner)->get('/products/'.$product->id.'/image')->assertNotFound();
    }

    public function test_backup_command_creates_a_verifiable_backup(): void
    {
        $backupFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pos-backup-test-'.uniqid().'.sql.gz';
        $originalDatabase = config('database.connections.sqlite.database');

        if (DB::connection()->getDriverName() === 'sqlite') {
            $tempDatabase = tempnam(sys_get_temp_dir(), 'pos_backup_db_');
            $pdo = new \PDO('sqlite:'.$tempDatabase);
            $pdo->exec('CREATE TABLE smoke_backup (id INTEGER PRIMARY KEY, name TEXT)');
            $pdo = null;
            config(['database.connections.sqlite.database' => $tempDatabase]);
        } else {
            $tempDatabase = null;
            $fakeBinary = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pos-fake-mysqldump'.(PHP_OS_FAMILY === 'Windows' ? '.bat' : '.sh');
            $script = "CREATE TABLE smoke_backup (id INTEGER PRIMARY KEY, name TEXT);\n";
            if (PHP_OS_FAMILY === 'Windows') {
                file_put_contents($fakeBinary, "@echo off\r\necho ".str_replace("\n", "", $script)."\r\n");
            } else {
                file_put_contents($fakeBinary, "#!/bin/sh\necho '".str_replace("'", "'\\''", trim($script))."'\n");
                chmod($fakeBinary, 0755);
            }
        }

        try {
            $options = ['--output' => $backupFile, '--keep' => 0];
            if (isset($fakeBinary)) {
                $options['--binary'] = $fakeBinary;
            }

            $this->artisan('pos:backup', $options)->assertSuccessful();
            $this->assertFileExists($backupFile);
            $this->assertStringContainsString('CREATE TABLE smoke_backup', (string) gzdecode((string) file_get_contents($backupFile)));

            $this->artisan('pos:backup:verify', ['file' => $backupFile])->assertSuccessful();

            file_put_contents($backupFile, 'not a valid backup');
            $this->artisan('pos:backup:verify', ['file' => $backupFile])->assertFailed();
        } finally {
            config(['database.connections.sqlite.database' => $originalDatabase]);
            if ($tempDatabase !== null) {
                @unlink($tempDatabase);
            }
            if (isset($fakeBinary)) {
                @unlink($fakeBinary);
            }
            @unlink($backupFile);
        }
    }
}
