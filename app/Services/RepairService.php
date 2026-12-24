<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Product;
use App\Models\RepairAttachment;
use App\Models\RepairDevice;
use App\Models\RepairJob;
use App\Models\RepairJobItem;
use App\Models\RepairJobStatusHistory;
use App\Models\RepairPayment;
use App\Models\RepairWarrantyClaim;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleServiceHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RepairService
{
    public function __construct(
        private readonly InvoiceNumberService $invoices,
        private readonly StockService $stock,
    ) {}

    public function registerDevice(Business $business, array $data): RepairDevice
    {
        $d = new RepairDevice([
            'customer_id' => $data['customer_id'] ?? null,
            'device_type' => $data['device_type'],
            'brand' => $data['brand'] ?? null,
            'model' => $data['model'] ?? null,
            'serial_imei' => $data['serial_imei'] ?? null,
            'condition' => $data['condition'] ?? null,
            'accessories' => $data['accessories'] ?? null,
            'complaint' => $data['complaint'] ?? null,
            'physical_notes' => $data['physical_notes'] ?? null,
            'received_at' => $data['received_at'] ?? now(),
            'expected_completion_at' => $data['expected_completion_at'] ?? null,
        ]);
        $d->business_id = $business->id;
        $d->save();
        return $d;
    }

    public function updateDevice(RepairDevice $device, array $data): RepairDevice
    {
        foreach (['customer_id','device_type','brand','model','serial_imei','condition','accessories','complaint','physical_notes','expected_completion_at'] as $f) {
            if (array_key_exists($f, $data)) {
                $device->{$f} = $data[$f];
            }
        }
        $device->save();
        return $device;
    }

    public function registerVehicle(Business $business, array $data): Vehicle
    {
        $v = new Vehicle([
            'customer_id' => $data['customer_id'] ?? null,
            'registration_number' => $data['registration_number'],
            'make' => $data['make'] ?? null,
            'model' => $data['model'] ?? null,
            'year' => $data['year'] ?? null,
            'vehicle_type' => $data['vehicle_type'] ?? null,
            'odometer' => $data['odometer'] ?? null,
            'vin' => $data['vin'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);
        $v->business_id = $business->id;
        $v->save();
        return $v;
    }

    public function createJob(Business $business, Branch $branch, User $user, array $data): RepairJob
    {
        return DB::transaction(function () use ($business, $branch, $user, $data) {
            $jobNumber = $this->invoices->next((int) $business->id, 'repair_job', 'RJ');

            $job = new RepairJob([
                'branch_id' => $branch->id,
                'job_number' => $jobNumber,
                'repair_device_id' => $data['repair_device_id'] ?? null,
                'vehicle_id' => $data['vehicle_id'] ?? null,
                'customer_id' => $data['customer_id'] ?? null,
                'assigned_employee_id' => $data['assigned_employee_id'] ?? null,
                'job_type' => $data['job_type'] ?? 'device',
                'customer_complaint' => $data['customer_complaint'] ?? null,
                'status' => RepairJob::STATUS_RECEIVED,
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);
            $job->business_id = $business->id;
            $job->save();

            RepairJobStatusHistory::query()->create([
                'business_id' => $business->id,
                'repair_job_id' => $job->id,
                'from_status' => null,
                'to_status' => RepairJob::STATUS_RECEIVED,
                'changed_by' => $user->id,
                'notes' => 'Job created.',
            ]);

            return $job->fresh(['device', 'vehicle', 'customer', 'assignedEmployee']);
        });
    }

    public function addCharge(Business $business, RepairJob $job, string $type, string $description, ?int $productId, string $quantity, string $unitPrice, string $taxRate, User $user): RepairJobItem
    {
        $qty = $quantity; $price = $unitPrice; $tax = $taxRate;
        $lineTotal = bcmul($qty, $price, 2);
        $taxAmount = bcmul($lineTotal, bcdiv($tax, '100', 4), 2);
        $total = bcadd($lineTotal, $taxAmount, 2);

        $item = new RepairJobItem([
            'repair_job_id' => $job->id,
            'type' => $type,
            'description' => $description,
            'product_id' => $productId,
            'quantity' => number_format((float) $qty, 3, '.', ''),
            'unit_price' => number_format((float) $price, 2, '.', ''),
            'tax_rate' => number_format((float) $tax, 2, '.', ''),
            'total' => number_format((float) $total, 2, '.', ''),
            'deducted' => false,
        ]);
        $item->business_id = $business->id;
        $item->save();

        $this->recalcTotals($job);
        return $item;
    }

    public function removeCharge(RepairJob $job, int $itemId): void
    {
        RepairJobItem::query()->withoutGlobalScope('business')
            ->where('business_id', $job->business_id)
            ->where('repair_job_id', $job->id)
            ->where('id', $itemId)
            ->delete();
        $this->recalcTotals($job);
    }

    public function assign(RepairJob $job, ?int $employeeId, User $user): RepairJob
    {
        $job->assigned_employee_id = $employeeId;
        $job->updated_by = $user->id;
        $job->save();
        return $job->fresh();
    }

    public function setDiagnosis(RepairJob $job, ?string $diagnosis, User $user): RepairJob
    {
        $job->diagnosis = $diagnosis;
        $job->updated_by = $user->id;
        $job->save();
        return $job->fresh();
    }

    public function transition(RepairJob $job, string $toStatus, User $user, ?string $notes = null): RepairJob
    {
        if (! $job->canTransitionTo($toStatus)) {
            throw ValidationException::withMessages([
                'status' => 'Cannot move job from '.$job->status.' to '.$toStatus.'.',
            ]);
        }

        $from = $job->status;
        $job->status = $toStatus;
        $job->updated_by = $user->id;

        if ($toStatus === RepairJob::STATUS_COMPLETED) {
            $job->completed_at = now();
            // Deduct parts.
            $this->deductParts($job, $user);
            // Set warranty dates if applicable.
            if ($job->warranty_months > 0 && $job->warranty_start === null) {
                $job->warranty_start = now()->toDateString();
                $job->warranty_end = now()->addMonths($job->warranty_months)->toDateString();
            }
        }
        if ($toStatus === RepairJob::STATUS_DELIVERED) {
            $job->delivered_at = now();
            // Vehicle service history.
            if ($job->vehicle_id !== null) {
                $vh = new VehicleServiceHistory([
                    'vehicle_id' => $job->vehicle_id,
                    'repair_job_id' => $job->id,
                    'service_date' => now()->toDateString(),
                    'odometer' => $job->vehicle?->odometer,
                    'notes' => $job->diagnosis,
                ]);
                $vh->business_id = $job->business_id;
                $vh->save();
            }
        }
        if ($toStatus === RepairJob::STATUS_CANCELLED) {
            $job->cancelled_at = now();
        }

        $job->save();

        RepairJobStatusHistory::query()->create([
            'business_id' => $job->business_id,
            'repair_job_id' => $job->id,
            'from_status' => $from,
            'to_status' => $toStatus,
            'changed_by' => $user->id,
            'notes' => $notes,
        ]);

        return $job->fresh();
    }

    public function approveEstimate(RepairJob $job, User $user): RepairJob
    {
        $job->estimate_status = 'approved';
        $job->updated_by = $user->id;
        $job->save();
        return $job->fresh();
    }

    public function rejectEstimate(RepairJob $job, User $user): RepairJob
    {
        $job->estimate_status = 'rejected';
        $job->updated_by = $user->id;
        $job->save();
        return $job->fresh();
    }

    public function cancel(RepairJob $job, User $user, string $reason): RepairJob
    {
        return $this->transition($job, RepairJob::STATUS_CANCELLED, $user, $reason);
    }

    public function recordPayment(RepairJob $job, string $amount, string $method, ?string $reference, User $user): RepairPayment
    {
        $payment = new RepairPayment([
            'repair_job_id' => $job->id,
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

    public function recalcTotals(RepairJob $job): void
    {
        $items = RepairJobItem::query()->withoutGlobalScope('business')
            ->where('business_id', $job->business_id)
            ->where('repair_job_id', $job->id)
            ->get();

        $labour = '0'; $parts = '0'; $charges = '0'; $taxTotal = '0';
        foreach ($items as $item) {
            $lineBase = bcmul((string) $item->unit_price, (string) $item->quantity, 2);
            $lineTax = bcmul($lineBase, bcdiv((string) $item->tax_rate, '100', 4), 2);
            $taxTotal = bcadd($taxTotal, $lineTax, 2);

            if ($item->type === 'labour') {
                $labour = bcadd($labour, (string) $item->total, 2);
            } elseif ($item->type === 'part') {
                $parts = bcadd($parts, (string) $item->total, 2);
            } else {
                $charges = bcadd($charges, (string) $item->total, 2);
            }
        }

        $additional = (string) $job->additional_charges;
        $discount = (string) $job->discount_total;
        $subtotal = bcadd(bcadd(bcadd(bcadd($labour, $parts, 2), $charges, 2), $additional, 2), '0', 2);
        $total = bcadd(bcsub($subtotal, $discount, 2), $taxTotal, 2);

        $job->labour_total = number_format((float) $labour, 2, '.', '');
        $job->parts_total = number_format((float) $parts, 2, '.', '');
        $job->tax_total = number_format((float) $taxTotal, 2, '.', '');
        $job->total = number_format((float) $total, 2, '.', '');
        $due = bcsub($total, (string) $job->paid_total, 2);
        if (bccomp($due, '0', 2) < 0) {
            $due = '0.00';
        }
        $job->due_total = number_format((float) $due, 2, '.', '');
        $job->save();
    }

    private function deductParts(RepairJob $job, User $user): void
    {
        $items = RepairJobItem::query()->withoutGlobalScope('business')
            ->where('business_id', $job->business_id)
            ->where('repair_job_id', $job->id)
            ->where('type', 'part')
            ->where('deducted', false)
            ->get();

        foreach ($items as $item) {
            if ($item->product_id === null) {
                continue;
            }
            $this->stock->change(
                (int) $job->business_id,
                (int) $job->branch_id,
                (int) $item->product_id,
                '-'.number_format((float) $item->quantity, 3, '.', ''),
                'repair_part',
                [
                    'user_id' => $user->id,
                    'reference_type' => 'repair_job',
                    'reference_id' => $job->id,
                    'reason' => 'Parts for repair job '.$job->job_number,
                    'product_name' => $item->product?->name,
                ]
            );
            $item->deducted = true;
            $item->save();
        }
    }

    public function addWarrantyClaim(RepairJob $job, string $description, User $user): RepairWarrantyClaim
    {
        $claim = new RepairWarrantyClaim([
            'repair_job_id' => $job->id,
            'claim_date' => now()->toDateString(),
            'description' => $description,
            'status' => 'open',
            'handled_by' => $user->id,
        ]);
        $claim->business_id = $job->business_id;
        $claim->save();
        return $claim;
    }
}
