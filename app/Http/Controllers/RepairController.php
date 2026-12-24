<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Product;
use App\Models\RepairDevice;
use App\Models\RepairJob;
use App\Models\Vehicle;
use App\Services\RepairService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RepairController extends Controller
{
    use UsesTenantAccess;

    public function __construct(private readonly RepairService $service) {}

    // Devices
    public function devicesIndex(TenantContext $context): View
    {
        $this->authorizeAction($context, 'repair.devices.view');
        $businessId = (int) $context->businessId();
        return view('tenant.repair.devices.index', [
            'business' => $context->business(),
            'devices' => RepairDevice::query()->where('business_id', $businessId)->with('customer')->orderByDesc('id')->get(),
        ]);
    }

    public function devicesCreate(TenantContext $context): View
    {
        $this->authorizeAction($context, 'repair.devices.create');
        $businessId = (int) $context->businessId();
        return view('tenant.repair.devices.form', [
            'business' => $context->business(),
            'device' => null,
            'customers' => Customer::query()->where('business_id', $businessId)->orderBy('name')->get(),
        ]);
    }

    public function devicesStore(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'repair.devices.create');
        $data = $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'device_type' => ['required', 'string', 'max:60'],
            'brand' => ['nullable', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'max:120'],
            'serial_imei' => ['nullable', 'string', 'max:120'],
            'condition' => ['nullable', 'string', 'max:60'],
            'accessories' => ['nullable', 'string', 'max:255'],
            'complaint' => ['nullable', 'string', 'max:2000'],
            'physical_notes' => ['nullable', 'string', 'max:1000'],
            'expected_completion_at' => ['nullable', 'date'],
        ]);
        $device = $this->service->registerDevice($context->business(), $data);
        return redirect()->route('repair.devices.index')->with('status', 'Device registered.');
    }

    public function devicesEdit(TenantContext $context, RepairDevice $device): View
    {
        $this->authorizeAction($context, 'repair.devices.edit');
        $this->authorizeRecord($context, $device->business_id);
        $businessId = (int) $context->businessId();
        return view('tenant.repair.devices.form', [
            'business' => $context->business(),
            'device' => $device,
            'customers' => Customer::query()->where('business_id', $businessId)->orderBy('name')->get(),
        ]);
    }

    public function devicesUpdate(Request $request, TenantContext $context, RepairDevice $device): RedirectResponse
    {
        $this->authorizeAction($context, 'repair.devices.edit');
        $this->authorizeRecord($context, $device->business_id);
        $data = $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'device_type' => ['required', 'string', 'max:60'],
            'brand' => ['nullable', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'max:120'],
            'serial_imei' => ['nullable', 'string', 'max:120'],
            'condition' => ['nullable', 'string', 'max:60'],
            'accessories' => ['nullable', 'string', 'max:255'],
            'complaint' => ['nullable', 'string', 'max:2000'],
            'physical_notes' => ['nullable', 'string', 'max:1000'],
            'expected_completion_at' => ['nullable', 'date'],
        ]);
        $this->service->updateDevice($device, $data);
        return redirect()->route('repair.devices.index')->with('status', 'Device updated.');
    }

    // Vehicles
    public function vehiclesIndex(TenantContext $context): View
    {
        $this->authorizeAction($context, 'repair.vehicles.view');
        $businessId = (int) $context->businessId();
        return view('tenant.repair.vehicles.index', [
            'business' => $context->business(),
            'vehicles' => Vehicle::query()->where('business_id', $businessId)->with('customer')->orderByDesc('id')->get(),
        ]);
    }

    public function vehiclesCreate(TenantContext $context): View
    {
        $this->authorizeAction($context, 'repair.vehicles.manage');
        $businessId = (int) $context->businessId();
        return view('tenant.repair.vehicles.form', [
            'business' => $context->business(),
            'vehicle' => null,
            'customers' => Customer::query()->where('business_id', $businessId)->orderBy('name')->get(),
        ]);
    }

    public function vehiclesStore(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'repair.vehicles.manage');
        $data = $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'registration_number' => ['required', 'string', 'max:60'],
            'make' => ['nullable', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'max:120'],
            'year' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'vehicle_type' => ['nullable', 'string', 'max:60'],
            'odometer' => ['nullable', 'integer', 'min:0'],
            'vin' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->service->registerVehicle($context->business(), $data);
        return redirect()->route('repair.vehicles.index')->with('status', 'Vehicle registered.');
    }

    // Jobs
    public function jobsIndex(TenantContext $context): View
    {
        $this->authorizeAction($context, 'repair.jobs.view');
        $businessId = (int) $context->businessId();
        $status = request('status');
        $query = RepairJob::query()->where('business_id', $businessId)
            ->with(['customer', 'device', 'vehicle', 'assignedEmployee'])
            ->orderByDesc('created_at');
        if ($status) {
            $query->where('status', $status);
        }
        return view('tenant.repair.jobs.index', [
            'business' => $context->business(),
            'jobs' => $query->get(),
            'status' => $status,
            'statuses' => RepairJob::STATUSES,
        ]);
    }

    public function jobsCreate(TenantContext $context): View
    {
        $this->authorizeAction($context, 'repair.jobs.create');
        $businessId = (int) $context->businessId();
        return view('tenant.repair.jobs.form', [
            'business' => $context->business(),
            'job' => null,
            'branches' => Branch::query()->where('business_id', $businessId)->where('is_active', true)->get(),
            'customers' => Customer::query()->where('business_id', $businessId)->orderBy('name')->get(),
            'devices' => RepairDevice::query()->where('business_id', $businessId)->orderByDesc('id')->get(),
            'vehicles' => Vehicle::query()->where('business_id', $businessId)->orderBy('registration_number')->get(),
            'employees' => Employee::query()->where('business_id', $businessId)->where('status', 'active')->orderBy('id')->get(),
        ]);
    }

    public function jobsStore(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'repair.jobs.create');
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'job_type' => ['required', 'string', Rule::in(['device', 'vehicle'])],
            'repair_device_id' => ['nullable', 'integer'],
            'vehicle_id' => ['nullable', 'integer'],
            'customer_id' => ['nullable', 'integer'],
            'assigned_employee_id' => ['nullable', 'integer'],
            'customer_complaint' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'warranty_months' => ['nullable', 'integer', 'min:0', 'max:120'],
        ]);
        $branch = $this->findBranch($context, (int) $data['branch_id']);
        $job = $this->service->createJob($context->business(), $branch, $request->user(), $data);
        return redirect()->route('repair.jobs.show', $job)->with('status', 'Repair job '.$job->job_number.' created.');
    }

    public function jobsShow(TenantContext $context, RepairJob $job): View
    {
        $this->authorizeAction($context, 'repair.jobs.view');
        $this->authorizeRecord($context, $job->business_id);
        $job->load(['device', 'vehicle', 'customer', 'assignedEmployee', 'branch', 'items.product', 'statusHistory.changedBy', 'payments', 'attachments', 'warrantyClaims']);
        $businessId = (int) $context->businessId();
        return view('tenant.repair.jobs.show', [
            'business' => $context->business(),
            'job' => $job,
            'employees' => Employee::query()->where('business_id', $businessId)->where('status', 'active')->orderBy('id')->get(),
            'products' => Product::query()->where('business_id', $businessId)->orderBy('name')->get(),
            'statuses' => RepairJob::STATUSES,
        ]);
    }

    public function jobsEdit(TenantContext $context, RepairJob $job): View
    {
        $this->authorizeAction($context, 'repair.jobs.edit');
        $this->authorizeRecord($context, $job->business_id);
        $businessId = (int) $context->businessId();
        return view('tenant.repair.jobs.edit', [
            'business' => $context->business(),
            'job' => $job,
            'employees' => Employee::query()->where('business_id', $businessId)->where('status', 'active')->orderBy('id')->get(),
        ]);
    }

    public function jobsUpdate(Request $request, TenantContext $context, RepairJob $job): RedirectResponse
    {
        $this->authorizeAction($context, 'repair.jobs.edit');
        $this->authorizeRecord($context, $job->business_id);
        $data = $request->validate([
            'diagnosis' => ['nullable', 'string', 'max:2000'],
            'customer_complaint' => ['nullable', 'string', 'max:2000'],
            'assigned_employee_id' => ['nullable', 'integer'],
            'warranty_months' => ['nullable', 'integer', 'min:0', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'additional_charges' => ['nullable', 'numeric', 'min:0'],
            'discount_total' => ['nullable', 'numeric', 'min:0'],
            'estimate_status' => ['nullable', 'string', Rule::in(['pending','sent','approved','rejected'])],
        ]);
        if (isset($data['diagnosis'])) $job->diagnosis = $data['diagnosis'];
        if (isset($data['customer_complaint'])) $job->customer_complaint = $data['customer_complaint'];
        if (array_key_exists('assigned_employee_id', $data)) $job->assigned_employee_id = $data['assigned_employee_id'];
        if (isset($data['warranty_months'])) $job->warranty_months = $data['warranty_months'];
        if (isset($data['notes'])) $job->notes = $data['notes'];
        if (isset($data['additional_charges'])) $job->additional_charges = number_format((float) $data['additional_charges'], 2, '.', '');
        if (isset($data['discount_total'])) $job->discount_total = number_format((float) $data['discount_total'], 2, '.', '');
        if (isset($data['estimate_status'])) $job->estimate_status = $data['estimate_status'];
        $job->updated_by = $request->user()->id;
        $job->save();
        $this->service->recalcTotals($job);
        return redirect()->route('repair.jobs.show', $job)->with('status', 'Job updated.');
    }

    public function jobsTransition(Request $request, TenantContext $context, RepairJob $job): RedirectResponse
    {
        $this->authorizeAction($context, 'repair.jobs.transition');
        $this->authorizeRecord($context, $job->business_id);
        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(RepairJob::STATUSES)],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        try {
            $this->service->transition($job, $data['status'], $request->user(), $data['notes'] ?? null);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->route('repair.jobs.show', $job)->withErrors($e->errors());
        }
        return redirect()->route('repair.jobs.show', $job)->with('status', 'Status updated to '.$data['status'].'.');
    }

    public function jobsApprove(Request $request, TenantContext $context, RepairJob $job): RedirectResponse
    {
        $this->authorizeAction($context, 'repair.jobs.approve');
        $this->authorizeRecord($context, $job->business_id);
        $this->service->approveEstimate($job, $request->user());
        return redirect()->route('repair.jobs.show', $job)->with('status', 'Estimate approved.');
    }

    public function jobsDeliver(Request $request, TenantContext $context, RepairJob $job): RedirectResponse
    {
        $this->authorizeAction($context, 'repair.jobs.deliver');
        $this->authorizeRecord($context, $job->business_id);
        try {
            $this->service->transition($job, RepairJob::STATUS_DELIVERED, $request->user(), 'Delivered');
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->route('repair.jobs.show', $job)->withErrors($e->errors());
        }
        return redirect()->route('repair.jobs.show', $job)->with('status', 'Device delivered.');
    }

    public function jobsCancel(Request $request, TenantContext $context, RepairJob $job): RedirectResponse
    {
        $this->authorizeAction($context, 'repair.jobs.transition');
        $this->authorizeRecord($context, $job->business_id);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        try {
            $this->service->cancel($job, $request->user(), $data['reason']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->route('repair.jobs.show', $job)->withErrors($e->errors());
        }
        return redirect()->route('repair.jobs.show', $job)->with('status', 'Job cancelled.');
    }

    public function jobsAddCharge(Request $request, TenantContext $context, RepairJob $job): RedirectResponse
    {
        $this->authorizeAction($context, 'repair.charges.manage');
        $this->authorizeRecord($context, $job->business_id);
        $data = $request->validate([
            'type' => ['required', 'string', Rule::in(['labour', 'part', 'charge'])],
            'description' => ['required', 'string', 'max:255'],
            'product_id' => ['nullable', 'integer'],
            'quantity' => ['required', 'numeric', 'min:0.001'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);
        $this->service->addCharge($context->business(), $job, $data['type'], $data['description'], $data['product_id'] ?? null, (string) $data['quantity'], (string) $data['unit_price'], (string) ($data['tax_rate'] ?? 0), $request->user());
        return redirect()->route('repair.jobs.show', $job)->with('status', 'Charge added.');
    }

    public function jobsRemoveCharge(TenantContext $context, RepairJob $job, int $item): RedirectResponse
    {
        $this->authorizeAction($context, 'repair.charges.manage');
        $this->authorizeRecord($context, $job->business_id);
        $this->service->removeCharge($job, $item);
        return redirect()->route('repair.jobs.show', $job)->with('status', 'Charge removed.');
    }

    public function jobsRecordPayment(Request $request, TenantContext $context, RepairJob $job): RedirectResponse
    {
        $this->authorizeAction($context, 'repair.payments.record');
        $this->authorizeRecord($context, $job->business_id);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', 'string', 'max:40'],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);
        $this->service->recordPayment($job, (string) $data['amount'], $data['method'], $data['reference'] ?? null, $request->user());
        return redirect()->route('repair.jobs.show', $job)->with('status', 'Payment recorded.');
    }

    public function jobsAddAttachment(Request $request, TenantContext $context, RepairJob $job): RedirectResponse
    {
        $this->authorizeAction($context, 'repair.jobs.edit');
        $this->authorizeRecord($context, $job->business_id);

        $data = $request->validate([
            'file' => ['required', 'file', 'max:5120'],
            'type' => ['nullable', 'string', 'max:40'],
        ]);

        $path = $request->file('file')->store('repair-jobs/'.$job->id, 'local');

        $attachment = new \App\Models\RepairAttachment([
            'repair_job_id' => $job->id,
            'path' => $path,
            'type' => $data['type'] ?? 'file',
            'uploaded_by' => $request->user()->id,
        ]);
        $attachment->business_id = $job->business_id;
        $attachment->save();

        return redirect()->route('repair.jobs.show', $job)->with('status', 'Attachment uploaded.');
    }

    public function jobsAddWarrantyClaim(Request $request, TenantContext $context, RepairJob $job): RedirectResponse
    {
        $this->authorizeAction($context, 'repair.warranty.manage');
        $this->authorizeRecord($context, $job->business_id);
        $data = $request->validate(['description' => ['required', 'string', 'max:500']]);
        $this->service->addWarrantyClaim($job, $data['description'], $request->user());
        return redirect()->route('repair.jobs.show', $job)->with('status', 'Warranty claim added.');
    }
}
