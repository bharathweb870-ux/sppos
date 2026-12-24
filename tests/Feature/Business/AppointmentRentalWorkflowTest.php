<?php

namespace Tests\Feature\Business;

use App\Models\Appointment;
use App\Models\AppointmentService as AppointmentServiceModel;
use App\Models\AppointmentStaff;
use App\Models\BusinessType;
use App\Models\Customer;
use App\Models\RentalAgreement;
use App\Models\RentalAsset;
use App\Models\RentalAssetCategory;
use App\Models\RentalBooking;
use App\Models\RentalReturn;
use App\Services\BusinessProvisioner;
use App\Services\ModuleManager;

class AppointmentRentalWorkflowTest extends PosTestCase
{
    private function enableModulesFor(string $slug): void
    {
        $this->switchBusinessType($slug);
        $this->business->refresh();
        app(ModuleManager::class)->enableForBusinessType($this->business);
    }

    public function test_appointment_module_routes_and_booking_lifecycle(): void
    {
        $this->enableModulesFor('salon-beauty');

        $enabled = app(ModuleManager::class)->enabledFor($this->business->id);
        $this->assertContains('appointment', $enabled);
        $this->assertContains('service', $enabled);

        // Static routes resolve before the {appointment} wildcard.
        $this->actingAs($this->owner)->get('/appointment/services')->assertOk();
        $this->actingAs($this->owner)->get('/appointment/staff')->assertOk();
        $this->actingAs($this->owner)->get('/appointment/performance')->assertOk();

        $this->actingAs($this->owner)->post('/appointment/services', [
            'name' => 'Hair Cut',
            'duration_minutes' => 30,
            'price' => '1000',
            'deposit_amount' => '200',
        ])->assertRedirect(route('appointment.services.index'));

        $service = AppointmentServiceModel::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('name', 'Hair Cut')->firstOrFail();

        $this->actingAs($this->owner)->post('/appointment/staff', [
            'user_id' => $this->owner->id,
            'branch_id' => $this->mainBranch->id,
            'display_name' => 'Stylist One',
        ])->assertRedirect(route('appointment.staff.index'));

        $staff = AppointmentStaff::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('display_name', 'Stylist One')->firstOrFail();

        $customer = $this->makeCustomer('Walk-in Customer');

        $this->actingAs($this->owner)->post('/appointment', [
            'branch_id' => $this->mainBranch->id,
            'customer_id' => $customer->id,
            'appointment_staff_id' => $staff->id,
            'appointment_service_id' => $service->id,
            'start_at' => '2026-12-28 10:00:00',
        ])->assertRedirect();

        $appointment = Appointment::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('appointment_staff_id', $staff->id)->firstOrFail();
        $this->assertSame('booked', $appointment->status);
        $this->assertSame('1000.00', (string) $appointment->price);
        $this->assertSame((int) $service->id, (int) $appointment->appointment_service_id);

        // Overlapping booking for the same staff is blocked.
        $this->actingAs($this->owner)->from('/appointment/create')->post('/appointment', [
            'branch_id' => $this->mainBranch->id,
            'appointment_staff_id' => $staff->id,
            'appointment_service_id' => $service->id,
            'start_at' => '2026-12-28 10:15:00',
        ])->assertSessionHasErrors('start_at');
        $this->assertSame(1, Appointment::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->count());

        $this->actingAs($this->owner)->get('/appointment/'.$appointment->id)->assertOk();
        $this->actingAs($this->owner)->get('/appointment?date=2026-12-28')->assertOk();

        $this->actingAs($this->owner)->post('/appointment/'.$appointment->id.'/payments', [
            'amount' => '300',
        ])->assertRedirect(route('appointment.show', $appointment));
        $this->assertSame('300.00', (string) $appointment->fresh()->paid_amount);

        // Reschedule creates a new row and marks the old row rescheduled.
        $this->actingAs($this->owner)->post('/appointment/'.$appointment->id.'/reschedule', [
            'start_at' => '2026-12-28 12:00:00',
        ])->assertRedirect();
        $this->assertSame('rescheduled', $appointment->fresh()->status);
        $new = Appointment::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('rescheduled_from', $appointment->id)->firstOrFail();

        $this->actingAs($this->owner)->post('/appointment/'.$new->id.'/cancel', [
            'reason' => 'Customer request',
        ])->assertRedirect(route('appointment.index'));
        $this->assertSame('cancelled', $new->fresh()->status);
    }

