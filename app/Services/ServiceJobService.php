<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\ServiceCatalogue;
use App\Models\ServiceJob;
use App\Models\ServiceJobCleaningDetail;
use App\Models\ServiceJobItem;
use App\Models\ServiceJobPayment;
use App\Models\ServiceJobStatusHistory;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ServiceJobService
{
    public function __construct(private readonly InvoiceNumberService $invoices, private readonly StockService $stock) {}

    public function createCatalogueItem(Business $business, array $data): ServiceCatalogue
    {
        $item = new ServiceCatalogue([
            'code' => $data['code'] ?? null,
            'name' => $data['name'],
            'category' => $data['category'] ?? null,
            'description' => $data['description'] ?? null,
            'duration_minutes' => (int) ($data['duration_minutes'] ?? 60),
            'base_price' => number_format((float) ($data['base_price'] ?? 0), 2, '.', ''),
            'tax_rate' => number_format((float) ($data['tax_rate'] ?? 0), 2, '.', ''),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
        $item->business_id = $business->id;
        $item->save();

        return $item;
    }

    public function updateCatalogueItem(ServiceCatalogue $item, array $data): ServiceCatalogue
    {
        $item->code = $data['code'] ?? $item->code;
        $item->name = $data['name'] ?? $item->name;
        $item->category = $data['category'] ?? $item->category;
        $item->description = $data['description'] ?? $item->description;
        $item->duration_minutes = (int) ($data['duration_minutes'] ?? $item->duration_minutes);
        $item->base_price = number_format((float) ($data['base_price'] ?? $item->base_price), 2, '.', '');
        $item->tax_rate = number_format((float) ($data['tax_rate'] ?? $item->tax_rate), 2, '.', '');
        if (array_key_exists('is_active', $data)) {
            $item->is_active = (bool) $data['is_active'];
        }
        $item->save();

        return $item;
    }

    public function createJob(Business $business, Branch $branch, User $user, array $data): ServiceJob
    {
        return DB::transaction(function () use ($business, $branch, $user, $data) {
            $jobNumber = $this->invoices->next((int) $business->id, 'service_job', 'SJ');

            $job = new ServiceJob([
                'branch_id' => $branch->id,
                'job_number' => $jobNumber,
                'customer_id' => $data['customer_id'] ?? null,
                'service_id' => $data['service_id'] ?? null,
                'job_type' => $data['job_type'] ?? 'service',
                'description' => $data['description'] ?? null,
                'address' => $data['address'] ?? null,
                'priority' => $data['priority'] ?? 'normal',
                'scheduled_at' => $data['scheduled_at'] ?? null,
                'assigned_employee_id' => $data['assigned_employee_id'] ?? null,
                'estimated_cost' => number_format((float) ($data['estimated_cost'] ?? 0), 2, '.', ''),
                'status' => ServiceJob::STATUS_NEW,
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);
            $job->business_id = $business->id;
            $job->save();

            // Status history.
            ServiceJobStatusHistory::query()->create([
                'business_id' => $business->id,
                'service_job_id' => $job->id,
                'from_status' => null,
                'to_status' => ServiceJob::STATUS_NEW,
                'changed_by' => $user->id,
                'notes' => 'Job created.',
            ]);

            // Cleaning details.
            if (($data['job_type'] ?? 'service') === 'cleaning' && isset($data['cleaning']) && is_array($data['cleaning'])) {
                $c = $data['cleaning'];
                $detail = new ServiceJobCleaningDetail([
                    'job_type' => $c['job_type'] ?? null,
                    'site_name' => $c['site_name'] ?? null,
                    'site_address' => $c['site_address'] ?? null,
                    'property_type' => $c['property_type'] ?? null,
                    'area_size' => isset($c['area_size']) ? number_format((float) $c['area_size'], 2, '.', '') : null,
                    'team_lead_employee_id' => $c['team_lead_employee_id'] ?? null,
                    'team_member_ids' => $c['team_member_ids'] ?? null,
                    'recurring_rule' => $c['recurring_rule'] ?? 'none',
                    'recurring_until' => $c['recurring_until'] ?? null,
                    'checklist' => $c['checklist'] ?? null,
                ]);
                $detail->business_id = $business->id;
                $detail->service_job_id = $job->id;
                $detail->save();
            }

            // If a service is selected, seed a labour charge line from base price.
            if (! empty($data['service_id'])) {
                $service = ServiceCatalogue::query()->withoutGlobalScope('business')
                    ->where('business_id', $business->id)->find($data['service_id']);
                if ($service !== null && (float) $service->base_price > 0) {
                    $this->addCharge($business, $job, 'labour', $service->name, null, 1, (string) $service->base_price, (string) $service->tax_rate, $user);
                }
            }

            $this->recalcTotals($job);

            return $job->fresh(['customer', 'service', 'assignedEmployee', 'items', 'statusHistory', 'cleaningDetail']);
        });
    }

    public function addCharge(Business $business, ServiceJob $job, string $type, string $description, ?int $productId, string $quantity, string $unitPrice, string $taxRate, User $user): ServiceJobItem
    {
        $qty = $quantity;
        $price = $unitPrice;
        $tax = $taxRate;
        $lineTotal = bcmul($qty, $price, 2);
        $taxAmount = bcmul($lineTotal, bcdiv($tax, '100', 4), 2);
        $total = bcadd($lineTotal, $taxAmount, 2);

        $item = new ServiceJobItem([
            'service_job_id' => $job->id,
            'type' => $type,
            'description' => $description,
            'product_id' => $productId,
            'quantity' => number_format((float) $qty, 3, '.', ''),
            'unit_price' => number_format((float) $price, 2, '.', ''),
            'tax_rate' => number_format((float) $tax, 2, '.', ''),
            'total' => number_format((float) $total, 2, '.', ''),
        ]);
        $item->business_id = $business->id;
        $item->save();

        $this->recalcTotals($job);

        return $item;
    }

    public function removeCharge(ServiceJob $job, int $itemId): void
    {
        ServiceJobItem::query()->withoutGlobalScope('business')
            ->where('business_id', $job->business_id)
            ->where('service_job_id', $job->id)
            ->where('id', $itemId)
            ->delete();

        $this->recalcTotals($job);
    }

    public function assign(ServiceJob $job, ?int $employeeId, User $user): ServiceJob
    {
        $job->assigned_employee_id = $employeeId;
        if ($job->status === ServiceJob::STATUS_NEW || $job->status === ServiceJob::STATUS_PENDING || $job->status === ServiceJob::STATUS_CONFIRMED) {
            $job->status = ServiceJob::STATUS_ASSIGNED;
        }
        $job->updated_by = $user->id;
        $job->save();

        ServiceJobStatusHistory::query()->create([
            'business_id' => $job->business_id,
            'service_job_id' => $job->id,
            'from_status' => null,
            'to_status' => $job->status,
            'changed_by' => $user->id,
            'notes' => 'Assigned to employee #'.($employeeId ?? 'none').'.',
        ]);

        return $job->fresh();
    }

    public function transition(ServiceJob $job, string $toStatus, User $user, ?string $notes = null): ServiceJob
    {
        if (! $job->canTransitionTo($toStatus)) {
            throw ValidationException::withMessages([
                'status' => 'Cannot move job from '.$job->status.' to '.$toStatus.'.',
            ]);
        }

        $from = $job->status;
        $job->status = $toStatus;
        $job->updated_by = $user->id;

        if ($toStatus === ServiceJob::STATUS_COMPLETED) {
            $job->completed_at = now();

            // Deduct material charges once (idempotent via stock movement check).
            $already = \App\Models\StockMovement::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $job->business_id)
                ->where('reference_type', 'service_job')
                ->where('reference_id', $job->id)
                ->exists();

            if (! $already) {
                $materials = ServiceJobItem::query()->withoutGlobalScope('business')
                    ->where('business_id', $job->business_id)
                    ->where('service_job_id', $job->id)
                    ->where('type', 'material')
                    ->whereNotNull('product_id')
                    ->get();

                foreach ($materials as $item) {
                    $product = \App\Models\Product::query()->withoutGlobalScope('business')
                        ->where('business_id', $job->business_id)
                        ->whereKey($item->product_id)
                        ->first();

                    if ($product === null || ! $product->track_stock) {
                        continue;
                    }

                    $this->stock->change(
                        (int) $job->business_id,
                        (int) $job->branch_id,
                        (int) $item->product_id,
                        '-'.number_format((float) $item->quantity, 3, '.', ''),
                        'service_job',
                        [
                            'user_id' => $user->id,
                            'reference_type' => 'service_job',
                            'reference_id' => $job->id,
                            'product_name' => $product->name,
                            'unit' => $product->unit,
                        ]
                    );
                }
            }
        }
        if ($toStatus === ServiceJob::STATUS_CANCELLED) {
            $job->cancelled_at = now();
        }

        $job->save();

        ServiceJobStatusHistory::query()->create([
            'business_id' => $job->business_id,
            'service_job_id' => $job->id,
            'from_status' => $from,
            'to_status' => $toStatus,
            'changed_by' => $user->id,
            'notes' => $notes,
        ]);

        return $job->fresh();
    }

    public function cancel(ServiceJob $job, User $user, string $reason): ServiceJob
    {
        return $this->transition($job, ServiceJob::STATUS_CANCELLED, $user, $reason);
    }

    public function recordPayment(ServiceJob $job, string $amount, string $method, ?string $reference, User $user): ServiceJobPayment
    {
        $payment = new ServiceJobPayment([
            'service_job_id' => $job->id,
            'amount' => number_format((float) $amount, 2, '.', ''),
            'method' => $method,
            'reference' => $reference,
            'recorded_by' => $user->id,
        ]);
        $payment->business_id = $job->business_id;
        $payment->save();

        $paid = bcadd((string) $job->paid_total, (string) $amount, 2);
        $due = bcsub((string) $job->total, $paid, 2);
        if (bccomp($due, '0', 2) < 0) {
            $due = '0.00';
        }

        $job->paid_total = number_format((float) $paid, 2, '.', '');
        $job->due_total = number_format((float) $due, 2, '.', '');
        $job->save();

        return $payment;
    }

    public function recalcTotals(ServiceJob $job): void
    {
        $items = ServiceJobItem::query()->withoutGlobalScope('business')
            ->where('business_id', $job->business_id)
            ->where('service_job_id', $job->id)
            ->get();

        $labour = '0'; $materials = '0'; $charges = '0';
        foreach ($items as $item) {
            $line = (string) $item->total;
            if ($item->type === 'labour') {
                $labour = bcadd($labour, $line, 2);
            } elseif ($item->type === 'material') {
                $materials = bcadd($materials, $line, 2);
            } else {
                $charges = bcadd($charges, $line, 2);
            }
        }

        // Recompute tax from per-line tax rate properly.
        $taxTotal = '0';
        foreach ($items as $item) {
            $lineBase = bcmul((string) $item->unit_price, (string) $item->quantity, 2);
            $lineTax = bcmul($lineBase, bcdiv((string) $item->tax_rate, '100', 4), 2);
            $taxTotal = bcadd($taxTotal, $lineTax, 2);
        }

        $additional = (string) $job->additional_charges;
        $discount = (string) $job->discount_total;
        $subtotal = bcadd(bcadd(bcadd($labour, $materials, 2), $charges, 2), $additional, 2);
        $total = bcadd(bcsub($subtotal, $discount, 2), $taxTotal, 2);

        $job->labour_total = number_format((float) $labour, 2, '.', '');
        $job->materials_total = number_format((float) $materials, 2, '.', '');
        $job->additional_charges = number_format((float) $additional, 2, '.', '');
        $job->tax_total = number_format((float) $taxTotal, 2, '.', '');
        $job->total = number_format((float) $total, 2, '.', '');
        $due = bcsub($total, (string) $job->paid_total, 2);
        if (bccomp($due, '0', 2) < 0) {
            $due = '0.00';
        }
        $job->due_total = number_format((float) $due, 2, '.', '');
        $job->save();
    }

    public function customerHistory(int $businessId, int $customerId): \Illuminate\Support\Collection
    {
        return ServiceJob::query()->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('customer_id', $customerId)
            ->with(['service', 'assignedEmployee'])
            ->orderByDesc('created_at')
            ->get();
    }

    public function technicianHistory(int $businessId, int $employeeId): \Illuminate\Support\Collection
    {
        return ServiceJob::query()->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('assigned_employee_id', $employeeId)
            ->orderByDesc('created_at')
            ->get();
    }
}
