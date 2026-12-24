<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Product;
use App\Models\ServiceCatalogue;
use App\Models\ServiceJob;
use App\Services\ServiceJobService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ServiceJobController extends Controller
{
    use UsesTenantAccess;

    public function __construct(private readonly ServiceJobService $service) {}

    // ---- Catalogue ----

    public function catalogueIndex(TenantContext $context): View
    {
        $this->authorizeAction($context, 'service.catalogue.view');
        $businessId = (int) $context->businessId();

        return view('tenant.service.catalogue.index', [
            'business' => $context->business(),
            'items' => ServiceCatalogue::query()->where('business_id', $businessId)->orderBy('name')->get(),
        ]);
    }

    public function catalogueCreate(TenantContext $context): View
    {
        $this->authorizeAction($context, 'service.catalogue.manage');

        return view('tenant.service.catalogue.form', [
            'business' => $context->business(),
            'item' => null,
        ]);
    }

    public function catalogueStore(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'service.catalogue.manage');
        $business = $context->business();
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'base_price' => ['nullable', 'numeric', 'min:0'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $this->service->createCatalogueItem($business, $data);

        return redirect()->route('service.catalogue.index')->with('status', 'Service saved.');
    }

    public function catalogueEdit(TenantContext $context, ServiceCatalogue $service): View
    {
        $this->authorizeAction($context, 'service.catalogue.manage');
        $this->authorizeRecord($context, $service->business_id);

        return view('tenant.service.catalogue.form', [
            'business' => $context->business(),
            'item' => $service,
        ]);
    }

    public function catalogueUpdate(Request $request, TenantContext $context, ServiceCatalogue $service): RedirectResponse
    {
        $this->authorizeAction($context, 'service.catalogue.manage');
        $this->authorizeRecord($context, $service->business_id);

        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'base_price' => ['nullable', 'numeric', 'min:0'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $this->service->updateCatalogueItem($service, $data);

        return redirect()->route('service.catalogue.index')->with('status', 'Service updated.');
    }

    public function catalogueDestroy(TenantContext $context, ServiceCatalogue $service): RedirectResponse
    {
        $this->authorizeAction($context, 'service.catalogue.manage');
        $this->authorizeRecord($context, $service->business_id);

        $service->delete();

        return redirect()->route('service.catalogue.index')->with('status', 'Service deleted.');
    }

    // ---- Jobs ----

    public function jobsIndex(TenantContext $context): View
    {
        $this->authorizeAction($context, 'service.jobs.view');
        $businessId = (int) $context->businessId();

        $status = request('status');
        $query = ServiceJob::query()->where('business_id', $businessId)
            ->with(['customer', 'service', 'assignedEmployee'])
            ->orderByDesc('created_at');

        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        return view('tenant.service.jobs.index', [
            'business' => $context->business(),
            'jobs' => $query->get(),
            'status' => $status,
            'statuses' => ServiceJob::STATUSES,
        ]);
    }

    public function jobsCreate(TenantContext $context): View
    {
        $this->authorizeAction($context, 'service.jobs.create');
        $businessId = (int) $context->businessId();

        return view('tenant.service.jobs.form', [
            'business' => $context->business(),
            'job' => null,
            'branches' => Branch::query()->where('business_id', $businessId)->where('is_active', true)->get(),
            'customers' => Customer::query()->where('business_id', $businessId)->orderBy('name')->get(),
            'services' => ServiceCatalogue::query()->where('business_id', $businessId)->where('is_active', true)->orderBy('name')->get(),
            'employees' => Employee::query()->where('business_id', $businessId)->where('status', 'active')->orderBy('id')->get(),
        ]);
    }

    public function jobsStore(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'service.jobs.create');
        $business = $context->business();
        $businessId = (int) $business->id;

        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'customer_id' => ['nullable', 'integer'],
            'service_id' => ['nullable', 'integer'],
            'job_type' => ['required', 'string', Rule::in(['service', 'cleaning'])],
            'description' => ['nullable', 'string', 'max:2000'],
            'address' => ['nullable', 'string', 'max:500'],
            'priority' => ['nullable', 'string', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'scheduled_at' => ['nullable', 'date'],
            'assigned_employee_id' => ['nullable', 'integer'],
            'estimated_cost' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            // cleaning details
            'cleaning_job_type' => ['nullable', 'string', 'max:60'],
            'site_name' => ['nullable', 'string', 'max:150'],
            'site_address' => ['nullable', 'string', 'max:500'],
            'property_type' => ['nullable', 'string', 'max:60'],
            'area_size' => ['nullable', 'numeric', 'min:0'],
            'team_lead_employee_id' => ['nullable', 'integer'],
            'team_member_ids' => ['nullable', 'array'],
            'recurring_rule' => ['nullable', 'string', 'max:60'],
            'recurring_until' => ['nullable', 'date'],
        ]);

        $branch = $this->findBranch($context, (int) $data['branch_id']);

        $cleaning = null;
        if ($data['job_type'] === 'cleaning') {
            $cleaning = [
                'job_type' => $data['cleaning_job_type'] ?? null,
                'site_name' => $data['site_name'] ?? null,
                'site_address' => $data['site_address'] ?? null,
                'property_type' => $data['property_type'] ?? null,
                'area_size' => $data['area_size'] ?? null,
                'team_lead_employee_id' => $data['team_lead_employee_id'] ?? null,
                'team_member_ids' => $data['team_member_ids'] ?? null,
                'recurring_rule' => $data['recurring_rule'] ?? 'none',
                'recurring_until' => $data['recurring_until'] ?? null,
            ];
        }

        $job = $this->service->createJob($context->business(), $branch, $request->user(), array_merge($data, [
            'cleaning' => $cleaning,
        ]));

        return redirect()->route('service.jobs.show', $job)->with('status', 'Job '.$job->job_number.' created.');
    }

    public function jobsShow(TenantContext $context, ServiceJob $job): View
    {
        $this->authorizeAction($context, 'service.jobs.view');
        $this->authorizeRecord($context, $job->business_id);

        $job->load(['customer', 'service', 'assignedEmployee', 'branch', 'items.product', 'statusHistory.changedBy', 'payments', 'attachments', 'cleaningDetail.teamLead']);

        $businessId = (int) $context->businessId();

        return view('tenant.service.jobs.show', [
            'business' => $context->business(),
            'job' => $job,
            'customers' => Customer::query()->where('business_id', $businessId)->orderBy('name')->get(),
            'employees' => Employee::query()->where('business_id', $businessId)->where('status', 'active')->orderBy('id')->get(),
            'products' => Product::query()->where('business_id', $businessId)->orderBy('name')->get(),
            'statuses' => ServiceJob::STATUSES,
        ]);
    }

    public function jobsEdit(TenantContext $context, ServiceJob $job): View
    {
        $this->authorizeAction($context, 'service.jobs.edit');
        $this->authorizeRecord($context, $job->business_id);

        $businessId = (int) $context->businessId();

        return view('tenant.service.jobs.form', [
            'business' => $context->business(),
            'job' => $job,
            'branches' => Branch::query()->where('business_id', $businessId)->where('is_active', true)->get(),
            'customers' => Customer::query()->where('business_id', $businessId)->orderBy('name')->get(),
            'services' => ServiceCatalogue::query()->where('business_id', $businessId)->where('is_active', true)->orderBy('name')->get(),
            'employees' => Employee::query()->where('business_id', $businessId)->where('status', 'active')->orderBy('id')->get(),
        ]);
    }

    public function jobsUpdate(Request $request, TenantContext $context, ServiceJob $job): RedirectResponse
    {
        $this->authorizeAction($context, 'service.jobs.edit');
        $this->authorizeRecord($context, $job->business_id);

        $data = $request->validate([
            'customer_id' => ['nullable', 'integer'],
            'service_id' => ['nullable', 'integer'],
            'description' => ['nullable', 'string', 'max:2000'],
            'address' => ['nullable', 'string', 'max:500'],
            'priority' => ['nullable', 'string', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'scheduled_at' => ['nullable', 'date'],
            'estimated_cost' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'additional_charges' => ['nullable', 'numeric', 'min:0'],
            'discount_total' => ['nullable', 'numeric', 'min:0'],
        ]);

        $job->customer_id = $data['customer_id'] ?? $job->customer_id;
        $job->service_id = $data['service_id'] ?? $job->service_id;
        $job->description = $data['description'] ?? $job->description;
        $job->address = $data['address'] ?? $job->address;
        $job->priority = $data['priority'] ?? $job->priority;
        $job->scheduled_at = $data['scheduled_at'] ?? $job->scheduled_at;
        $job->estimated_cost = isset($data['estimated_cost']) ? number_format((float) $data['estimated_cost'], 2, '.', '') : $job->estimated_cost;
        $job->notes = $data['notes'] ?? $job->notes;
        if (isset($data['additional_charges'])) {
            $job->additional_charges = number_format((float) $data['additional_charges'], 2, '.', '');
        }
        if (isset($data['discount_total'])) {
            $job->discount_total = number_format((float) $data['discount_total'], 2, '.', '');
        }
        $job->updated_by = $request->user()->id;
        $job->save();

        $this->service->recalcTotals($job);

        return redirect()->route('service.jobs.show', $job)->with('status', 'Job updated.');
    }

    public function jobsAssign(Request $request, TenantContext $context, ServiceJob $job): RedirectResponse
    {
        $this->authorizeAction($context, 'service.jobs.assign');
        $this->authorizeRecord($context, $job->business_id);

        $data = $request->validate(['employee_id' => ['nullable', 'integer']]);

        $this->service->assign($job, $data['employee_id'] ?? null, $request->user());

        return redirect()->route('service.jobs.show', $job)->with('status', 'Job assigned.');
    }

    public function jobsTransition(Request $request, TenantContext $context, ServiceJob $job): RedirectResponse
    {
        $this->authorizeAction($context, 'service.jobs.transition');
        $this->authorizeRecord($context, $job->business_id);

        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(ServiceJob::STATUSES)],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->service->transition($job, $data['status'], $request->user(), $data['notes'] ?? null);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->route('service.jobs.show', $job)->withErrors($e->errors());
        }

        return redirect()->route('service.jobs.show', $job)->with('status', 'Status updated to '.$data['status'].'.');
    }

    public function jobsCancel(Request $request, TenantContext $context, ServiceJob $job): RedirectResponse
    {
        $this->authorizeAction($context, 'service.jobs.cancel');
        $this->authorizeRecord($context, $job->business_id);

        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        try {
            $this->service->cancel($job, $request->user(), $data['reason']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->route('service.jobs.show', $job)->withErrors($e->errors());
        }

        return redirect()->route('service.jobs.show', $job)->with('status', 'Job cancelled.');
    }

    public function jobsAddCharge(Request $request, TenantContext $context, ServiceJob $job): RedirectResponse
    {
        $this->authorizeAction($context, 'service.charges.manage');
        $this->authorizeRecord($context, $job->business_id);

        $data = $request->validate([
            'type' => ['required', 'string', Rule::in(['labour', 'material', 'charge'])],
            'description' => ['required', 'string', 'max:255'],
            'product_id' => ['nullable', 'integer'],
            'quantity' => ['required', 'numeric', 'min:0.001'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $business = $context->business();

        $this->service->addCharge(
            $business, $job, $data['type'], $data['description'],
            $data['product_id'] ?? null,
            (string) $data['quantity'], (string) $data['unit_price'],
            (string) ($data['tax_rate'] ?? 0), $request->user()
        );

        return redirect()->route('service.jobs.show', $job)->with('status', 'Charge added.');
    }

    public function jobsRemoveCharge(TenantContext $context, ServiceJob $job, int $item): RedirectResponse
    {
        $this->authorizeAction($context, 'service.charges.manage');
        $this->authorizeRecord($context, $job->business_id);

        $this->service->removeCharge($job, $item);

        return redirect()->route('service.jobs.show', $job)->with('status', 'Charge removed.');
    }

    public function jobsRecordPayment(Request $request, TenantContext $context, ServiceJob $job): RedirectResponse
    {
        $this->authorizeAction($context, 'service.payments.record');
        $this->authorizeRecord($context, $job->business_id);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', 'string', 'max:40'],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);

        $this->service->recordPayment($job, (string) $data['amount'], $data['method'], $data['reference'] ?? null, $request->user());

        return redirect()->route('service.jobs.show', $job)->with('status', 'Payment recorded.');
    }

    public function jobsAddAttachment(Request $request, TenantContext $context, ServiceJob $job): RedirectResponse
    {
        $this->authorizeAction($context, 'service.jobs.edit');
        $this->authorizeRecord($context, $job->business_id);

        $data = $request->validate([
            'file' => ['required', 'file', 'max:5120'],
            'type' => ['nullable', 'string', 'max:40'],
        ]);

        $path = $request->file('file')->store('service-jobs/'.$job->id, 'local');

        $attachment = new \App\Models\ServiceJobAttachment([
            'service_job_id' => $job->id,
            'path' => $path,
            'type' => $data['type'] ?? 'file',
            'uploaded_by' => $request->user()->id,
        ]);
        $attachment->business_id = $job->business_id;
        $attachment->save();

        return redirect()->route('service.jobs.show', $job)->with('status', 'Attachment uploaded.');
    }

    public function customerHistory(TenantContext $context, int $customer): View
    {
        $this->authorizeAction($context, 'service.jobs.view');
        $businessId = (int) $context->businessId();

        $jobs = $this->service->customerHistory($businessId, $customer);

        return view('tenant.service.jobs.customer-history', [
            'business' => $context->business(),
            'jobs' => $jobs,
            'customer' => Customer::query()->where('business_id', $businessId)->findOrFail($customer),
        ]);
    }
}