    public function test_appointment_rejects_staff_and_customers_from_another_business(): void
    {
        $this->enableModulesFor('salon-beauty');

        [$otherOwner, $otherBusiness] = app(BusinessProvisioner::class)->register([
            'business_name' => 'Other Salon',
            'business_type_id' => BusinessType::query()->where('slug', 'salon-beauty')->firstOrFail()->id,
            'owner_name' => 'Other Salon Owner',
            'email' => 'other-salon@example.test',
            'password' => 'Password123!',
            'mobile' => '+10000000201',
            'country' => 'Testland',
            'address' => '1 Other Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ]);
        $otherOwner->forceFill(['email_verified_at' => now()])->save();

        $foreignStaff = new AppointmentStaff([
            'user_id' => $otherOwner->id,
            'branch_id' => null,
            'display_name' => 'Foreign Stylist',
            'is_active' => true,
        ]);
        $foreignStaff->business_id = $otherBusiness->id;
        $foreignStaff->save();

        $foreignCustomer = new Customer(['name' => 'Foreign Customer', 'credit_limit' => 0, 'outstanding_balance' => 0, 'is_active' => true]);
        $foreignCustomer->business_id = $otherBusiness->id;
        $foreignCustomer->save();

        $this->actingAs($this->owner)->from('/appointment/create')->post('/appointment', [
            'branch_id' => $this->mainBranch->id,
            'appointment_staff_id' => $foreignStaff->id,
            'start_at' => '2026-12-29 10:00:00',
        ])->assertSessionHasErrors('appointment_staff_id');

        // Creating staff from a user outside this business is rejected.
        $this->actingAs($this->owner)->from('/appointment/staff')->post('/appointment/staff', [
            'user_id' => $otherOwner->id,
            'display_name' => 'Not My Staff',
        ])->assertSessionHasErrors('user_id');

        $ownStaff = new AppointmentStaff([
            'user_id' => $this->owner->id,
            'branch_id' => $this->mainBranch->id,
            'display_name' => 'Own Stylist',
            'is_active' => true,
        ]);
        $ownStaff->business_id = $this->business->id;
        $ownStaff->save();

        $this->actingAs($this->owner)->from('/appointment/create')->post('/appointment', [
            'branch_id' => $this->mainBranch->id,
            'customer_id' => $foreignCustomer->id,
            'appointment_staff_id' => $ownStaff->id,
            'start_at' => '2026-12-29 11:00:00',
        ])->assertSessionHasErrors('customer_id');

        $this->assertSame(0, Appointment::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->count());
    }

    public function test_rental_module_assets_booking_checkout_return_and_overlap(): void
    {
        $this->enableModulesFor('equipment-rental');

        $enabled = app(ModuleManager::class)->enabledFor($this->business->id);
        $this->assertContains('rental', $enabled);

        // Static asset route resolves before the {booking} wildcard.
        $this->actingAs($this->owner)->get('/rental/assets')->assertOk();

        $this->actingAs($this->owner)->post('/rental/categories', [
            'name' => 'Camera',
        ])->assertRedirect(route('rental.assets.index'));
        $category = RentalAssetCategory::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('name', 'Camera')->firstOrFail();

        $this->actingAs($this->owner)->post('/rental/assets', [
            'branch_id' => $this->mainBranch->id,
            'category_id' => $category->id,
            'asset_code' => 'CAM-1',
            'name' => 'DSLR Camera',
            'daily_rate' => '5000',
            'deposit_amount' => '10000',
        ])->assertRedirect(route('rental.assets.index'));

        $asset = RentalAsset::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('asset_code', 'CAM-1')->firstOrFail();
        $this->assertSame('available', $asset->status);

        $customer = $this->makeCustomer('Rental Customer');

        $payload = [
            'branch_id' => $this->mainBranch->id,
            'customer_id' => $customer->id,
            'rental_asset_id' => $asset->id,
            'start_at' => '2026-12-28 09:00:00',
            'end_at' => '2026-12-29 09:00:00',
            'rate_type' => 'daily',
            'rate' => '5000',
            'deposit_amount' => '10000',
            'paid_amount' => '5000',
            'terms' => 'Return in good condition.',
        ];

        $this->actingAs($this->owner)->post('/rental', $payload)->assertRedirect(route('rental.index'));

        $booking = RentalBooking::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('rental_asset_id', $asset->id)->firstOrFail();
        $this->assertSame('reserved', $booking->status);
        $this->assertSame('5000.00', (string) $booking->rental_total);
        $this->assertNotNull(RentalAgreement::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('rental_booking_id', $booking->id)->first());

        // Overlapping booking for the same asset is blocked.
        $this->actingAs($this->owner)->from('/rental/create')->post('/rental', array_merge($payload, [
            'start_at' => '2026-12-28 12:00:00',
            'end_at' => '2026-12-29 12:00:00',
        ]))->assertSessionHasErrors('start_at');
        $this->assertSame(1, RentalBooking::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->count());

        $this->actingAs($this->owner)->get('/rental/'.$booking->id)->assertOk();

        $this->actingAs($this->owner)->post('/rental/'.$booking->id.'/checkout')->assertRedirect(route('rental.show', $booking));
        $this->assertSame('checked_out', $booking->fresh()->status);
        $this->assertSame('rented', $asset->fresh()->status);

        $this->actingAs($this->owner)->post('/rental/'.$booking->id.'/return', [
            'returned_at' => '2026-12-29 09:00:00',
            'condition_in' => 'good',
            'deposit_refund' => '10000',
        ])->assertRedirect(route('rental.show', $booking));

        $this->assertSame('returned', $booking->fresh()->status);
        $this->assertSame('available', $asset->fresh()->status);
        $return = RentalReturn::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->where('rental_booking_id', $booking->id)->firstOrFail();
        $this->assertSame('0.00', (string) $return->final_total);
    }

    public function test_rental_rejects_assets_and_customers_from_another_business(): void
    {
        $this->enableModulesFor('equipment-rental');

        [$otherOwner, $otherBusiness] = app(BusinessProvisioner::class)->register([
            'business_name' => 'Other Rentals',
            'business_type_id' => BusinessType::query()->where('slug', 'equipment-rental')->firstOrFail()->id,
            'owner_name' => 'Other Rental Owner',
            'email' => 'other-rental@example.test',
            'password' => 'Password123!',
            'mobile' => '+10000000202',
            'country' => 'Testland',
            'address' => '2 Other Road',
            'currency' => 'USD',
            'timezone' => 'UTC',
        ]);
        $otherOwner->forceFill(['email_verified_at' => now()])->save();

        $foreignAsset = new RentalAsset([
            'branch_id' => null,
            'asset_code' => 'FOREIGN-1',
            'name' => 'Foreign Asset',
            'daily_rate' => '1000',
            'status' => 'available',
        ]);
        $foreignAsset->business_id = $otherBusiness->id;
        $foreignAsset->save();

        $this->actingAs($this->owner)->from('/rental/create')->post('/rental', [
            'branch_id' => $this->mainBranch->id,
            'rental_asset_id' => $foreignAsset->id,
            'start_at' => '2026-12-28 09:00:00',
            'end_at' => '2026-12-29 09:00:00',
            'rate_type' => 'daily',
            'rate' => '1000',
        ])->assertSessionHasErrors('rental_asset_id');

        // Creating an asset with another business's category is rejected.
        $foreignCategory = new RentalAssetCategory(['name' => 'Foreign Category']);
        $foreignCategory->business_id = $otherBusiness->id;
        $foreignCategory->save();

        $this->actingAs($this->owner)->from('/rental/assets')->post('/rental/assets', [
            'branch_id' => $this->mainBranch->id,
            'category_id' => $foreignCategory->id,
            'asset_code' => 'OWN-1',
            'name' => 'Own Asset',
            'daily_rate' => '1000',
        ])->assertSessionHasErrors('category_id');

        $this->assertSame(0, RentalBooking::query()->withoutGlobalScope('business')
            ->where('business_id', $this->business->id)->count());
    }

    public function test_business_without_industry_modules_cannot_access_module_routes(): void
    {
        $this->switchBusinessType('hardware-store');
        $this->business->refresh();

        $this->actingAs($this->owner)->get('/appointment')->assertForbidden();
        $this->actingAs($this->owner)->get('/rental')->assertForbidden();
        $this->actingAs($this->owner)->get('/service/catalogue')->assertForbidden();
        $this->actingAs($this->owner)->get('/repair/jobs')->assertForbidden();
    }

    public function test_service_business_type_auto_enables_appointment_module(): void
    {
        $this->enableModulesFor('service-business');

        $enabled = app(ModuleManager::class)->enabledFor($this->business->id);
        $this->assertContains('appointment', $enabled);
        $this->assertContains('service', $enabled);
    }
}
