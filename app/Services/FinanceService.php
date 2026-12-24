<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Expense;
use App\Models\PurchaseOrder;
use App\Models\SupplierPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinanceService
{
    public function recordCustomerPayment(int $businessId, int $customerId, ?int $branchId, User $user, float $amount, string $method, ?string $reference, ?string $note): CustomerPayment
    {
        return DB::transaction(function () use ($businessId, $customerId, $branchId, $user, $amount, $method, $reference, $note) {
            $customer = Customer::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->lockForUpdate()
                ->findOrFail($customerId);

            if (bccomp(number_format($amount, 2, '.', ''), (string) $customer->outstanding_balance, 2) > 0) {
                throw ValidationException::withMessages([
                    'amount' => 'Payment amount cannot exceed the customer outstanding balance of '.number_format((float) $customer->outstanding_balance, 2).'.',
                ]);
            }

            $payment = new CustomerPayment([
                'customer_id' => $customer->id,
                'branch_id' => $branchId,
                'received_by' => $user->id,
                'amount' => number_format($amount, 2, '.', ''),
                'method' => $method,
                'reference' => $reference,
                'note' => $note,
                'paid_at' => now(),
            ]);
            $payment->business_id = $businessId;
            $payment->save();

            $customer->outstanding_balance = bcsub((string) $customer->outstanding_balance, number_format($amount, 2, '.', ''), 2);
            if (bccomp((string) $customer->outstanding_balance, '0', 2) < 0) {
                $customer->outstanding_balance = '0.00';
            }
            $customer->save();

            return $payment;
        });
    }

    public function recordSupplierPayment(int $businessId, int $supplierId, ?int $purchaseOrderId, ?int $branchId, User $user, float $amount, string $method, ?string $reference, ?string $note): SupplierPayment
    {
        return DB::transaction(function () use ($businessId, $supplierId, $purchaseOrderId, $branchId, $user, $amount, $method, $reference, $note) {
            $payment = new SupplierPayment([
                'supplier_id' => $supplierId,
                'purchase_order_id' => $purchaseOrderId,
                'branch_id' => $branchId,
                'paid_by' => $user->id,
                'amount' => number_format($amount, 2, '.', ''),
                'method' => $method,
                'reference' => $reference,
                'note' => $note,
                'paid_at' => now(),
            ]);
            $payment->business_id = $businessId;
            $payment->save();

            if ($purchaseOrderId !== null) {
                $order = PurchaseOrder::query()
                    ->withoutGlobalScope('business')
                    ->where('business_id', $businessId)
                    ->lockForUpdate()
                    ->find($purchaseOrderId);
                if ($order) {
                    $unpaid = bcsub((string) $order->total, (string) $order->paid_amount, 2);
                    if (bccomp(number_format($amount, 2, '.', ''), $unpaid, 2) > 0) {
                        throw ValidationException::withMessages([
                            'amount' => 'Payment amount cannot exceed the unpaid balance of the purchase order ('.number_format((float) $unpaid, 2).').',
                        ]);
                    }
                    $order->paid_amount = bcadd((string) $order->paid_amount, number_format($amount, 2, '.', ''), 2);
                    $order->save();
                }
            }

            return $payment;
        });
    }

    public function createExpense(int $businessId, ?int $branchId, User $user, string $category, string $description, float $amount, string $date, string $method, ?string $reference): Expense
    {
        $expense = new Expense([
            'branch_id' => $branchId,
            'user_id' => $user->id,
            'category' => $category ?: null,
            'description' => $description,
            'amount' => number_format($amount, 2, '.', ''),
            'expense_date' => $date,
            'reference' => $reference,
            'payment_method' => $method,
        ]);
        $expense->business_id = $businessId;
        $expense->save();

        return $expense;
    }

    public function outstandingForPurchaseOrder(PurchaseOrder $order): string
    {
        return bcsub((string) $order->total, (string) $order->paid_amount, 2);
    }
}
