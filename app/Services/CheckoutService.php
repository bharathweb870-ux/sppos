<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Business;
use App\Models\BusinessSetting;
use App\Models\CashMovement;
use App\Models\Customer;
use App\Models\KitchenOrder;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns the POS cart into a completed sale:
 * validates payments and credit, locks and deducts stock,
 * records payments and cash movements, all in one transaction.
 */
class CheckoutService
{
    public function __construct(
        private readonly CartService $cart,
        private readonly StockService $stock,
        private readonly InvoiceNumberService $numbers,
        private readonly CashRegisterService $registers,
        private readonly ModuleAccessService $moduleAccess,
        private readonly RecipeService $recipes,
    ) {
    }

    /**
     * Finalize a restaurant order into the shared sales ledger. Reuses the
     * same Sale, SaleItem, StockService, RecipeService and cash register flow.
     * Idempotent per order: returns the existing sale after the first call.
     */
    public function finalizeRestaurantOrder(
        \App\Models\KitchenOrder $order,
        User $user,
        ?string $discount = null,
        ?string $deliveryFee = null,
    ): Sale {
        return DB::transaction(function () use ($order, $user, $discount, $deliveryFee) {
            $business = Business::query()->withoutGlobalScope('business')->findOrFail($order->business_id);
            $locked = KitchenOrder::query()->withoutGlobalScope('business')
                ->where('business_id', $business->id)
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->sale_id !== null) {
                return Sale::query()->withoutGlobalScope('business')->findOrFail($locked->sale_id);
            }
            if (in_array($locked->status, ['cancelled', 'merged'], true)) {
                throw ValidationException::withMessages(['order' => 'Cancelled or merged orders cannot be billed.']);
            }

            $branch = Branch::query()->withoutGlobalScope('business')
                ->where('business_id', $business->id)->findOrFail($locked->branch_id);

            $items = \App\Models\KitchenOrderItem::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $business->id)
                ->where('kitchen_order_id', $locked->id)
                ->where('kitchen_status', '!=', 'cancelled')
                ->orderBy('id')
                ->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['order' => 'Add items before generating the bill.']);
            }

            $settings = BusinessSetting::query()->withoutGlobalScope('business')->where('business_id', $business->id)->first();

            $subtotal = '0.00';
            $itemDiscount = '0.00';
            $taxTotal = '0.00';
            foreach ($items as $item) {
                $unit = bcadd((string) $item->unit_price, $item->modifierTotal(), 2);
                $gross = bcmul($unit, (string) $item->quantity, 2);
                $subtotal = bcadd($subtotal, $gross, 2);
                $itemDiscount = bcadd($itemDiscount, (string) $item->discount_amount, 2);
                $taxTotal = bcadd($taxTotal, $item->taxAmount(), 2);
            }

            $orderDiscount = $discount !== null ? number_format(max(0, (float) $discount), 2, '.', '') : '0.00';
            $totalDiscount = bcadd($itemDiscount, $orderDiscount, 2);
            if (bccomp($totalDiscount, $subtotal, 2) > 0) {
                throw ValidationException::withMessages(['discount' => 'Discount cannot be more than the bill subtotal.']);
            }

            $rate = ($settings?->service_charge_enabled ?? false)
                ? number_format((float) $settings->service_charge_rate, 2, '.', '')
                : (((float) $locked->service_charge_rate > 0 && ! ($settings?->service_charge_enabled ?? false)) ? '0.00' : number_format((float) $locked->service_charge_rate, 2, '.', ''));
            if (! ($settings?->service_charge_enabled ?? false)) {
                $rate = '0.00';
            }

            $baseAfterDiscount = bcsub($subtotal, $totalDiscount, 2);
            $service = bccomp($rate, '0', 2) > 0
                ? bcadd(bcdiv(bcmul($baseAfterDiscount, $rate, 6), '100', 6), '0.005', 2)
                : '0.00';
            $service = bcadd($service, '0', 2);
            $delivery = $deliveryFee !== null
                ? number_format(max(0, (float) $deliveryFee), 2, '.', '')
                : number_format((float) $locked->delivery_fee, 2, '.', '');

            $total = bcadd(bcsub(bcadd($subtotal, $taxTotal, 2), $totalDiscount, 2), bcadd($service, $delivery, 2), 2);
            if (bccomp($total, '0', 2) < 0) {
                throw ValidationException::withMessages(['total' => 'The bill total cannot be negative.']);
            }

            $prefix = ($settings?->invoice_prefix ?? '') !== '' ? $settings->invoice_prefix : 'INV';
            $invoiceNumber = $this->numbers->next((int) $business->id, 'sale', $prefix);

            $sale = new Sale([
                'branch_id' => $branch->id,
                'user_id' => $user->id,
                'customer_id' => $locked->customer_id,
                'kitchen_order_id' => $locked->id,
                'restaurant_table_id' => $locked->restaurant_table_id,
                'order_type' => $locked->order_type,
                'waiter_id' => $locked->waiter_id,
                'invoice_number' => $invoiceNumber,
                'idempotency_key' => 'restaurant-order-'.$locked->id,
                'status' => Sale::STATUS_COMPLETED,
                'subtotal' => $subtotal,
                'discount_total' => $totalDiscount,
                'tax_total' => $taxTotal,
                'service_charge_amount' => $service,
                'delivery_fee' => $delivery,
                'total' => $total,
                'paid_total' => '0.00',
                'due_total' => $total,
                'change_amount' => '0.00',
                'refunded_total' => '0.00',
                'note' => $locked->notes,
                'sold_at' => now(),
            ]);
            $sale->business_id = $business->id;
            $sale->save();

            foreach ($items as $item) {
                $modifierTotal = $item->modifierTotal();
                $unitWithModifiers = bcadd((string) $item->unit_price, $modifierTotal, 2);
                $gross = bcmul($unitWithModifiers, (string) $item->quantity, 2);

                $saleItem = new SaleItem([
                    'sale_id' => $sale->id,
                    'product_id' => $item->product_id ?? 0,
                    'variant_id' => null,
                    'product_name' => $item->product_name,
                    'sku' => $item->sku ?? '',
                    'unit' => $item->unit ?? 'pcs',
                    'unit_price' => $unitWithModifiers,
                    'quantity' => number_format((float) $item->quantity, 3, '.', ''),
                    'line_subtotal' => $gross,
                    'discount_amount' => $item->discount_amount,
                    'tax_rate' => $item->tax_rate,
                    'tax_amount' => $item->taxAmount(),
                    'line_total' => $item->lineTotal(),
                    'serial_ids' => [],
                    'modifiers' => $item->modifiers ?? [],
                    'notes' => $item->notes,
                    'guest_number' => $item->guest_number,
                ]);
                $saleItem->business_id = $business->id;
                $saleItem->save();

                foreach ((array) ($item->modifiers ?? []) as $modifier) {
                    \App\Models\SaleItemModifier::query()->create([
                        'business_id' => $business->id,
                        'sale_item_id' => $saleItem->id,
                        'modifier_option_id' => $modifier['option_id'] ?? null,
                        'group_name' => (string) ($modifier['group_name'] ?? 'Modifier'),
                        'option_name' => (string) ($modifier['option_name'] ?? ''),
                        'price_adjustment' => number_format((float) ($modifier['price_adjustment'] ?? 0), 2, '.', ''),
                        'quantity' => 1,
                    ]);
                }

                if ($item->product_id) {
                    $product = Product::query()->withoutGlobalScope('business')
                        ->where('business_id', $business->id)->whereKey($item->product_id)->first();
                    if ($product !== null && $product->track_stock) {
                        $this->stock->change(
                            (int) $business->id,
                            (int) $branch->id,
                            (int) $product->id,
                            '-'.number_format((float) $item->quantity, 3, '.', ''),
                            'sale',
                            [
                                'user_id' => $user->id,
                                'reference_type' => 'sale',
                                'reference_id' => $sale->id,
                                'product_name' => $item->product_name,
                                'unit' => $item->unit,
                            ]
                        );
                    }
                }
            }

            $this->recipes->deductForSale($business, $branch, $sale, $user);

            $locked->sale_id = $sale->id;
            $locked->subtotal = $subtotal;
            $locked->discount_total = $totalDiscount;
            $locked->service_charge_rate = $rate;
            $locked->service_charge_amount = $service;
            $locked->tax_total = $taxTotal;
            $locked->delivery_fee = $delivery;
            $locked->total = $total;
            $locked->paid_total = '0.00';
            $locked->due_total = $total;
            $locked->bill_status = 'finalized';
            $locked->bill_finalized_at = now();
            $locked->updated_by = $user->id;
            $locked->save();

            $bill = \App\Models\OrderBill::query()->create([
                'business_id' => $business->id,
                'branch_id' => $branch->id,
                'kitchen_order_id' => $locked->id,
                'sale_id' => $sale->id,
                'bill_number' => $this->numbers->next((int) $business->id, 'order_bill', 'BILL'),
                'split_mode' => 'full',
                'guest_label' => 'Full bill',
                'status' => 'open',
                'subtotal' => $subtotal,
                'discount_total' => $totalDiscount,
                'service_charge' => $service,
                'tax_total' => $taxTotal,
                'delivery_fee' => $delivery,
                'total' => $total,
                'paid_total' => '0.00',
                'due_total' => $total,
                'is_primary' => true,
                'finalized_at' => now(),
                'created_by' => $user->id,
            ]);

            foreach ($items as $item) {
                \App\Models\OrderBillItem::query()->create([
                    'business_id' => $business->id,
                    'order_bill_id' => $bill->id,
                    'kitchen_order_item_id' => $item->id,
                    'product_name' => $item->product_name,
                    'quantity' => $item->quantity,
                    'unit_price' => bcadd((string) $item->unit_price, $item->modifierTotal(), 2),
                    'modifiers' => $item->modifiers ?? [],
                    'line_total' => $item->lineTotal(),
                ]);
            }

            \App\Models\RestaurantOrderEvent::query()->create([
                'business_id' => $business->id,
                'branch_id' => $branch->id,
                'kitchen_order_id' => $locked->id,
                'type' => 'billed',
                'user_id' => $user->id,
                'meta' => ['sale_id' => $sale->id, 'invoice_number' => $sale->invoice_number],
            ]);

            return $sale;
        });
    }

    /**
     * Record one or more payments against a restaurant sale. Supports partial
     * payments, split bill links, cash change and cash register movements.
     *
     * @param  array<int, array{method?: string|null, amount?: mixed, reference?: mixed, token?: mixed}>  $paymentRows
     */
    public function payRestaurantSale(
        Sale $sale,
        ?\App\Models\KitchenOrder $order,
        array $paymentRows,
        User $user,
        ?\App\Models\OrderBill $bill = null,
    ): Sale {
        return DB::transaction(function () use ($sale, $order, $paymentRows, $user, $bill) {
            $lockedSale = Sale::query()->withoutGlobalScope('business')
                ->where('business_id', $sale->business_id)
                ->whereKey($sale->id)
                ->lockForUpdate()
                ->firstOrFail();

            $business = Business::query()->withoutGlobalScope('business')->findOrFail($lockedSale->business_id);
            $branch = Branch::query()->withoutGlobalScope('business')
                ->where('business_id', $business->id)->findOrFail($lockedSale->branch_id);
            $lockedOrder = $order !== null
                ? KitchenOrder::query()->withoutGlobalScope('business')->where('business_id', $business->id)->whereKey($order->id)->lockForUpdate()->first()
                : (KitchenOrder::query()->withoutGlobalScope('business')->where('business_id', $business->id)->whereKey($lockedSale->kitchen_order_id)->lockForUpdate()->first());
            $lockedBill = $bill !== null
                ? \App\Models\OrderBill::query()->withoutGlobalScope('business')->where('business_id', $business->id)->whereKey($bill->id)->lockForUpdate()->firstOrFail()
                : null;

            $due = (string) $lockedSale->due_total;
            if (bccomp($due, '0', 2) <= 0) {
                throw ValidationException::withMessages(['payments' => 'This sale is already fully paid.']);
            }
            if ($lockedBill !== null) {
                if ($lockedBill->status === 'paid') {
                    throw ValidationException::withMessages(['payments' => 'This split bill is already paid.']);
                }
                if (bccomp((string) $lockedBill->due_total, '0', 2) <= 0) {
                    throw ValidationException::withMessages(['payments' => 'This split bill has no outstanding balance.']);
                }
            }

            $cashTendered = '0.00';
            $nonCash = [];
            foreach ($paymentRows as $row) {
                $method = $row['method'] ?? null;
                $rawAmount = $row['amount'] ?? 0;
                $amount = number_format(max(0, (float) $rawAmount), 2, '.', '');
                if (($method === null || $method === '') && (float) $rawAmount <= 0) {
                    continue;
                }
                if (! is_string($method) || ! array_key_exists($method, Sale::PAYMENT_METHODS)) {
                    throw ValidationException::withMessages(['payments' => 'Select a valid payment method.']);
                }
                if (bccomp($amount, '0', 2) <= 0) {
                    throw ValidationException::withMessages(['payments' => 'Each payment amount must be more than zero.']);
                }
                if ($method === 'cash') {
                    $cashTendered = bcadd($cashTendered, $amount, 2);
                } else {
                    $reference = isset($row['reference']) ? (string) $row['reference'] : null;
                    if ($method === 'card' && app(\App\Services\PlatformPaymentService::class)->isConfigured()) {
                        $token = $row['token'] ?? null;
                        if (empty($token)) {
                            throw ValidationException::withMessages(['payments' => 'Card payment token is required.']);
                        }
                        $result = app(\App\Services\PlatformPaymentService::class)->chargeCard($amount, (string) $business->currency, (string) $token);
                        if (! $result['ok']) {
                            throw ValidationException::withMessages(['payments' => $result['message']]);
                        }
                        $reference = $result['id'];
                    }
                    $nonCash[] = ['method' => $method, 'amount' => $amount, 'reference' => $reference];
                }
            }

            if (bccomp($cashTendered, '0', 2) <= 0 && $nonCash === []) {
                throw ValidationException::withMessages(['payments' => 'Enter at least one payment.']);
            }

            $nonCashTotal = '0.00';
            foreach ($nonCash as $entry) {
                $nonCashTotal = bcadd($nonCashTotal, $entry['amount'], 2);
            }
            if (bccomp($nonCashTotal, $due, 2) > 0) {
                throw ValidationException::withMessages(['payments' => 'Non-cash payments are more than the outstanding amount.']);
            }

            $remaining = bcsub($due, $nonCashTotal, 2);
            $appliedCash = bccomp($remaining, '0', 2) > 0 && bccomp($cashTendered, $remaining, 2) > 0
                ? $remaining
                : (bccomp($remaining, '0', 2) > 0 ? $cashTendered : '0.00');
            $appliedCash = bcadd($appliedCash, '0', 2);
            $change = bcsub($cashTendered, $appliedCash, 2);
            $appliedTotal = bcadd($nonCashTotal, $appliedCash, 2);

            if (bccomp($appliedTotal, '0', 2) <= 0) {
                throw ValidationException::withMessages(['payments' => 'Enter at least one payment.']);
            }

            if ($lockedBill !== null && bccomp($appliedTotal, (string) $lockedBill->due_total, 2) > 0) {
                throw ValidationException::withMessages(['payments' => 'Payment is more than this split bill balance.']);
            }

            $session = null;
            if (bccomp($appliedCash, '0', 2) > 0) {
                $session = $this->registers->openSessionFor((int) $business->id, (int) $branch->id, (int) $user->id);
                if ($session === null) {
                    throw ValidationException::withMessages(['cash' => 'Open a cash register session before you take cash payments.']);
                }
            }

            $rows = $nonCash;
            if (bccomp($appliedCash, '0', 2) > 0) {
                $rows[] = ['method' => 'cash', 'amount' => $appliedCash, 'reference' => null];
            }

            foreach ($rows as $row) {
                $payment = new SalePayment([
                    'sale_id' => $lockedSale->id,
                    'order_bill_id' => $lockedBill?->id,
                    'method' => $row['method'],
                    'amount' => $row['amount'],
                    'reference' => $row['reference'] ?? null,
                    'paid_at' => now(),
                ]);
                $payment->business_id = $business->id;
                $payment->save();

                if ($row['method'] === 'cash' && $session !== null) {
                    $movement = new CashMovement([
                        'branch_id' => $branch->id,
                        'cash_register_session_id' => $session->id,
                        'user_id' => $user->id,
                        'type' => CashMovement::TYPE_SALE_PAYMENT,
                        'amount' => $row['amount'],
                        'reference_type' => 'sale',
                        'reference_id' => $lockedSale->id,
                    ]);
                    $movement->business_id = $business->id;
                    $movement->save();
                }
            }

            $newPaid = bcadd((string) $lockedSale->paid_total, $appliedTotal, 2);
            $newDue = bcsub($due, $appliedTotal, 2);
            if (bccomp($newDue, '0', 2) < 0) {
                $newDue = '0.00';
            }
            $lockedSale->paid_total = $newPaid;
            $lockedSale->due_total = $newDue;
            $lockedSale->change_amount = bcadd((string) $lockedSale->change_amount, $change, 2);
            $lockedSale->save();

            if ($lockedBill !== null) {
                $lockedBill->paid_total = bcadd((string) $lockedBill->paid_total, $appliedTotal, 2);
                $lockedBill->due_total = bcsub((string) $lockedBill->due_total, $appliedTotal, 2);
                if (bccomp((string) $lockedBill->due_total, '0', 2) <= 0) {
                    $lockedBill->due_total = '0.00';
                    $lockedBill->status = 'paid';
                    $lockedBill->paid_at = now();
                }
                $lockedBill->save();
            }

            if ($lockedOrder !== null) {
                $lockedOrder->paid_total = $newPaid;
                $lockedOrder->due_total = $newDue;
                if (bccomp($newDue, '0', 2) <= 0) {
                    $lockedOrder->bill_status = 'paid';
                    $lockedOrder->status = 'completed';
                    $lockedOrder->completed_at = $lockedOrder->completed_at ?? now();
                    $lockedOrder->save();

                    if ($lockedOrder->restaurant_table_id) {
                        \App\Models\RestaurantTable::query()->withoutGlobalScope('business')
                            ->where('business_id', $business->id)
                            ->whereKey($lockedOrder->restaurant_table_id)
                            ->update(['status' => \App\Models\RestaurantTable::STATUS_AVAILABLE]);
                    }
                    $this->recipes->deductForKitchenOrder($lockedOrder, $user);
                } else {
                    $lockedOrder->save();
                }

                \App\Models\RestaurantOrderEvent::query()->create([
                    'business_id' => $business->id,
                    'branch_id' => $branch->id,
                    'kitchen_order_id' => $lockedOrder->id,
                    'type' => 'payment_received',
                    'user_id' => $user->id,
                    'meta' => [
                        'amount' => $appliedTotal,
                        'change' => $change,
                        'due' => $newDue,
                        'bill_id' => $lockedBill?->id,
                    ],
                ]);
            }

            return $lockedSale->fresh();
        });
    }

    /**
     * @param  array<int, array{method?: string|null, amount?: mixed}>  $paymentRows
     */
    public function checkout(
        Business $business,
        TenantContext $context,
        Branch $branch,
        User $user,
        ?Customer $customer,
        array $paymentRows,
        ?string $note,
        string $idempotencyKey,
        ?int $restaurantTableId = null,
        ?string $orderType = null,
    ): Sale {
        // A repeated submit with the same cart key returns the first sale.
        $existing = Sale::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $business->id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $computed = $this->cart->computed();

        if ($computed['lines'] === []) {
            throw ValidationException::withMessages(['cart' => 'Your cart is empty. Add a product first.']);
        }

        if ($computed['discount_total'] > 0 && ! $context->hasPermission('sales.discount')) {
            throw ValidationException::withMessages([
                'discount' => 'You do not have permission to apply discounts.',
            ]);
        }

        foreach ($computed['lines'] as $line) {
            if (bccomp((string) $line['discount'], '0', 2) > 0 && empty($line['discount_eligible'])) {
                throw ValidationException::withMessages([
                    'discount' => $line['name'].' is not eligible for discounts.',
                ]);
            }

            $minPrice = (string) ($line['min_selling_price'] ?? '');
            if ($minPrice !== '' && bccomp($minPrice, '0', 2) > 0 && bccomp((string) $line['quantity'], '0', 3) > 0) {
                $unitNet = bcdiv((string) $line['net'], (string) $line['quantity'], 4);
                if (bccomp($unitNet, $minPrice, 2) < 0 && ! $context->hasPermission('products.override_price')) {
                    throw ValidationException::withMessages([
                        'discount' => 'The price for '.$line['name'].' is below the minimum selling price.',
                    ]);
                }
            }
        }

        $cashTendered = '0.00';
        $nonCashPayments = [];

        foreach ($paymentRows as $row) {
            $method = $row['method'] ?? null;
            $amount = number_format(max(0, (float) ($row['amount'] ?? 0)), 2, '.', '');

            if (($method === null || $method === '') && bccomp($amount, '0', 2) <= 0) {
                continue;
            }

            if (! is_string($method) || ! array_key_exists($method, Sale::PAYMENT_METHODS)) {
                throw ValidationException::withMessages(['payments' => 'Select a valid payment method.']);
            }

            if (bccomp($amount, '0', 2) <= 0) {
                throw ValidationException::withMessages(['payments' => 'Each payment amount must be more than zero.']);
            }

            if ($method === 'cash') {
                $cashTendered = bcadd($cashTendered, $amount, 2);
            } else {
                $reference = null;
                if ($method === 'card' && app(\App\Services\PlatformPaymentService::class)->isConfigured()) {
                    $token = $row['token'] ?? $row['payment_method'] ?? null;
                    if (empty($token)) {
                        throw \Illuminate\Validation\ValidationException::withMessages(['payments' => 'Card payment token is required.']);
                    }
                    $result = app(\App\Services\PlatformPaymentService::class)->chargeCard($amount, (string) $business->currency, (string) $token);
                    if (! $result['ok']) {
                        throw \Illuminate\Validation\ValidationException::withMessages(['payments' => $result['message']]);
                    }
                    $reference = $result['id'];
                }
                $nonCashPayments[] = ['method' => $method, 'amount' => $amount, 'reference' => $reference];
            }
        }

        if (bccomp($cashTendered, '0', 2) <= 0 && $nonCashPayments === []) {
            throw ValidationException::withMessages(['payments' => 'Enter at least one payment.']);
        }

        $total = (string) $computed['total'];
        $nonCashTotal = '0.00';
        foreach ($nonCashPayments as $p) {
            $nonCashTotal = bcadd($nonCashTotal, $p['amount'], 2);
        }

        if (bccomp($nonCashTotal, $total, 2) > 0) {
            throw ValidationException::withMessages([
                'payments' => 'Non-cash payments are more than the sale total. Reduce the amount.',
            ]);
        }

        $remainingBeforeCash = bcsub($total, $nonCashTotal, 2);
        $appliedCash = bccomp($remainingBeforeCash, '0', 2) > 0
            ? (bccomp($cashTendered, $remainingBeforeCash, 2) < 0 ? $cashTendered : $remainingBeforeCash)
            : '0.00';
        $appliedCash = bcadd($appliedCash, '0', 2);
        $paid = bcadd($nonCashTotal, $appliedCash, 2);
        $due = bcsub($total, $paid, 2);
        if (bccomp($due, '0', 2) < 0) {
            $due = '0.00';
        }
        $change = bcsub($cashTendered, $appliedCash, 2);

        if (bccomp($due, '0', 2) > 0) {
            if ($customer === null) {
                throw ValidationException::withMessages([
                    'payments' => 'Select a customer to record a partial payment. Walk-in sales must be paid in full.',
                ]);
            }

            $creditLimit = (string) $customer->credit_limit;
            $outstanding = (string) $customer->outstanding_balance;

            if (bccomp($creditLimit, '0', 2) <= 0 || bccomp(bcadd($outstanding, $due, 2), $creditLimit, 2) > 0) {
                throw ValidationException::withMessages([
                    'payments' => 'The due amount is more than the customer credit limit.',
                ]);
            }
        }

        $payments = $nonCashPayments;
        if (bccomp($appliedCash, '0', 2) > 0) {
            $payments[] = ['method' => 'cash', 'amount' => $appliedCash];
        }

        $cashTotal = $appliedCash;

        $session = null;

        if (bccomp($cashTendered, '0', 2) > 0) {
            $session = $this->registers->openSessionFor((int) $business->id, $branch->id, $user->id);

            if ($session === null) {
                throw ValidationException::withMessages([
                    'cash' => 'Open a cash register session before you take cash payments.',
                ]);
            }
        }

        try {
            return DB::transaction(function () use ($business, $branch, $user, $customer, $payments, $note, $idempotencyKey, $computed, $total, $paid, $due, $change, $session, $restaurantTableId, $orderType) {
                $settings = BusinessSetting::query()
                    ->withoutGlobalScope('business')
                    ->where('business_id', $business->id)
                    ->first();

                $prefix = ($settings?->invoice_prefix ?? '') !== '' ? $settings->invoice_prefix : 'INV';
                $invoiceNumber = $this->numbers->next($business->id, 'sale', $prefix);

                $sale = new Sale([
                    'branch_id' => $branch->id,
                    'user_id' => $user->id,
                    'customer_id' => $customer?->id,
                    'invoice_number' => $invoiceNumber,
                    'idempotency_key' => $idempotencyKey,
                    'status' => Sale::STATUS_COMPLETED,
                    'subtotal' => number_format($computed['subtotal'], 2, '.', ''),
                    'discount_total' => number_format($computed['discount_total'], 2, '.', ''),
                    'tax_total' => number_format($computed['tax_total'], 2, '.', ''),
                    'total' => number_format($total, 2, '.', ''),
                    'paid_total' => number_format($paid, 2, '.', ''),
                    'due_total' => number_format($due, 2, '.', ''),
                    'change_amount' => number_format($change, 2, '.', ''),
                    'refunded_total' => '0.00',
                    'note' => $note,
                    'sold_at' => now(),
                ]);
                $sale->business_id = $business->id;
                $sale->save();

                foreach ($computed['lines'] as $line) {
                    $ownedProduct = Product::query()
                        ->withoutGlobalScope('business')
                        ->where('business_id', $business->id)
                        ->whereKey((int) $line['product_id'])
                        ->exists();

                    if (! $ownedProduct) {
                        throw ValidationException::withMessages([
                            'cart' => 'A cart item does not belong to this business. Clear the cart and try again.',
                        ]);
                    }

                    $item = new SaleItem([
                        'sale_id' => $sale->id,
                        'product_id' => $line['product_id'],
                        'variant_id' => $line['variant_id'] ?? null,
                        'product_name' => $line['name'],
                        'sku' => $line['sku'],
                        'unit' => $line['unit'],
                        'unit_price' => number_format($line['price'], 2, '.', ''),
                        'quantity' => number_format($line['quantity'], 3, '.', ''),
                        'line_subtotal' => number_format($line['line_subtotal'], 2, '.', ''),
                        'discount_amount' => number_format($line['discount'], 2, '.', ''),
                        'tax_rate' => number_format($line['tax_rate'], 2, '.', ''),
                        'tax_amount' => number_format($line['tax_amount'], 2, '.', ''),
                        'line_total' => number_format($line['line_total'], 2, '.', ''),
                        'serial_ids' => $line['serial_ids'] ?? [],
                    ]);
                    $item->business_id = $business->id;
                    $item->save();

                    $deductQty = (string) $line['quantity'];
                    if (! empty($line['selling_unit_id'])) {
                        $product = Product::query()->withoutGlobalScope('business')->where('business_id', $business->id)->whereKey((int) $line['product_id'])->first();
                        if ($product !== null) {
                            $unit = \App\Models\Unit::query()->withoutGlobalScope('business')->find((int) $line['selling_unit_id']);
                            if ($unit !== null) {
                                $deductQty = app(\App\Services\UnitConversionService::class)->convertToProductBase($deductQty, $unit, $product);
                            }
                        }
                    }

                    if (($line['track_stock'] ?? true)) {
                        $this->stock->change(
                            $business->id,
                            $branch->id,
                            $line['product_id'],
                            '-'.number_format((float) $deductQty, 3, '.', ''),
                            'sale',
                            [
                                'user_id' => $user->id,
                                'reference_type' => 'sale',
                                'reference_id' => $sale->id,
                                'product_name' => $line['name'],
                                'unit' => $line['unit'],
                            ]
                        );
                    }

                    // Variant stock (clothing module).
                    if (! empty($line['variant_id'])) {
                        $variantId = ProductVariant::canonicalId((int) $line['variant_id']);
                        $variantExists = ProductVariant::query()
                            ->withoutGlobalScope('business')
                            ->where('business_id', $business->id)
                            ->whereKey($variantId)
                            ->exists();

                        if ($variantExists) {
                            $this->stock->changeVariant(
                            (int) $business->id,
                            (int) $branch->id,
                            (int) $variantId,
                            '-'.number_format($line['quantity'], 3, '.', ''),
                            'sale',
                            [
                                'user_id' => $user->id,
                                'reference_type' => 'sale',
                                'reference_id' => $sale->id,
                                'product_id' => $line['product_id'],
                                'product_name' => $line['name'],
                                'unit' => $line['unit'],
                            ]
                        );
                    }
                    }

                    // Serial marking (mobile shop module).
                    $serialIds = $line['serial_ids'] ?? [];
                    if (is_array($serialIds) && $serialIds !== []) {
                        $lineQty = (float) $line['quantity'];
                        $serialCount = count($serialIds);
                        if ($serialCount !== (int) round($lineQty, 0) || abs($lineQty - round($lineQty, 0)) > 0.0001) {
                            throw ValidationException::withMessages([
                                'serials' => 'Serial count mismatch for '.$line['name'].': you selected '.$serialCount.' serial(s) but the quantity is '.$lineQty.'. Select one serial per unit.',
                            ]);
                        }

                        foreach ($serialIds as $sid) {
                            $serial = ProductSerial::query()
                                ->withoutGlobalScope('business')
                                ->where('business_id', $business->id)
                                ->where('branch_id', $branch->id)
                                ->where('product_id', $line['product_id'])
                                ->whereKey((int) $sid)
                                ->lockForUpdate()
                                ->first();

                            if ($serial === null || $serial->status !== ProductSerial::STATUS_IN_STOCK) {
                                throw ValidationException::withMessages([
                                    'serials' => 'Serial '.(int) $sid.' is not available in stock for '.$line['name'].'. Pick an in-stock serial.',
                                ]);
                            }

                            $serial->status = ProductSerial::STATUS_SOLD;
                            $serial->sale_id = $sale->id;
                            $serial->sold_at = now();

                            if ($serial->warranty_start === null) {
                                $warrantyMonths = (int) (Product::query()->withoutGlobalScope('business')
                                    ->where('business_id', $business->id)
                                    ->whereKey($line['product_id'])
                                    ->value('warranty_months') ?? 0);

                                if ($warrantyMonths > 0) {
                                    $serial->warranty_start = now()->toDateString();
                                    $serial->warranty_end = now()->addMonths($warrantyMonths)->toDateString();
                                }
                            }

                            $serial->save();
                        }
                    }

                    // Bundle component stock deduction.
                    $bundles = \App\Models\ProductBundle::query()
                        ->withoutGlobalScope('business')
                        ->where('business_id', $business->id)
                        ->where('bundle_product_id', (int) $line['product_id'])
                        ->get();

                    foreach ($bundles as $bundle) {
                        $component = Product::query()
                            ->withoutGlobalScope('business')
                            ->where('business_id', $business->id)
                            ->whereKey((int) $bundle->component_product_id)
                            ->first();

                        if ($component === null) {
                            continue;
                        }

                        $componentQty = bcmul((string) $bundle->quantity, (string) $line['quantity'], 3);

                        if ($component->track_stock) {
                            $this->stock->change(
                                (int) $business->id,
                                (int) $branch->id,
                                (int) $component->id,
                                '-'.number_format((float) $componentQty, 3, '.', ''),
                                'sale',
                                [
                                    'user_id' => $user->id,
                                    'reference_type' => 'sale',
                                    'reference_id' => $sale->id,
                                    'product_name' => $component->name,
                                    'unit' => $component->unit,
                                ]
                            );
                        }
                    }

                    // Batch deduction (FEFO/expiry) runs whenever batches exist, regardless of plan module gating.
                    if (true) {
                        $businessSettings = BusinessSetting::query()
                            ->withoutGlobalScope('business')
                            ->where('business_id', $business->id)
                            ->first();

                        $allowExpired = (bool) ($businessSettings?->allow_expired_sale ?? false);
                        $method = ($businessSettings?->stock_deduction_method ?? 'fefo') === 'fifo' ? 'fifo' : 'fefo';

                        $batches = ProductBatch::query()
                            ->withoutGlobalScope('business')
                            ->where('business_id', $business->id)
                            ->where('branch_id', $branch->id)
                            ->where('product_id', $line['product_id'])
                            ->lockForUpdate()
                            ->get();

                        if ($batches->isNotEmpty()) {
                            $remaining = number_format((float) $line['quantity'], 3, '.', '');
                            $today = now()->toDateString();

                            $availableBatches = $batches
                                ->filter(function ($batch) use ($allowExpired, $today) {
                                    if (bccomp((string) $batch->quantity, '0', 3) <= 0) {
                                        return false;
                                    }
                                    if (! $allowExpired && $batch->expiry_date !== null && $batch->expiry_date->toDateString() < $today) {
                                        return false;
                                    }

                                    return true;
                                })
                                ->sort(function ($a, $b) use ($method) {
                                    if ($method === 'fifo') {
                                        return [$a->created_at?->timestamp ?? 0, $a->id] <=> [$b->created_at?->timestamp ?? 0, $b->id];
                                    }

                                    $aNull = $a->expiry_date === null ? 1 : 0;
                                    $bNull = $b->expiry_date === null ? 1 : 0;
                                    if ($aNull !== $bNull) {
                                        return $aNull <=> $bNull;
                                    }

                                    return [$a->expiry_date?->toDateString() ?? '', $a->id] <=> [$b->expiry_date?->toDateString() ?? '', $b->id];
                                })
                                ->values();

                            $totalAvailable = '0.000';
                            foreach ($availableBatches as $batch) {
                                $totalAvailable = bcadd($totalAvailable, (string) $batch->quantity, 3);
                            }

                            foreach ($availableBatches as $batch) {
                                if (bccomp($remaining, '0', 3) <= 0) {
                                    break;
                                }
                                $avail = (string) $batch->quantity;
                                $take = bccomp($avail, $remaining, 3) <= 0 ? $avail : $remaining;
                                $batch->quantity = bcsub($avail, $take, 3);
                                $batch->save();

                                $allocation = new \App\Models\SaleItemBatchAllocation([
                                    'sale_item_id' => $item->id,
                                    'product_batch_id' => $batch->id,
                                    'quantity' => $take,
                                ]);
                                $allocation->business_id = $business->id;
                                $allocation->save();

                                $remaining = bcsub($remaining, $take, 3);
                            }

                            if (bccomp($remaining, '0', 3) > 0) {
                                throw ValidationException::withMessages([
                                    'stock' => 'Not enough batch stock for '.$line['name'].'. Required '.rtrim(rtrim(number_format((float) $line['quantity'], 3, '.', ''), '0'), '.').' unit(s), only '.rtrim(rtrim(number_format((float) $totalAvailable, 3, '.', ''), '0'), '.').' available in sellable batches.',
                                ]);
                            }
                        }
                    }
                }

                $this->recipes->deductForSale($business, $branch, $sale, $user);

                foreach ($payments as $payment) {
                    $row = new SalePayment([
                        'sale_id' => $sale->id,
                        'method' => $payment['method'],
                        'amount' => number_format($payment['amount'], 2, '.', ''),
                        'reference' => $payment['reference'] ?? null,
                        'paid_at' => now(),
                    ]);
                    $row->business_id = $business->id;
                    $row->save();

                    if ($payment['method'] === 'cash' && $session !== null) {
                        $movement = new CashMovement([
                            'branch_id' => $branch->id,
                            'cash_register_session_id' => $session->id,
                            'user_id' => $user->id,
                            'type' => CashMovement::TYPE_SALE_PAYMENT,
                            'amount' => number_format($payment['amount'], 2, '.', ''),
                            'reference_type' => 'sale',
                            'reference_id' => $sale->id,
                        ]);
                        $movement->business_id = $business->id;
                        $movement->save();
                    }
                }

                if (bccomp($due, '0', 2) > 0 && $customer !== null) {
                    $lockedCustomer = Customer::query()
                        ->withoutGlobalScope('business')
                        ->where('business_id', $business->id)
                        ->whereKey($customer->id)
                        ->lockForUpdate()
                        ->first();

                    if ($lockedCustomer !== null) {
                        $creditLimit = (string) $lockedCustomer->credit_limit;
                        $outstanding = (string) $lockedCustomer->outstanding_balance;

                        if (bccomp($creditLimit, '0', 2) <= 0 || bccomp(bcadd($outstanding, $due, 2), $creditLimit, 2) > 0) {
                            throw ValidationException::withMessages([
                                'payments' => 'The due amount is more than the customer credit limit.',
                            ]);
                        }

                        $lockedCustomer->outstanding_balance = bcadd($outstanding, $due, 2);
                        $lockedCustomer->save();
                        $customer = $lockedCustomer;
                    }
                }

                // Kitchen order from sale (restaurant module).
                if ($this->moduleAccess->allowsBusinessModule($business, 'restaurant')) {
                    $summary = collect($computed['lines'])->map(fn ($l) => $l['name'].' x '.$l['quantity'])->implode(', ');
                    $orderNotes = trim(implode(' | ', array_filter([
                        $orderType !== null ? 'Type: '.str_replace('_', ' ', $orderType) : null,
                        $summary,
                        $note,
                    ])));

                    if ($restaurantTableId !== null) {
                        $table = \App\Models\RestaurantTable::query()
                            ->withoutGlobalScope('business')
                            ->where('business_id', $business->id)
                            ->where('branch_id', $branch->id)
                            ->whereKey($restaurantTableId)
                            ->first();

                        if ($table !== null) {
                            $table->status = 'occupied';
                            $table->save();
                        } else {
                            $restaurantTableId = null;
                        }
                    }

                    $pendingId = session('pos_pending_kitchen_order_id');
                    $ko = null;
                    if ($pendingId !== null) {
                        $ko = \App\Models\KitchenOrder::query()->withoutGlobalScope('business')
                            ->where('business_id', $business->id)->whereKey($pendingId)->first();
                        if ($ko === null || $ko->sale_id !== null || $ko->bill_status === 'finalized') {
                            $ko = null;
                        }
                    }

                    if ($ko === null) {
                        $ko = new KitchenOrder([
                            'branch_id' => $branch->id,
                            'restaurant_table_id' => $restaurantTableId,
                            'sale_id' => $sale->id,
                            'status' => 'pending',
                            'order_type' => $orderType ?? 'dine_in',
                            'waiter_id' => $user->id,
                            'customer_name' => $customer?->name,
                            'customer_phone' => $customer?->mobile,
                            'delivery_address' => ($orderType === 'delivery') ? $customer?->address : null,
                            'items' => collect($computed['lines'])->map(fn ($l) => [
                                'product_id' => $l['product_id'],
                                'name' => $l['name'],
                                'quantity' => $l['quantity'],
                                'unit' => $l['unit'],
                                'variant_id' => $l['variant_id'] ?? null,
                                'modifiers' => $l['modifiers'] ?? [],
                            ])->all(),
                            'notes' => $orderNotes,
                            'bill_status' => 'paid',
                            'subtotal' => number_format($computed['subtotal'], 2, '.', ''),
                            'discount_total' => number_format($computed['discount_total'], 2, '.', ''),
                            'tax_total' => number_format($computed['tax_total'], 2, '.', ''),
                            'total' => number_format($total, 2, '.', ''),
                            'paid_total' => number_format($paid, 2, '.', ''),
                            'due_total' => number_format($due, 2, '.', ''),
                        ]);
                        $ko->business_id = $business->id;
                        $ko->order_number = $this->numbers->next((int) $business->id, 'restaurant_order', 'ORD');
                        $ko->save();
                    } else {
                        $ko->sale_id = $sale->id;
                        $ko->restaurant_table_id = $ko->restaurant_table_id ?: $restaurantTableId;
                        $ko->items = collect($computed['lines'])->map(fn ($l) => [
                            'product_id' => $l['product_id'],
                            'name' => $l['name'],
                            'quantity' => $l['quantity'],
                            'unit' => $l['unit'],
                            'variant_id' => $l['variant_id'] ?? null,
                            'modifiers' => $l['modifiers'] ?? [],
                        ])->all();
                        $ko->notes = $orderNotes;
                        $ko->bill_status = 'paid';
                        $ko->subtotal = number_format($computed['subtotal'], 2, '.', '');
                        $ko->discount_total = number_format($computed['discount_total'], 2, '.', '');
                        $ko->tax_total = number_format($computed['tax_total'], 2, '.', '');
                        $ko->total = number_format($total, 2, '.', '');
                        $ko->paid_total = number_format($paid, 2, '.', '');
                        $ko->due_total = number_format($due, 2, '.', '');
                        $ko->status = 'pending';
                        $ko->save();
                    }

                    $sale->kitchen_order_id = $ko->id;
                    $sale->save();

                    session()->forget('pos_pending_kitchen_order_id');
                    session(['pos_last_kitchen_order_id' => $ko->id]);
                }

                if ($customer !== null) {
                    if (! empty($customer->email) && app(\App\Services\PlatformMailService::class)->isConfigured()) {
                        app(\App\Services\PlatformMailService::class)->send(
                            (string) $customer->email,
                            'Receipt for sale ' . $sale->invoice_number,
                            '<p>Thank you for your purchase. Invoice: ' . e($sale->invoice_number) . '</p>'
                        );
                    }

                    if (! empty($customer->phone) && app(\App\Services\PlatformSmsService::class)->isConfigured()) {
                        app(\App\Services\PlatformSmsService::class)->send(
                            (string) $customer->phone,
                            'Receipt: ' . $sale->invoice_number . ' Total: ' . $sale->total
                        );
                    }
                }

                return $sale;
            });
        } catch (UniqueConstraintViolationException $exception) {
            $existing = Sale::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $business->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            throw $exception;
        }
    }
}
