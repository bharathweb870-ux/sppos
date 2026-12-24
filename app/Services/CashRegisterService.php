<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cash register sessions: open, cash in/out, and close with counted balance.
 * Cash movement amounts are signed: money in is positive, money out is negative.
 */
class CashRegisterService
{
    public function openSessionFor(int $businessId, int $branchId, int $userId): ?CashRegisterSession
    {
        return CashRegisterSession::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('branch_id', $branchId)
            ->where('user_id', $userId)
            ->where('status', CashRegisterSession::STATUS_OPEN)
            ->latest('id')
            ->first();
    }

    public function openSession(User $user, Branch $branch, float $openingBalance): CashRegisterSession
    {
        $businessId = (int) $branch->business_id;

        return DB::transaction(function () use ($user, $branch, $openingBalance, $businessId) {
            $existing = $this->openSessionFor($businessId, $branch->id, $user->id);

            if ($existing !== null) {
                throw ValidationException::withMessages([
                    'register' => 'You already have an open register session for this branch. Close it first.',
                ]);
            }

            $register = CashRegister::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->where('branch_id', $branch->id)
                ->first();

            if ($register === null) {
                $register = new CashRegister([
                    'branch_id' => $branch->id,
                    'name' => 'Main register - '.$branch->name,
                    'is_active' => true,
                ]);
                $register->business_id = $businessId;
                $register->save();
            }

            $session = new CashRegisterSession([
                'branch_id' => $branch->id,
                'cash_register_id' => $register->id,
                'user_id' => $user->id,
                'opening_balance' => number_format(max(0.0, $openingBalance), 2, '.', ''),
                'status' => CashRegisterSession::STATUS_OPEN,
                'opened_at' => now(),
            ]);
            $session->business_id = $businessId;
            $session->save();

            return $session;
        });
    }

    public function expectedBalance(CashRegisterSession $session): float
    {
        $movements = (float) CashMovement::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $session->business_id)
            ->where('cash_register_session_id', $session->id)
            ->sum('amount');

        return round((float) $session->opening_balance + $movements, 2);
    }

    public function addMovement(
        CashRegisterSession $session,
        string $type,
        float $amount,
        ?int $userId,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $note = null,
    ): CashMovement {
        if (! $session->isOpen()) {
            throw ValidationException::withMessages([
                'register' => 'This register session is closed.',
            ]);
        }

        $movement = new CashMovement([
            'branch_id' => $session->branch_id,
            'cash_register_session_id' => $session->id,
            'user_id' => $userId,
            'type' => $type,
            'amount' => number_format(round($amount, 2), 2, '.', ''),
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'note' => $note,
        ]);
        $movement->business_id = $session->business_id;
        $movement->save();

        return $movement;
    }

    public function closeSession(CashRegisterSession $session, float $countedBalance): CashRegisterSession
    {
        if (! $session->isOpen()) {
            throw ValidationException::withMessages([
                'register' => 'This register session is already closed.',
            ]);
        }

        $expected = $this->expectedBalance($session);
        $counted = round(max(0.0, $countedBalance), 2);

        $session->expected_balance = number_format($expected, 2, '.', '');
        $session->closing_balance = number_format($counted, 2, '.', '');
        $session->difference = number_format(round($counted - $expected, 2), 2, '.', '');
        $session->status = CashRegisterSession::STATUS_CLOSED;
        $session->closed_at = now();
        $session->save();

        return $session;
    }
}
