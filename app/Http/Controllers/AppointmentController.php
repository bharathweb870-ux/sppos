<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Appointment;
use App\Models\AppointmentService as ApptServiceModel;
use App\Models\AppointmentStaff;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\User;
use App\Services\AppointmentService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AppointmentController extends Controller
{
    use UsesTenantAccess;

    public function __construct(private readonly AppointmentService $service) {}

    public function index(TenantContext $context): View
    {
        $this->authorizeAction($context, 'appointment.view');
        $businessId = (int) $context->businessId();
        $date = request('date', now()->format('Y-m-d'));
        $staffId = request('staff_id');
        $query = Appointment::query()->where('business_id', $businessId)
            ->with(['customer', 'staff', 'service'])
            ->whereDate('start_at', $date)
            ->orderBy('start_at');
        if ($staffId) {
            $query->where('appointment_staff_id', $staffId);
        }
        return view('tenant.appointment.index', [
            'business' => $context->business(),
            'appointments' => $query->get(),
            'date' => $date,
            'staffs' => AppointmentStaff::query()->where('business_id', $businessId)->where('is_active', true)->get(),
            'services' => ApptServiceModel::query()->where('business_id', $businessId)->where('is_active', true)->get(),
        ]);
    }

    public function servicesIndex(TenantContext $context): View
    {
        $this->authorizeAction($context, 'appointment.services.view');
        $businessId = (int) $context->businessId();
        return view('tenant.appointment.services.index', [
            'business' => $context->business(),
            'services' => ApptServiceModel::query()->where('business_id', $businessId)->orderBy('name')->get(),
        ]);
    }

    public function servicesStore(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'appointment.services.manage');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:1000'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'deposit_amount' => ['nullable', 'numeric', 'min:0'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);
        $this->service->createService($context->business(), $data);
        return redirect()->route('appointment.services.index')->with('status', 'Service saved.');
    }

    public function staffIndex(TenantContext $context): View
    {
        $this->authorizeAction($context, 'appointment.staff.view');
        $businessId = (int) $context->businessId();
        return view('tenant.appointment.staff.index', [
            'business' => $context->business(),
            'staffs' => AppointmentStaff::query()->where('business_id', $businessId)->with('user')->get(),
            'users' => User::query()->whereHas('memberships', fn ($q) => $q->where('business_id', $businessId)->where('status', 'active'))->get(),
        ]);
    }

    public function staffStore(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'appointment.staff.manage');
        $businessId = (int) $context->businessId();
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'branch_id' => ['nullable', 'integer'],
            'display_name' => ['nullable', 'string', 'max:150'],
            'color' => ['nullable', 'string', 'max:20'],
            'skills' => ['nullable', 'string', 'max:500'],
        ]);
        $this->service->createStaff($context->business(), $data);
        return redirect()->route('appointment.staff.index')->with('status', 'Staff saved.');
    }

    public function create(TenantContext $context): View
    {
        $this->authorizeAction($context, 'appointment.book');
        $businessId = (int) $context->businessId();
        return view('tenant.appointment.form', [
            'business' => $context->business(),
            'branches' => Branch::query()->where('business_id', $businessId)->where('is_active', true)->get(),
            'customers' => Customer::query()->where('business_id', $businessId)->orderBy('name')->get(),
            'services' => ApptServiceModel::query()->where('business_id', $businessId)->where('is_active', true)->get(),
            'staffs' => AppointmentStaff::query()->where('business_id', $businessId)->where('is_active', true)->get(),
        ]);
    }

    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'appointment.book');
        $businessId = (int) $context->businessId();
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'customer_id' => ['nullable', 'integer'],
            'appointment_staff_id' => ['required', 'integer'],
            'appointment_service_id' => ['nullable', 'integer'],
            'start_at' => ['required', 'date'],
            'duration_minutes' => ['nullable', 'integer', 'min:5'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'deposit_amount' => ['nullable', 'numeric', 'min:0'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
            'reminder_minutes' => ['nullable', 'integer', 'min:1'],
        ]);
        $branch = $this->findBranch($context, (int) $data['branch_id']);
        $this->authorizeBranch($context, $branch->id);

        try {
            $appt = $this->service->book($context->business(), $branch, $request->user(), $data);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->back()->withErrors($e->errors())->withInput();
        }
        return redirect()->route('appointment.index', ['date' => $appt->start_at->format('Y-m-d')])->with('status', 'Appointment booked.');
    }

    public function show(TenantContext $context, Appointment $appointment): View
    {
        $this->authorizeAction($context, 'appointment.view');
        $this->authorizeRecord($context, $appointment->business_id);
        return view('tenant.appointment.show', [
            'business' => $context->business(),
            'appointment' => $appointment->load(['customer', 'staff', 'service', 'reminders']),
        ]);
    }

    public function reschedule(Request $request, TenantContext $context, Appointment $appointment): RedirectResponse
    {
        $this->authorizeAction($context, 'appointment.reschedule');
        $this->authorizeRecord($context, $appointment->business_id);
        $data = $request->validate([
            'start_at' => ['required', 'date'],
            'appointment_staff_id' => ['nullable', 'integer'],
        ]);
        try {
            $new = $this->service->reschedule($appointment, $data['start_at'], $request->user(), $data['appointment_staff_id'] ?? null);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->back()->withErrors($e->errors());
        }
        return redirect()->route('appointment.index', ['date' => $new->start_at->format('Y-m-d')])->with('status', 'Appointment rescheduled.');
    }

    public function cancel(Request $request, TenantContext $context, Appointment $appointment): RedirectResponse
    {
        $this->authorizeAction($context, 'appointment.cancel');
        $this->authorizeRecord($context, $appointment->business_id);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->service->cancel($appointment, $request->user(), $data['reason']);
        return redirect()->route('appointment.index')->with('status', 'Appointment cancelled.');
    }

    public function noShow(Request $request, TenantContext $context, Appointment $appointment): RedirectResponse
    {
        $this->authorizeAction($context, 'appointment.manage');
        $this->authorizeRecord($context, $appointment->business_id);
        $this->service->markNoShow($appointment, $request->user());
        return redirect()->route('appointment.index')->with('status', 'Marked as no-show.');
    }

    public function recordPayment(Request $request, TenantContext $context, Appointment $appointment): RedirectResponse
    {
        $this->authorizeAction($context, 'appointment.payments.record');
        $this->authorizeRecord($context, $appointment->business_id);
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:0.01']]);
        $this->service->recordPayment($appointment, (string) $data['amount']);
        return redirect()->route('appointment.show', $appointment)->with('status', 'Payment recorded.');
    }

    public function staffPerformance(TenantContext $context): View
    {
        $this->authorizeAction($context, 'appointment.view');
        $businessId = (int) $context->businessId();
        return view('tenant.appointment.performance', [
            'business' => $context->business(),
            'rows' => $this->service->staffPerformance($businessId),
            'staffs' => AppointmentStaff::query()->where('business_id', $businessId)->get(),
        ]);
    }
}
