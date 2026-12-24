<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\AppointmentBreak;
use App\Models\AppointmentLeave;
use App\Models\AppointmentReminder;
use App\Models\AppointmentService as ApptServiceModel;
use App\Models\AppointmentStaff;
use App\Models\AppointmentStaffService;
use App\Models\AppointmentWorkingHour;
use App\Models\Branch;
use App\Models\Business;
use App\Models\BusinessMembership;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AppointmentService
{
    public function createService(Business $business, array $data): ApptServiceModel
    {
        $s = new ApptServiceModel([
            'name' => $data['name'],
            'category' => $data['category'] ?? null,
            'description' => $data['description'] ?? null,
            'duration_minutes' => (int) ($data['duration_minutes'] ?? 30),
            'price' => number_format((float) ($data['price'] ?? 0), 2, '.', ''),
            'deposit_amount' => number_format((float) ($data['deposit_amount'] ?? 0), 2, '.', ''),
            'tax_rate' => number_format((float) ($data['tax_rate'] ?? 0), 2, '.', ''),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
        $s->business_id = $business->id;
        $s->save();
        return $s;
    }

    public function createStaff(Business $business, array $data): AppointmentStaff
    {
        $isMember = BusinessMembership::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)
            ->where('user_id', (int) $data['user_id'])
            ->where('status', 'active')
            ->exists();
        if (! $isMember) {
            throw ValidationException::withMessages(['user_id' => 'Select an active member of this business.']);
        }

        if (! empty($data['branch_id'])) {
            $branchOk = Branch::query()->withoutGlobalScope('business')
                ->where('business_id', $business->id)->whereKey((int) $data['branch_id'])->exists();
            if (! $branchOk) {
                throw ValidationException::withMessages(['branch_id' => 'Select a valid branch.']);
            }
        }

        $s = new AppointmentStaff([
            'user_id' => $data['user_id'],
            'branch_id' => $data['branch_id'] ?? null,
            'display_name' => $data['display_name'] ?? null,
            'color' => $data['color'] ?? null,
            'skills' => $data['skills'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
        $s->business_id = $business->id;
        $s->save();
        return $s;
    }

    public function assignServiceToStaff(Business $business, int $staffId, int $serviceId): AppointmentStaffService
    {
        $existing = AppointmentStaffService::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)
            ->where('appointment_staff_id', $staffId)
            ->where('appointment_service_id', $serviceId)
            ->first();
        if ($existing) {
            return $existing;
        }
        $a = new AppointmentStaffService([
            'appointment_staff_id' => $staffId,
            'appointment_service_id' => $serviceId,
        ]);
        $a->business_id = $business->id;
        $a->save();
        return $a;
    }

    public function addWorkingHours(Business $business, int $staffId, int $dayOfWeek, string $start, string $end, ?int $branchId = null): AppointmentWorkingHour
    {
        $w = new AppointmentWorkingHour([
            'appointment_staff_id' => $staffId,
            'branch_id' => $branchId,
            'day_of_week' => $dayOfWeek,
            'start_time' => $start,
            'end_time' => $end,
        ]);
        $w->business_id = $business->id;
        $w->save();
        return $w;
    }

    public function addBreak(Business $business, int $staffId, string $date, string $start, string $end, ?string $reason = null): AppointmentBreak
    {
        $b = new AppointmentBreak([
            'appointment_staff_id' => $staffId,
            'break_date' => $date,
            'start_time' => $start,
            'end_time' => $end,
            'reason' => $reason,
        ]);
        $b->business_id = $business->id;
        $b->save();
        return $b;
    }

    public function addLeave(Business $business, int $staffId, string $start, string $end, ?string $reason = null): AppointmentLeave
    {
        $l = new AppointmentLeave([
            'appointment_staff_id' => $staffId,
            'start_date' => $start,
            'end_date' => $end,
            'reason' => $reason,
        ]);
        $l->business_id = $business->id;
        $l->save();
        return $l;
    }

    public function book(Business $business, Branch $branch, User $user, array $data): Appointment
    {
        return DB::transaction(function () use ($business, $branch, $user, $data) {
            $staffId = (int) $data['appointment_staff_id'];

            $staffOk = AppointmentStaff::query()->withoutGlobalScope('business')
                ->where('business_id', $business->id)->whereKey($staffId)->exists();
            if (! $staffOk) {
                throw ValidationException::withMessages(['appointment_staff_id' => 'Select a valid staff member.']);
            }

            if (! empty($data['customer_id'])) {
                $customerOk = Customer::query()->withoutGlobalScope('business')
                    ->where('business_id', $business->id)->whereKey((int) $data['customer_id'])->exists();
                if (! $customerOk) {
                    throw ValidationException::withMessages(['customer_id' => 'Select a valid customer.']);
                }
            }

            $service = null;
            if (! empty($data['appointment_service_id'])) {
                $service = ApptServiceModel::query()->withoutGlobalScope('business')
                    ->where('business_id', $business->id)->find($data['appointment_service_id']);
                if ($service === null) {
                    throw ValidationException::withMessages(['appointment_service_id' => 'Select a valid service.']);
                }
            }

            $duration = (int) ($data['duration_minutes'] ?? ($service?->duration_minutes ?? 30));
            $start = \Carbon\Carbon::parse($data['start_at']);
            $end = (clone $start)->addMinutes($duration);

            // leave check
            $onLeave = AppointmentLeave::query()->withoutGlobalScope('business')
                ->where('business_id', $business->id)
                ->where('appointment_staff_id', $staffId)
                ->whereDate('start_date', '<=', $start->toDateString())
                ->whereDate('end_date', '>=', $start->toDateString())
                ->exists();
            if ($onLeave) {
                throw ValidationException::withMessages(['start_at' => 'Staff is on leave.']);
            }

            // break check
            $breakConflict = AppointmentBreak::query()->withoutGlobalScope('business')
                ->where('business_id', $business->id)
                ->where('appointment_staff_id', $staffId)
                ->whereDate('break_date', $start->toDateString())
                ->get()
                ->contains(function ($b) use ($start, $end) {
                    $bs = \Carbon\Carbon::parse($b->break_date->format('Y-m-d').' '.$b->start_time);
                    $be = \Carbon\Carbon::parse($b->break_date->format('Y-m-d').' '.$b->end_time);
                    return $start < $be && $end > $bs;
                });
            if ($breakConflict) {
                throw ValidationException::withMessages(['start_at' => 'Staff has a break during this time.']);
            }

            // overlap check with lock
            $overlapping = Appointment::query()->withoutGlobalScope('business')
                ->where('business_id', $business->id)
                ->where('appointment_staff_id', $staffId)
                ->whereIn('status', [Appointment::STATUS_BOOKED, Appointment::STATUS_CONFIRMED, Appointment::STATUS_CHECKED_IN])
                ->where('start_at', '<', $end)
                ->where('end_at', '>', $start)
                ->lockForUpdate()
                ->exists();
            if ($overlapping) {
                throw ValidationException::withMessages(['start_at' => 'Time slot already booked.']);
            }

            $price = (string) ($data['price'] ?? ($service?->price ?? 0));
            $deposit = (string) ($data['deposit_amount'] ?? ($service?->deposit_amount ?? 0));

            $appt = new Appointment([
                'branch_id' => $branch->id,
                'customer_id' => $data['customer_id'] ?? null,
                'appointment_staff_id' => $staffId,
                'appointment_service_id' => $service?->id,
                'start_at' => $start,
                'end_at' => $end,
                'duration_minutes' => $duration,
                'status' => Appointment::STATUS_BOOKED,
                'price' => number_format((float) $price, 2, '.', ''),
                'deposit_amount' => number_format((float) $deposit, 2, '.', ''),
                'paid_amount' => number_format((float) ($data['paid_amount'] ?? 0), 2, '.', ''),
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);
            $appt->business_id = $business->id;
            $appt->save();

            // reminder
            if (! empty($data['reminder_minutes'])) {
                $rem = new AppointmentReminder([
                    'appointment_id' => $appt->id,
                    'channel' => $data['reminder_channel'] ?? 'email',
                    'scheduled_at' => (clone $start)->subMinutes((int) $data['reminder_minutes']),
                    'status' => 'pending',
                ]);
                $rem->business_id = $business->id;
                $rem->save();
            }

            return $appt->fresh(['staff', 'service', 'customer']);
        });
    }

    public function reschedule(Appointment $appt, string $newStart, User $user, ?int $newStaffId = null): Appointment
    {
        return DB::transaction(function () use ($appt, $newStart, $user, $newStaffId) {
            $staffId = $newStaffId ?? (int) $appt->appointment_staff_id;
            $staffOk = AppointmentStaff::query()->withoutGlobalScope('business')
                ->where('business_id', $appt->business_id)->whereKey($staffId)->exists();
            if (! $staffOk) {
                throw ValidationException::withMessages(['appointment_staff_id' => 'Select a valid staff member.']);
            }
            $start = \Carbon\Carbon::parse($newStart);
            $end = (clone $start)->addMinutes($appt->duration_minutes);

            $overlapping = Appointment::query()->withoutGlobalScope('business')
                ->where('business_id', $appt->business_id)
                ->where('appointment_staff_id', $staffId)
                ->where('id', '!=', $appt->id)
                ->whereIn('status', [Appointment::STATUS_BOOKED, Appointment::STATUS_CONFIRMED, Appointment::STATUS_CHECKED_IN])
                ->where('start_at', '<', $end)
                ->where('end_at', '>', $start)
                ->lockForUpdate()
                ->exists();
            if ($overlapping) {
                throw ValidationException::withMessages(['start_at' => 'Time slot already booked.']);
            }

            $oldId = $appt->id;
            $appt->status = Appointment::STATUS_RESCHEDULED;
            $appt->save();

            $new = new Appointment([
                'business_id' => $appt->business_id,
                'branch_id' => $appt->branch_id,
                'customer_id' => $appt->customer_id,
                'appointment_staff_id' => $staffId,
                'appointment_service_id' => $appt->appointment_service_id,
                'start_at' => $start,
                'end_at' => $end,
                'duration_minutes' => $appt->duration_minutes,
                'status' => Appointment::STATUS_BOOKED,
                'price' => $appt->price,
                'deposit_amount' => $appt->deposit_amount,
                'paid_amount' => $appt->paid_amount,
                'notes' => $appt->notes,
                'created_by' => $user->id,
                'rescheduled_from' => $oldId,
            ]);
            $new->save();
            return $new->fresh();
        });
    }

    public function cancel(Appointment $appt, User $user, string $reason): Appointment
    {
        $appt->status = Appointment::STATUS_CANCELLED;
        $appt->cancelled_at = now();
        $appt->notes = trim(($appt->notes ?? '')."\nCancelled: ".$reason);
        $appt->save();
        return $appt->fresh();
    }

    public function markNoShow(Appointment $appt, User $user): Appointment
    {
        $appt->status = Appointment::STATUS_NO_SHOW;
        $appt->no_show_at = now();
        $appt->save();
        return $appt->fresh();
    }

    public function recordPayment(Appointment $appt, string $amount): Appointment
    {
        $paid = bcadd((string) $appt->paid_amount, $amount, 2);
        $appt->paid_amount = number_format((float) $paid, 2, '.', '');
        $appt->save();
        return $appt->fresh();
    }

    public function staffPerformance(int $businessId, ?int $staffId = null): \Illuminate\Support\Collection
    {
        $q = Appointment::query()->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->selectRaw('appointment_staff_id, count(*) as total, sum(case when status = "completed" then 1 else 0 end) as completed, sum(price) as revenue')
            ->groupBy('appointment_staff_id');
        if ($staffId) {
            $q->where('appointment_staff_id', $staffId);
        }
        return $q->get();
    }
}
