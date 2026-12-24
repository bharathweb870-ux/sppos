<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Branch;
use App\Models\Business;
use App\Models\Role;
use App\Models\UserRole;
use App\Models\CashMovement;
use App\Models\CashRegisterSession;
use App\Services\CashRegisterService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CashRegisterController extends Controller
{
    use UsesTenantAccess;

    public function index(TenantContext $context, CashRegisterService $registers): View
    {
        abort_unless(
            $context->isSet() && (
                $context->hasPermission('sales.view')
                || $context->hasPermission('sales.create')
                || $context->hasPermission('finance.view')
            ),
            403
        );

        $business = $context->business();

        $branches = Branch::query()
            ->where('business_id', $business->id)
            ->where('is_active', true)
            ->when($context->hasBranchRestriction(), fn ($query) => $query->whereIn('id', $context->branchIds() ?? []))
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        $openSessions = CashRegisterSession::query()
            ->where('business_id', $business->id)
            ->where('user_id', auth()->id())
            ->where('status', CashRegisterSession::STATUS_OPEN)
            ->with(['branch', 'movements' => fn ($query) => $query->orderByDesc('id')])
            ->orderByDesc('id')
            ->get();

        $expected = [];

        foreach ($openSessions as $session) {
            $expected[$session->id] = $registers->expectedBalance($session);
        }

        $history = CashRegisterSession::query()
            ->where('business_id', $business->id)
            ->where('user_id', auth()->id())
            ->where('status', CashRegisterSession::STATUS_CLOSED)
            ->with('branch')
            ->orderByDesc('closed_at')
            ->limit(10)
            ->get();

        return view('tenant.cash.index', [
            'business' => $business,
            'branches' => $branches,
            'openSessions' => $openSessions,
            'expected' => $expected,
            'history' => $history,
            'layout' => ($context->isPosInterface() || session('pos_mode', false)) ? 'layouts.pos' : 'layouts.app',
        ]);
    }

    public function open(Request $request, TenantContext $context, CashRegisterService $registers): RedirectResponse
    {
        $this->authorizeAction($context, 'sales.create');

        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'opening_balance' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ]);

        $branch = $this->findBranch($context, (int) $data['branch_id']);
        $this->authorizeBranch($context, $branch->id);

        if (! $branch->is_active) {
            throw ValidationException::withMessages(['branch_id' => 'This branch is not active.']);
        }

        $registers->openSession($request->user(), $branch, (float) $data['opening_balance']);

        if ($context->isPosInterface()) {
            return redirect()->route('pos.index')->with('status', 'Register session opened for '.$branch->name.'.');
        }

        return redirect()->route('cash.index')->with('status', 'Register session opened for '.$branch->name.'.');
    }

    public function cashMove(Request $request, TenantContext $context, CashRegisterSession $session, CashRegisterService $registers): RedirectResponse
    {
        $this->authorizeAction($context, 'sales.create');
        $this->authorizeSession($context, $request, $session);

        $data = $request->validate([
            'direction' => ['required', 'string', Rule::in(['in', 'out'])],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        if (! $session->isOpen()) {
            throw ValidationException::withMessages(['register' => 'This register session is closed.']);
        }

        $amount = round((float) $data['amount'], 2);
        $type = $data['direction'] === 'in' ? CashMovement::TYPE_CASH_IN : CashMovement::TYPE_CASH_OUT;

        $registers->addMovement(
            $session,
            $type,
            $data['direction'] === 'in' ? $amount : -$amount,
            $request->user()->id,
            null,
            null,
            $data['note'] ?? null
        );

        return redirect()->route('cash.index')->with('status', 'Cash '.($data['direction'] === 'in' ? 'added to' : 'removed from').' the register.');
    }

    public function close(Request $request, TenantContext $context, CashRegisterSession $session, CashRegisterService $registers): RedirectResponse
    {
        $this->authorizeAction($context, 'sales.create');
        $this->authorizeSession($context, $request, $session);

        $data = $request->validate([
            'counted_balance' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ]);

        $session = $registers->closeSession($session, (float) $data['counted_balance']);

        return redirect()->route('cash.index')->with(
            'status',
            'Register closed. Expected '.number_format((float) $session->expected_balance, 2)
            .', counted '.number_format((float) $session->closing_balance, 2)
            .', difference '.number_format((float) $session->difference, 2).'.'
        );
    }

    private function authorizeSession(TenantContext $context, Request $request, CashRegisterSession $session): void
    {
        $this->authorizeRecord($context, $session->business_id);
        abort_unless((int) $session->user_id === (int) $request->user()->id, 403);
        $this->authorizeBranch($context, (int) $session->branch_id);
    }

}
