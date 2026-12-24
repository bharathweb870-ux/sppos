<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\RentalAsset;
use App\Models\RentalAssetCategory;
use App\Models\RentalBooking;
use App\Services\RentalService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RentalController extends Controller
{
    use UsesTenantAccess;

    public function __construct(private readonly RentalService $service) {}

    public function index(TenantContext $context): View
    {
        $this->authorizeAction($context, 'rental.view');
        $businessId = (int) $context->businessId();
        return view('tenant.rental.index', [
            'business' => $context->business(),
            'bookings' => RentalBooking::query()->where('business_id', $businessId)->with(['customer', 'asset'])->orderByDesc('start_at')->get(),
            'assets' => RentalAsset::query()->where('business_id', $businessId)->orderBy('name')->get(),
        ]);
    }

    public function assetsIndex(TenantContext $context): View
    {
        $this->authorizeAction($context, 'rental.assets.view');
        $businessId = (int) $context->businessId();
        return view('tenant.rental.assets.index', [
            'business' => $context->business(),
            'assets' => RentalAsset::query()->where('business_id', $businessId)->with('category')->orderBy('name')->get(),
            'categories' => RentalAssetCategory::query()->where('business_id', $businessId)->orderBy('name')->get(),
        ]);
    }

    public function assetsStore(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'rental.assets.manage');
        $data = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'category_id' => ['nullable', 'integer'],
            'asset_code' => ['required', 'string', 'max:60'],
            'name' => ['required', 'string', 'max:150'],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'hourly_rate' => ['nullable', 'numeric', 'min:0'],
            'daily_rate' => ['nullable', 'numeric', 'min:0'],
            'weekly_rate' => ['nullable', 'numeric', 'min:0'],
            'monthly_rate' => ['nullable', 'numeric', 'min:0'],
            'deposit_amount' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $this->service->createAsset($context->business(), $data);
        return redirect()->route('rental.assets.index')->with('status', 'Asset saved.');
    }

    public function categoriesStore(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'rental.assets.manage');
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'description' => ['nullable', 'string', 'max:500']]);
        $this->service->createCategory($context->business(), $data['name'], $data['description'] ?? null);
        return redirect()->route('rental.assets.index')->with('status', 'Category saved.');
    }

    public function create(TenantContext $context): View
    {
        $this->authorizeAction($context, 'rental.book');
        $businessId = (int) $context->businessId();
        return view('tenant.rental.form', [
            'business' => $context->business(),
            'branches' => Branch::query()->where('business_id', $businessId)->where('is_active', true)->get(),
            'customers' => Customer::query()->where('business_id', $businessId)->orderBy('name')->get(),
            'assets' => RentalAsset::query()->where('business_id', $businessId)->where('status', 'available')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'rental.book');
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'customer_id' => ['nullable', 'integer'],
            'rental_asset_id' => ['required', 'integer'],
            'start_at' => ['required', 'date'],
            'end_at' => ['required', 'date', 'after:start_at'],
            'rate_type' => ['required', 'string', 'in:hourly,daily,weekly,monthly'],
            'rate' => ['required', 'numeric', 'min:0'],
            'quantity' => ['nullable', 'integer', 'min:1'],
            'deposit_amount' => ['nullable', 'numeric', 'min:0'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
            'terms' => ['nullable', 'string', 'max:5000'],
        ]);
        $branch = $this->findBranch($context, (int) $data['branch_id']);
        $this->authorizeBranch($context, $branch->id);
        try {
            $booking = $this->service->book($context->business(), $branch, $request->user(), $data);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->back()->withErrors($e->errors())->withInput();
        }
        return redirect()->route('rental.index')->with('status', 'Rental booked: '.$booking->id);
    }

    public function show(TenantContext $context, RentalBooking $booking): View
    {
        $this->authorizeAction($context, 'rental.view');
        $this->authorizeRecord($context, $booking->business_id);
        return view('tenant.rental.show', [
            'business' => $context->business(),
            'booking' => $booking->load(['customer', 'asset', 'returns', 'agreement']),
        ]);
    }

    public function checkout(Request $request, TenantContext $context, RentalBooking $booking): RedirectResponse
    {
        $this->authorizeAction($context, 'rental.checkout');
        $this->authorizeRecord($context, $booking->business_id);
        $this->service->checkout($booking, $request->user());
        return redirect()->route('rental.show', $booking)->with('status', 'Checked out.');
    }

    public function processReturn(Request $request, TenantContext $context, RentalBooking $booking): RedirectResponse
    {
        $this->authorizeAction($context, 'rental.return');
        $this->authorizeRecord($context, $booking->business_id);
        $data = $request->validate([
            'returned_at' => ['nullable', 'date'],
            'condition_in' => ['nullable', 'string', 'max:60'],
            'damage_charges' => ['nullable', 'numeric', 'min:0'],
            'late_fee' => ['nullable', 'numeric', 'min:0'],
            'deposit_refund' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $this->service->processReturn($booking, $request->user(), $data);
        return redirect()->route('rental.show', $booking)->with('status', 'Return processed.');
    }

    public function cancel(Request $request, TenantContext $context, RentalBooking $booking): RedirectResponse
    {
        $this->authorizeAction($context, 'rental.cancel');
        $this->authorizeRecord($context, $booking->business_id);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->service->cancel($booking, $request->user(), $data['reason']);
        return redirect()->route('rental.index')->with('status', 'Booking cancelled.');
    }
}
