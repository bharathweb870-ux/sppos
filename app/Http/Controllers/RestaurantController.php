<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\BusinessSetting;
use App\Models\Customer;
use App\Models\KitchenOrder;
use App\Models\KitchenOrderItem;
use App\Models\KitchenTicket;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\Product;
use App\Models\RestaurantTable;
use App\Models\RestaurantTableSection;
use App\Models\Sale;
use App\Models\User;
use App\Services\CheckoutService;
use App\Services\KitchenService;
use App\Services\ModifierService;
use App\Services\RecipeService;
use App\Services\RestaurantAccessService;
use App\Services\RestaurantOrderService;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RestaurantController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly RestaurantAccessService $access,
        private readonly RestaurantOrderService $orders,
        private readonly KitchenService $kitchen,
        private readonly ModifierService $modifiers,
        private readonly CheckoutService $checkout,
        private readonly RecipeService $recipes,
    ) {
    }

    private function branchId(Request $request): int
    {
        $id = (int) ($request->input('branch_id') ?: $request->query('branch_id'));
        if ($id <= 0) {
            $query = Branch::query()->withoutGlobalScope('business')
                ->where('business_id', $this->context->businessId())
                ->where('is_active', true);
            if ($this->context->hasBranchRestriction()) {
                $query->whereIn('id', $this->context->branchIds() ?? []);
            }
            $branch = $query->orderByDesc('is_default')->orderBy('id')->first();
            $id = (int) ($branch?->id ?? 0);
        }

        return $id;
    }

    private function authorizePermission(Request $request, string $permission, ?int $branchId = null): void
    {
        $this->access->authorize($this->context, 'restaurant.'.$permission, $branchId, ['restaurant.view', 'restaurant.manage']);
    }

    public function index(Request $request)
    {
        $branchId = $this->branchId($request);
        $this->access->authorize($this->context, 'restaurant.view', $branchId, ['restaurant.manage']);

        $tables = RestaurantTable::query()->withoutGlobalScope('business')
            ->where('business_id', $this->context->businessId())
            ->where('branch_id', $branchId)
            ->with('section')
            ->orderBy('name')
            ->get();

        $sections = RestaurantTableSection::query()->withoutGlobalScope('business')
            ->where('business_id', $this->context->businessId())
            ->where('branch_id', $branchId)
            ->orderBy('sort_order')->orderBy('name')
            ->get();

        $orders = KitchenOrder::query()->withoutGlobalScope('business')
            ->where('business_id', $this->context->businessId())
            ->where('branch_id', $branchId)
            ->with(['table', 'waiter', 'orderItems', 'tickets'])
            ->whereNotIn('status', ['completed', 'cancelled', 'merged'])
            ->orderByDesc('id')
            ->get();

        $waiters = $this->access->waiters($this->context, $branchId);
        $branches = Branch::query()->withoutGlobalScope('business')
            ->where('business_id', $this->context->businessId())->orderBy('name')->get();
        $products = Product::query()->withoutGlobalScope('business')
            ->where('business_id', $this->context->businessId())
            ->where('is_active', true)->orderBy('name')->limit(300)->get();
        $customers = Customer::query()->withoutGlobalScope('business')
            ->where('business_id', $this->context->businessId())->orderBy('name')->limit(300)->get();
        $settings = BusinessSetting::query()->withoutGlobalScope('business')
            ->where('business_id', $this->context->businessId())->first();

        return view('tenant.restaurant.index', compact(
            'tables', 'sections', 'orders', 'waiters', 'branches', 'branchId', 'products', 'customers', 'settings'
        ) + ['business' => $this->context->business()]);
    }

    public function waiter(Request $request)
    {
        $branchId = $this->branchId($request);
        $this->access->authorize($this->context, 'restaurant.orders.view', $branchId, ['restaurant.view', 'restaurant.manage']);

        $orders = KitchenOrder::query()->withoutGlobalScope('business')
            ->where('business_id', $this->context->businessId())
            ->where('branch_id', $branchId)
            ->with(['table', 'waiter', 'orderItems'])
            ->whereNotIn('status', ['completed', 'cancelled', 'merged'])
            ->orderByDesc('id')
            ->get();

        $tables = RestaurantTable::query()->withoutGlobalScope('business')
            ->where('business_id', $this->context->businessId())
            ->where('branch_id', $branchId)
            ->where('is_active', true)
            ->orderBy('name')->get();
        $waiters = $this->access->waiters($this->context, $branchId);
        $products = Product::query()->withoutGlobalScope('business')
            ->where('business_id', $this->context->businessId())
            ->where('is_active', true)->orderBy('name')->limit(300)->get();
        $branches = Branch::query()->withoutGlobalScope('business')
            ->where('business_id', $this->context->businessId())->orderBy('name')->get();

        return view('tenant.restaurant.waiter', compact('orders', 'tables', 'waiters', 'products', 'branches', 'branchId') + ['business' => $this->context->business()]);
    }

    public function kitchen(Request $request)
    {
        $branchId = $this->branchId($request);
        $this->access->authorize($this->context, 'restaurant.kitchen.view', $branchId, ['restaurant.view', 'restaurant.manage']);

        $tickets = KitchenTicket::query()->withoutGlobalScope('business')
            ->where('business_id', $this->context->businessId())
            ->where('branch_id', $branchId)
            ->with(['items', 'order.table', 'order.waiter'])
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        $branches = Branch::query()->withoutGlobalScope('business')
            ->where('business_id', $this->context->businessId())->orderBy('name')->get();

        return view('tenant.restaurant.kitchen', compact('tickets', 'branches', 'branchId') + ['business' => $this->context->business()]);
    }

    public function storeTable(Request $request)
    {
        $branchId = (int) $request->input('branch_id');
        $this->access->authorize($this->context, 'restaurant.tables.manage', $branchId, ['restaurant.manage']);

        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:80'],
            'table_number' => ['nullable', 'string', 'max:30'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'section_id' => ['nullable', 'integer'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $sectionId = $data['section_id'] ?? null;
        if ($sectionId) {
            $section = RestaurantTableSection::query()->withoutGlobalScope('business')
                ->where('business_id', $this->context->businessId())
                ->where('branch_id', $branchId)
                ->whereKey($sectionId)->first();
            if ($section === null) {
                $sectionId = null;
            }
        }

        RestaurantTable::query()->create([
            'business_id' => $this->context->businessId(),
            'branch_id' => $branchId,
            'restaurant_table_section_id' => $sectionId,
            'name' => $data['name'],
            'table_number' => $data['table_number'] ?? null,
            'capacity' => $data['capacity'] ?? 1,
            'description' => $data['description'] ?? null,
            'status' => RestaurantTable::STATUS_AVAILABLE,
            'is_active' => true,
        ]);

        return redirect()->route('restaurant.index')->with('status', 'Table added.');
    }

    public function updateTable(Request $request, RestaurantTable $table)
    {
        $this->access->authorizeRecord($this->context, $table->business_id, $table->branch_id);
        $this->access->authorize($this->context, 'restaurant.tables.manage', $table->branch_id, ['restaurant.manage']);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:80'],
            'table_number' => ['nullable', 'string', 'max:30'],
            'capacity' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'restaurant_table_section_id' => ['nullable', 'integer'],
            'status' => ['sometimes', 'in:free,occupied,reserved,cleaning,out_of_service'],
            'is_active' => ['sometimes', 'boolean'],
            'reservation_note' => ['nullable', 'string', 'max:255'],
        ]);

        if (array_key_exists('restaurant_table_section_id', $data) && $data['restaurant_table_section_id']) {
            $section = RestaurantTableSection::query()->withoutGlobalScope('business')
                ->where('business_id', $table->business_id)
                ->where('branch_id', $table->branch_id)
                ->whereKey($data['restaurant_table_section_id'])->first();
            if ($section === null) {
                $data['restaurant_table_section_id'] = null;
            }
        }

        $table->fill($data);
        if (isset($data['status']) && $data['status'] === 'reserved' && $table->reserved_at === null) {
            $table->reserved_at = now();
        }
        if (isset($data['status']) && $data['status'] !== 'reserved') {
            $table->reserved_at = null;
            $table->reservation_note = null;
        }
        $table->save();

        return redirect()->route('restaurant.index')->with('status', 'Table updated.');
    }

    public function storeSection(Request $request)
    {
        $branchId = (int) $request->input('branch_id');
        $this->access->authorize($this->context, 'restaurant.tables.manage', $branchId, ['restaurant.manage']);

        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        RestaurantTableSection::query()->create([
            'business_id' => $this->context->businessId(),
            'branch_id' => $branchId,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => true,
        ]);

        return redirect()->route('restaurant.index')->with('status', 'Section added.');
    }

    public function releaseTable(Request $request, RestaurantTable $table)
    {
        $this->access->authorizeRecord($this->context, $table->business_id, $table->branch_id);
        $this->access->authorize($this->context, 'restaurant.tables.manage', $table->branch_id, ['restaurant.manage']);

        $user = $request->user();
        $this->orders->releaseTable($this->context, $table, $user);

        return redirect()->route('restaurant.index')->with('status', 'Table released.');
    }

    public function storeOrder(Request $request)
    {
        $branchId = (int) $request->input('branch_id');
        $this->access->authorize($this->context, 'restaurant.orders.create', $branchId, ['restaurant.manage']);

        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'order_type' => ['nullable', 'in:dine_in,takeaway,delivery'],
            'restaurant_table_id' => ['nullable', 'integer'],
            'waiter_id' => ['nullable', 'integer'],
            'delivery_staff_id' => ['nullable', 'integer'],
            'customer_id' => ['nullable', 'integer'],
            'customer_name' => ['nullable', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:40'],
            'delivery_address' => ['nullable', 'string', 'max:500'],
            'delivery_instructions' => ['nullable', 'string', 'max:500'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $order = $this->orders->createOrder($this->context, $request->user(), $data);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        return redirect()->route('restaurant.orders.show', $order)->with('status', 'Order created.');
    }

    public function showOrder(Request $request, KitchenOrder $order)
    {
        $this->access->authorizeRecord($this->context, $order->business_id, $order->branch_id);
        $this->access->authorize($this->context, 'restaurant.orders.view', $order->branch_id, ['restaurant.view', 'restaurant.manage']);

        $order->load(['table', 'waiter', 'customer', 'orderItems', 'tickets.items', 'bills.items', 'events.user']);
        $branchId = (int) $order->branch_id;
        $tables = RestaurantTable::query()->withoutGlobalScope('business')
            ->where('business_id', $order->business_id)
            ->where('branch_id', $branchId)
            ->where('is_active', true)->orderBy('name')->get();
        $waiters = $this->access->waiters($this->context, $branchId);
        $products = Product::query()->withoutGlobalScope('business')
            ->where('business_id', $order->business_id)
            ->where('is_active', true)->orderBy('name')->limit(300)->get();
        $branches = Branch::query()->withoutGlobalScope('business')
            ->where('business_id', $order->business_id)->orderBy('name')->get();
        $settings = BusinessSetting::query()->withoutGlobalScope('business')
            ->where('business_id', $order->business_id)->first();
        $modifierGroups = ModifierGroup::query()->withoutGlobalScope('business')
            ->where('business_id', $order->business_id)
            ->where('is_active', true)
            ->with(['options' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')])
            ->orderBy('sort_order')->get();

        return view('tenant.restaurant.order', compact('order', 'tables', 'waiters', 'products', 'branches', 'settings', 'modifierGroups') + ['business' => $this->context->business()]);
    }

    public function updateOrder(Request $request, KitchenOrder $order)
    {
        $this->access->authorizeRecord($this->context, $order->business_id, $order->branch_id);
        $this->access->authorize($this->context, 'restaurant.orders.edit', $order->branch_id, ['restaurant.manage']);

        $data = $request->validate([
            'status' => ['required', 'in:pending,preparing,ready,served,cancelled'],
        ]);

        $status = trim($data['status']);
        if ($status === 'cancelled') {
            try {
                $this->orders->cancelOrder($this->context, $order, $request->user(), $request->input('reason'));
            } catch (ValidationException $e) {
                return back()->withErrors($e->errors());
            }
            return redirect()->route('restaurant.index')->with('status', 'Order cancelled.');
        }

        $order->status = $status;
        if ($status === 'served' && $order->served_at === null) {
            $order->served_at = now();
            $order->completed_at = $order->completed_at ?? now();
        }
        $order->updated_by = $request->user()->id;
        $order->save();

        if (in_array($status, ['served', 'cancelled'], true) && $order->restaurant_table_id) {
            RestaurantTable::query()->withoutGlobalScope('business')
                ->where('business_id', $order->business_id)
                ->whereKey($order->restaurant_table_id)
                ->update(['status' => RestaurantTable::STATUS_AVAILABLE]);
        }
        if ($status === 'served') {
            $fresh = $order->fresh();
            $this->kitchen->syncOrderStatus($fresh, $request->user());
            // Orders without kitchen tickets still deduct recipe ingredients once
            // when the business uses the on_kitchen_complete timing.
            $this->recipes->deductForKitchenOrder($fresh, $request->user());
        }

        return redirect()->route('restaurant.index')->with('status', 'Order updated.');
    }

    public function kot(Request $request, KitchenOrder $order)
    {
        $this->access->authorizeRecord($this->context, $order->business_id, $order->branch_id);
        // POS cashiers (sales.create) with the restaurant module enabled can print KOT.
        $this->access->authorize($this->context, 'restaurant.orders.view', $order->branch_id, ['restaurant.view', 'restaurant.manage', 'sales.create']);

        $width = (int) $request->query('width', 80);
        if (! in_array($width, [58, 80], true)) {
            $width = 80;
        }

        $ticket = null;
        if ($request->filled('ticket')) {
            $ticket = KitchenTicket::query()->withoutGlobalScope('business')
                ->where('business_id', $order->business_id)
                ->where('kitchen_order_id', $order->id)
                ->whereKey($request->query('ticket'))
                ->first();
        }
        if ($ticket === null) {
            $ticket = $order->tickets()->latest('id')->first();
        }

        $order->kot_printed_at = now();
        $order->save();

        if ($ticket !== null) {
            $itemLines = $ticket->items->map(fn ($item) => [
                'name' => $item->product_name,
                'quantity' => $item->quantity,
                'unit' => $item->unit,
                'modifiers' => $item->modifiers ?? [],
                'notes' => $item->notes,
            ])->all();
        } elseif ($order->orderItems->isNotEmpty()) {
            $itemLines = $order->orderItems->where('kitchen_status', '!=', 'cancelled')->map(fn ($item) => [
                'name' => $item->product_name,
                'quantity' => $item->quantity,
                'unit' => $item->unit,
                'modifiers' => $item->modifiers ?? [],
                'notes' => $item->notes,
            ])->values()->all();
        } else {
            $itemLines = collect($order->items ?? [])->map(fn ($item) => [
                'name' => $item['name'] ?? 'Item',
                'quantity' => $item['quantity'] ?? 1,
                'unit' => $item['unit'] ?? null,
                'modifiers' => $item['modifiers'] ?? [],
                'notes' => $item['notes'] ?? null,
            ])->all();
        }

        return view('tenant.restaurant.kot', compact('order', 'width', 'ticket', 'itemLines') + ['business' => $this->context->business()]);
    }

    public function addItem(Request $request, KitchenOrder $order)
    {
        $this->access->authorizeRecord($this->context, $order->business_id, $order->branch_id);
        $this->access->authorize($this->context, 'restaurant.orders.edit', $order->branch_id, ['restaurant.manage']);

        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'quantity' => ['nullable', 'numeric', 'gt:0'],
            'modifiers' => ['nullable', 'array'],
            'modifiers.*' => ['integer'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->orders->addItem($this->context, $order, $request->user(), $data);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        return redirect()->route('restaurant.orders.show', $order)->with('status', 'Item added.');
    }

    public function updateItem(Request $request, KitchenOrder $order, KitchenOrderItem $item)
    {
        $this->access->authorizeRecord($this->context, $order->business_id, $order->branch_id);
        $this->access->authorize($this->context, 'restaurant.orders.edit', $order->branch_id, ['restaurant.manage']);

        $data = $request->validate([
            'quantity' => ['nullable', 'numeric', 'gt:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->orders->updateItem($this->context, $order, $item, $request->user(), $data);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('restaurant.orders.show', $order)->with('status', 'Item updated.');
    }

    public function removeItem(Request $request, KitchenOrder $order, KitchenOrderItem $item)
    {
        $this->access->authorizeRecord($this->context, $order->business_id, $order->branch_id);
        $this->access->authorize($this->context, 'restaurant.orders.edit', $order->branch_id, ['restaurant.manage']);

        try {
            $this->orders->removeItem($this->context, $order, $item, $request->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('restaurant.orders.show', $order)->with('status', 'Item removed.');
    }

    public function sendKitchen(Request $request, KitchenOrder $order)
    {
        $this->access->authorizeRecord($this->context, $order->business_id, $order->branch_id);
        $this->access->authorize($this->context, 'restaurant.orders.send', $order->branch_id, ['restaurant.manage']);

        try {
            $ticket = $this->orders->sendKitchen($this->context, $order, $request->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('restaurant.orders.show', $order)
            ->with('status', 'KOT '.$ticket->ticket_number.' sent to the kitchen.');
    }

    public function assignWaiter(Request $request, KitchenOrder $order)
    {
        $this->access->authorizeRecord($this->context, $order->business_id, $order->branch_id);
        $this->access->authorize($this->context, 'restaurant.waiters.manage', $order->branch_id, ['restaurant.manage']);

        $data = $request->validate([
            'waiter_id' => ['required', 'integer'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->orders->assignWaiter($this->context, $order, $request->user(), (int) $data['waiter_id'], $data['reason'] ?? null);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('restaurant.orders.show', $order)->with('status', 'Waiter assigned.');
    }

    public function transferTable(Request $request, KitchenOrder $order)
    {
        $this->access->authorizeRecord($this->context, $order->business_id, $order->branch_id);
        $this->access->authorize($this->context, 'restaurant.orders.transfer', $order->branch_id, ['restaurant.manage']);

        $data = $request->validate([
            'target_table_id' => ['required', 'integer'],
        ]);

        try {
            $this->orders->transferTable($this->context, $order, $request->user(), (int) $data['target_table_id']);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('restaurant.orders.show', $order)->with('status', 'Table transferred.');
    }

    public function mergeOrders(Request $request, KitchenOrder $order)
    {
        $this->access->authorizeRecord($this->context, $order->business_id, $order->branch_id);
        $this->access->authorize($this->context, 'restaurant.orders.merge', $order->branch_id, ['restaurant.manage']);

        $data = $request->validate([
            'target_order_id' => ['required', 'integer'],
        ]);

        $target = KitchenOrder::query()->withoutGlobalScope('business')
            ->where('business_id', $order->business_id)
            ->whereKey($data['target_order_id'])->firstOrFail();

        try {
            $merged = $this->orders->mergeOrders($this->context, $order, $target, $request->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('restaurant.orders.show', $merged)->with('status', 'Orders merged.');
    }

    public function cancelOrder(Request $request, KitchenOrder $order)
    {
        $this->access->authorizeRecord($this->context, $order->business_id, $order->branch_id);
        $this->access->authorize($this->context, 'restaurant.orders.cancel', $order->branch_id, ['restaurant.manage']);

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->orders->cancelOrder($this->context, $order, $request->user(), $data['reason'] ?? null);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('restaurant.index')->with('status', 'Order cancelled.');
    }

    public function finalizeBill(Request $request, KitchenOrder $order)
    {
        $this->access->authorizeRecord($this->context, $order->business_id, $order->branch_id);
        $this->access->authorize($this->context, 'restaurant.orders.bill', $order->branch_id, ['restaurant.manage']);

        $data = $request->validate([
            'discount' => ['nullable', 'numeric', 'min:0'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0'],
        ]);

        try {
            $sale = $this->checkout->finalizeRestaurantOrder(
                $order,
                $request->user(),
                isset($data['discount']) ? (string) $data['discount'] : null,
                isset($data['delivery_fee']) ? (string) $data['delivery_fee'] : null,
            );
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('restaurant.orders.show', $order)->with('status', 'Bill generated: '.$sale->invoice_number);
    }

    public function payBill(Request $request, KitchenOrder $order)
    {
        $this->access->authorizeRecord($this->context, $order->business_id, $order->branch_id);
        $this->access->authorize($this->context, 'restaurant.orders.bill', $order->branch_id, ['restaurant.manage']);

        $data = $request->validate([
            'bill_id' => ['nullable', 'integer'],
            'payment_methods' => ['required', 'array'],
            'payment_methods.*' => ['nullable', 'string'],
            'payment_amounts' => ['required', 'array'],
            'payment_amounts.*' => ['nullable', 'numeric', 'min:0'],
            'payment_references' => ['nullable', 'array'],
            'payment_references.*' => ['nullable', 'string'],
            'payment_tokens' => ['nullable', 'array'],
            'payment_tokens.*' => ['nullable', 'string'],
        ]);

        $bill = null;
        if (! empty($data['bill_id'])) {
            $bill = \App\Models\OrderBill::query()->withoutGlobalScope('business')
                ->where('business_id', $order->business_id)
                ->where('kitchen_order_id', $order->id)
                ->whereKey($data['bill_id'])->first();
        }

        $paymentRows = [];
        foreach ($data['payment_methods'] as $index => $method) {
            $paymentRows[] = [
                'method' => $method,
                'amount' => $data['payment_amounts'][$index] ?? 0,
                'reference' => $data['payment_references'][$index] ?? null,
                'token' => $data['payment_tokens'][$index] ?? null,
            ];
        }

        $sale = Sale::query()->withoutGlobalScope('business')
            ->where('business_id', $order->business_id)
            ->where('kitchen_order_id', $order->id)->first();

        if ($sale === null) {
            return back()->withErrors(['order' => 'Generate the bill before taking payment.']);
        }

        try {
            $this->checkout->payRestaurantSale($sale, $order, $paymentRows, $request->user(), $bill);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('restaurant.orders.show', $order)->with('status', 'Payment recorded.');
    }

    public function splitBill(Request $request, KitchenOrder $order)
    {
        $this->access->authorizeRecord($this->context, $order->business_id, $order->branch_id);
        $this->access->authorize($this->context, 'restaurant.orders.bill', $order->branch_id, ['restaurant.manage']);

        $data = $request->validate([
            'parts' => ['required', 'integer', 'min:2', 'max:20'],
            'guest_prefix' => ['nullable', 'string', 'max:40'],
        ]);

        $sale = Sale::query()->withoutGlobalScope('business')
            ->where('business_id', $order->business_id)
            ->where('kitchen_order_id', $order->id)->first();
        if ($sale === null) {
            return back()->withErrors(['order' => 'Generate the bill before splitting it.']);
        }

        $primary = \App\Models\OrderBill::query()->withoutGlobalScope('business')
            ->where('business_id', $order->business_id)
            ->where('kitchen_order_id', $order->id)
            ->where('is_primary', true)->first();
        if ($primary === null) {
            return back()->withErrors(['order' => 'Generate the bill before splitting it.']);
        }

        DB::transaction(function () use ($order, $primary, $data, $request) {
            $parts = (int) $data['parts'];
            $prefix = $data['guest_prefix'] ?? 'Guest';
            $total = (string) $primary->total;
            $base = bcdiv($total, (string) $parts, 2);
            $remainder = bcsub($total, bcmul($base, (string) ($parts - 1), 2), 2);

            $primary->status = 'split';
            $primary->due_total = '0.00';
            $primary->save();

            for ($i = 1; $i <= $parts; $i++) {
                $amount = $i === $parts ? $remainder : $base;
                \App\Models\OrderBill::query()->create([
                    'business_id' => $order->business_id,
                    'branch_id' => $order->branch_id,
                    'kitchen_order_id' => $order->id,
                    'sale_id' => $sale->id ?? null,
                    'bill_number' => app(\App\Services\InvoiceNumberService::class)->next((int) $order->business_id, 'order_bill', 'BILL'),
                    'split_mode' => 'equal',
                    'guest_label' => $prefix.' '.$i,
                    'status' => 'open',
                    'subtotal' => $amount,
                    'discount_total' => '0.00',
                    'service_charge' => '0.00',
                    'tax_total' => '0.00',
                    'delivery_fee' => '0.00',
                    'total' => $amount,
                    'paid_total' => '0.00',
                    'due_total' => $amount,
                    'is_primary' => false,
                    'finalized_at' => now(),
                    'created_by' => $request->user()->id,
                ]);
            }
        });

        return redirect()->route('restaurant.orders.show', $order)->with('status', 'Bill split into '.$data['parts'].' parts.');
    }

    public function kitchenTransition(Request $request, KitchenTicket $ticket, string $action)
    {
        $this->access->authorizeRecord($this->context, $ticket->business_id, $ticket->branch_id);
        $this->access->authorize($this->context, 'restaurant.kitchen.manage', $ticket->branch_id, ['restaurant.manage']);

        if (! in_array($action, ['accept', 'prepare', 'ready', 'serve', 'cancel'], true)) {
            abort(404);
        }

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            if ($action === 'cancel') {
                $this->kitchen->cancel($ticket, $request->user(), $data['reason'] ?? null);
            } else {
                $this->{$action === 'prepare' ? 'kitchenPrepare' : 'kitchenAction'}($ticket, $action, $request->user());
            }
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('status', 'Kitchen ticket updated.');
    }

    private function kitchenAction(KitchenTicket $ticket, string $action, User $user): void
    {
        match ($action) {
            'accept' => $this->kitchen->accept($ticket, $user),
            'ready' => $this->kitchen->ready($ticket, $user),
            'serve' => $this->kitchen->serve($ticket, $user),
            default => throw ValidationException::withMessages(['action' => 'Unknown kitchen action.']),
        };
    }

    private function kitchenPrepare(KitchenTicket $ticket, string $action, User $user): void
    {
        $this->kitchen->prepare($ticket, $user);
    }

    public function kitchenItemReady(Request $request, KitchenTicket $ticket, int $item)
    {
        $this->access->authorizeRecord($this->context, $ticket->business_id, $ticket->branch_id);
        $this->access->authorize($this->context, 'restaurant.kitchen.manage', $ticket->branch_id, ['restaurant.manage']);

        try {
            $this->kitchen->markItemReady($ticket, $item, $request->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('status', 'Item marked ready.');
    }

    public function kitchenPoll(Request $request)
    {
        $branchId = $this->branchId($request);
        $this->access->authorize($this->context, 'restaurant.kitchen.view', $branchId, ['restaurant.view', 'restaurant.manage']);

        $tickets = KitchenTicket::query()->withoutGlobalScope('business')
            ->where('business_id', $this->context->businessId())
            ->where('branch_id', $branchId)
            ->with(['items'])
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (KitchenTicket $ticket) => [
                'id' => $ticket->id,
                'ticket_number' => $ticket->ticket_number,
                'status' => $ticket->status,
                'table_name' => $ticket->table_name,
                'waiter_name' => $ticket->waiter_name,
                'order_type' => $ticket->order_type,
                'created_at' => $ticket->created_at?->toIso8601String(),
                'items' => $ticket->items->map(fn ($item) => [
                    'id' => $item->id,
                    'product_name' => $item->product_name,
                    'quantity' => (string) $item->quantity,
                    'status' => $item->status,
                ])->values(),
            ]);

        return response()->json(['tickets' => $tickets]);
    }

    public function modifiers(Request $request)
    {
        $branchId = $this->branchId($request);
        $this->access->authorize($this->context, 'restaurant.modifiers.view', $branchId, ['restaurant.view', 'restaurant.manage']);

        $businessId = (int) $this->context->businessId();
        $groups = ModifierGroup::query()->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->with(['options', 'products'])
            ->orderBy('sort_order')->orderBy('id')
            ->get();
        $products = Product::query()->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('is_active', true)->orderBy('name')->get();

        return view('tenant.restaurant.modifiers', compact('groups', 'products', 'branchId') + ['business' => $this->context->business()]);
    }

    public function storeModifierGroup(Request $request)
    {
        $branchId = $this->branchId($request);
        $this->access->authorize($this->context, 'restaurant.modifiers.manage', $branchId, ['restaurant.manage']);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_required' => ['nullable', 'boolean'],
            'min_selections' => ['nullable', 'integer', 'min:0'],
            'max_selections' => ['nullable', 'integer', 'min:1'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        ModifierGroup::query()->create([
            'business_id' => $this->context->businessId(),
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'is_required' => (bool) ($data['is_required'] ?? false),
            'min_selections' => $data['min_selections'] ?? 0,
            'max_selections' => $data['max_selections'] ?? null,
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => true,
        ]);

        return back()->with('status', 'Modifier group created.');
    }

    public function updateModifierGroup(Request $request, ModifierGroup $group)
    {
        $this->access->authorizeRecord($this->context, $group->business_id, $this->branchId($request));
        $this->access->authorize($this->context, 'restaurant.modifiers.manage', $this->branchId($request), ['restaurant.manage']);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_required' => ['nullable', 'boolean'],
            'min_selections' => ['nullable', 'integer', 'min:0'],
            'max_selections' => ['nullable', 'integer', 'min:1'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $group->fill($data);
        $group->save();

        return back()->with('status', 'Modifier group updated.');
    }

    public function destroyModifierGroup(ModifierGroup $group)
    {
        $this->access->authorizeRecord($this->context, $group->business_id, $this->branchId(request()));
        $this->access->authorize($this->context, 'restaurant.modifiers.manage', $this->branchId(request()), ['restaurant.manage']);

        $group->delete();

        return back()->with('status', 'Modifier group deleted.');
    }

    public function storeModifierOption(Request $request, ModifierGroup $group)
    {
        $this->access->authorizeRecord($this->context, $group->business_id, $this->branchId($request));
        $this->access->authorize($this->context, 'restaurant.modifiers.manage', $this->branchId($request), ['restaurant.manage']);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'price_adjustment' => ['nullable', 'numeric'],
            'is_default' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        ModifierOption::query()->create([
            'business_id' => $group->business_id,
            'modifier_group_id' => $group->id,
            'name' => $data['name'],
            'price_adjustment' => number_format((float) ($data['price_adjustment'] ?? 0), 2, '.', ''),
            'is_default' => (bool) ($data['is_default'] ?? false),
            'is_active' => true,
            'sort_order' => $data['sort_order'] ?? 0,
        ]);

        return back()->with('status', 'Modifier option created.');
    }

    public function assignModifiers(Request $request)
    {
        $branchId = $this->branchId($request);
        $this->access->authorize($this->context, 'restaurant.modifiers.manage', $branchId, ['restaurant.manage']);

        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'modifier_group_ids' => ['nullable', 'array'],
            'modifier_group_ids.*' => ['integer'],
        ]);

        $product = Product::query()->withoutGlobalScope('business')
            ->where('business_id', $this->context->businessId())
            ->whereKey($data['product_id'])->firstOrFail();

        $groupIds = $data['modifier_group_ids'] ?? [];
        $validGroups = ModifierGroup::query()->withoutGlobalScope('business')
            ->where('business_id', $this->context->businessId())
            ->whereIn('id', $groupIds)->pluck('id')->all();

        $product->modifierGroups()->sync($validGroups);

        return back()->with('status', 'Product modifiers updated.');
    }

    public function reports(Request $request)
    {
        $branchId = $this->branchId($request);
        $this->access->authorize($this->context, 'restaurant.reports.view', $branchId, ['restaurant.view', 'restaurant.manage']);

        $from = $request->query('from', now()->subDays(30)->toDateString());
        $to = $request->query('to', now()->toDateString());
        $orderType = $request->query('order_type');
        $waiterId = $request->query('waiter_id');

        $query = KitchenOrder::query()->withoutGlobalScope('business')
            ->where('business_id', $this->context->businessId())
            ->where('branch_id', $branchId)
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to);

        if ($orderType) {
            $query->where('order_type', $orderType);
        }
        if ($waiterId) {
            $query->where('waiter_id', $waiterId);
        }

        $orders = $query->with(['waiter', 'table', 'orderItems'])->get();

        $byType = $orders->groupBy('order_type')->map(fn ($rows) => [
            'count' => $rows->count(),
            'total' => number_format($rows->sum(fn ($o) => (float) $o->total), 2, '.', ''),
        ]);
        $byWaiter = $orders->groupBy('waiter_id')->map(fn ($rows) => [
            'name' => $rows->first()->waiter?->name ?? 'Unassigned',
            'count' => $rows->count(),
            'total' => number_format($rows->sum(fn ($o) => (float) $o->total), 2, '.', ''),
        ]);
        $byTable = $orders->whereNotNull('restaurant_table_id')->groupBy('restaurant_table_id')->map(fn ($rows) => [
            'name' => $rows->first()->table?->name ?? 'Table',
            'count' => $rows->count(),
            'total' => number_format($rows->sum(fn ($o) => (float) $o->total), 2, '.', ''),
        ]);

        $modifierSales = \App\Models\SaleItemModifier::query()->withoutGlobalScope('business')
            ->where('business_id', $this->context->businessId())
            ->whereHas('saleItem.sale', fn ($q) => $q->where('branch_id', $branchId))
            ->selectRaw('option_name, group_name, SUM(price_adjustment * quantity) as total, SUM(quantity) as qty')
            ->groupBy('option_name', 'group_name')
            ->get();

        $summary = [
            'orders' => $orders->count(),
            'total' => number_format($orders->sum(fn ($o) => (float) $o->total), 2, '.', ''),
            'cancelled' => $orders->where('status', 'cancelled')->count(),
            'outstanding' => number_format($orders->sum(fn ($o) => (float) $o->due_total), 2, '.', ''),
        ];

        $branches = Branch::query()->withoutGlobalScope('business')
            ->where('business_id', $this->context->businessId())->orderBy('name')->get();
        $waiters = $this->access->waiters($this->context, $branchId);

        return view('tenant.restaurant.reports', compact(
            'summary', 'byType', 'byWaiter', 'byTable', 'modifierSales', 'branches', 'branchId', 'from', 'to', 'orderType', 'waiterId', 'waiters'
        ) + ['business' => $this->context->business()]);
    }
}
