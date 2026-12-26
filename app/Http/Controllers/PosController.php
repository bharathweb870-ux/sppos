<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\HeldSale;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\Sale;
use App\Models\StockBalance;
use App\Services\CartService;
use App\Services\CashRegisterService;
use App\Services\CheckoutService;
use App\Services\ModuleAccessService;
use App\Services\ModuleManager;
use App\Services\PlanEntitlements;
use App\Services\PosTemplateResolver;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PosController extends Controller
{
    use UsesTenantAccess;

    public function __construct(
        private readonly CartService $cart,
        private readonly ModuleAccessService $moduleAccess,
        private readonly CashRegisterService $registers,
        private readonly PosTemplateResolver $templates,
        private readonly ModuleManager $modules,
        private readonly PlanEntitlements $entitlements,
    ) {
    }

    public function index(Request $request, TenantContext $context): View|RedirectResponse
    {
        $this->authorizeAction($context, 'sales.create');

        // Keep admins in the POS layout while they use POS tabs.
        $request->session()->put('pos_mode', true);

        $business = $context->business();
        $branch = $this->resolveBranch($context);

        $registerSession = $this->registers->openSessionFor((int) $business->id, $branch->id, $request->user()->id);

        // Fall back to any open register session for this branch so the POS
        // keeps working when a register is already open (e.g. by another user).
        if ($registerSession === null) {
            $registerSession = \App\Models\CashRegisterSession::query()
                ->withoutGlobalScope('business')
                ->where('business_id', (int) $business->id)
                ->where('branch_id', $branch->id)
                ->where('status', \App\Models\CashRegisterSession::STATUS_OPEN)
                ->latest('id')
                ->first();
        }

        // Cashier POS users must open a register before they start selling.
        if ($context->isPosInterface() && $registerSession === null) {
            return redirect()->route('cash.index')
                ->with('status', 'Open a cash register session before you start selling.');
        }
        $search = trim((string) $request->query('q', ''));
        $categoryId = $request->query('category_id');

        $products = Product::query()
            ->where('business_id', $business->id)
            ->where('is_active', true)
            ->with([
                'variants',
                'serials' => fn ($query) => $query
                    ->where('branch_id', $branch->id)
                    ->where('status', ProductSerial::STATUS_IN_STOCK),
                'modifierGroups.options',
            ])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)
                        ->orWhere('sku', 'like', $like)
                        ->orWhere('barcode', 'like', $like);
                });
            })
            ->when($categoryId !== null && $categoryId !== '', fn ($query) => $query->where('category_id', (int) $categoryId))
            ->orderBy('name')
            ->limit(200)
            ->get();

        // One query for all product stock values (no query per product card).
        $stockByProduct = StockBalance::query()
            ->where('business_id', $business->id)
            ->where('branch_id', $branch->id)
            ->whereIn('product_id', $products->pluck('id'))
            ->pluck('quantity', 'product_id');

        $posTemplate = $this->templates->forBusiness($business);
        $restaurantEnabled = $this->moduleAccess->allowsBusinessModule($business, 'restaurant');
        // Restaurant type and module are ready, but the current plan has no industry_modules feature.
        $restaurantPlanBlocked = ! $restaurantEnabled
            && in_array($posTemplate['layout_key'] ?? '', ['restaurant_grid', 'quick_drinks', 'quick_order', 'production_orders', 'events_orders'], true)
            && in_array('restaurant', $this->modules->keysForBusinessType($business->type?->slug), true)
            && $this->modules->isEnabled((int) $business->id, 'restaurant')
            && ! $this->entitlements->hasFeature($business, 'industry_modules');
        $restaurantTables = [];
        if ($restaurantEnabled) {
            $restaurantTables = \App\Models\RestaurantTable::query()
                ->where('business_id', $business->id)
                ->where('branch_id', $branch->id)
                ->orderBy('name')
                ->get();
        }

        $todaySales = (float) Sale::query()
            ->where('business_id', $business->id)
            ->where('branch_id', $branch->id)
            ->whereDate('sold_at', now()->toDateString())
            ->sum('total');

        return view('tenant.pos.index', [
            'business' => $business,
            'branch' => $branch,
            'registerSession' => $registerSession,
            'todaySales' => $todaySales,
            'branches' => $this->accessibleBranches($context),
            'products' => $products,
            'stockByProduct' => $stockByProduct,
            'categories' => Category::query()
                ->where('business_id', $business->id)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(),
            'customers' => Customer::query()
                ->where('business_id', $business->id)
                ->where('is_active', true)
                ->orderBy('name')
                ->limit(200)
                ->get(),
            'cart' => $this->cart->computed(),
            'customer' => $this->cart->customer(),
            'filters' => ['q' => $search, 'category_id' => $categoryId],
            'methods' => \App\Models\Sale::PAYMENT_METHODS,
            'heldCount' => HeldSale::query()->where('business_id', $business->id)->where('user_id', $request->user()->id)->count(),
            'restaurantTables' => $restaurantTables,
            'restaurantEnabled' => $restaurantEnabled,
            'restaurantPlanBlocked' => $restaurantPlanBlocked,
            'posTemplate' => $posTemplate,
        ]);
    }

    public function scan(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'sales.create');

        $data = $request->validate(['barcode' => ['required', 'string', 'max:100']]);
        $code = trim($data['barcode']);

        $branch = $this->resolveBranch($context);

        // Serial number scan takes precedence for mobile-shop products.
        $serial = \App\Models\ProductSerial::query()
            ->where('business_id', $context->businessId())
            ->where('branch_id', $branch->id)
            ->where('serial_number', $code)
            ->where('status', \App\Models\ProductSerial::STATUS_IN_STOCK)
            ->first();

        if ($serial !== null) {
            $product = $serial->product;

            if ($product !== null && $product->is_active && $product->business_id === $context->businessId()) {
                $this->cart->add($product->id, 1, null, [$serial->id]);

                return redirect()->route('pos.index')->with('status', $product->name.' (serial '.$code.') added to the cart.');
            }
        }

        $variant = \App\Models\ProductVariant::query()
            ->where('business_id', $context->businessId())
            ->where('barcode', $code)
            ->first();

        if ($variant !== null && $variant->product !== null && $variant->product->is_active) {
            $this->cart->add($variant->product->id, 1, $variant->id);

            return redirect()->route('pos.index')->with('status', $variant->product->name.' (variant '.$code.') added to the cart.');
        }

        $product = Product::query()
            ->where('business_id', $context->businessId())
            ->where('is_active', true)
            ->where(function ($query) use ($code) {
                $query->where('barcode', $code)->orWhere('sku', $code);
            })
            ->first();

        if ($product === null) {
            return redirect()->route('pos.index')->withErrors(['barcode' => 'No active product matches "'.$code.'".']);
        }

        $this->cart->add($product->id, 1);

        return redirect()->route('pos.index')->with('status', $product->name.' added to the cart.');
    }

    public function addToCart(Request $request, TenantContext $context): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $this->authorizeAction($context, 'sales.create');

        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'quantity' => ['nullable', 'numeric', 'min:0.001', 'max:100000'],
            'variant_id' => ['nullable', 'integer'],
            'serial_ids' => ['nullable', 'array'],
            'serial_ids.*' => ['nullable'],
            'modifiers' => ['nullable', 'array'],
            'modifiers.*' => ['integer'],
            'selling_unit_id' => ['nullable', 'integer'],
            'order_type' => ['nullable', 'string', 'in:dine_in,takeaway,delivery'],
            'restaurant_table_id' => ['nullable', 'integer'],
        ]);

        $product = Product::query()
            ->where('business_id', $context->businessId())
            ->where('is_active', true)
            ->whereKey((int) $data['product_id'])
            ->first();

        if ($product === null) {
            throw ValidationException::withMessages(['product' => 'This product is not available.']);
        }

        // Minimum order quantity enforcement.
        $moq = (float) ($product->min_order_quantity ?? 1);
        $qty = (float) ($data['quantity'] ?? 1);
        if ($moq > 1 && $qty < $moq) {
            throw ValidationException::withMessages(['quantity' => 'Minimum order quantity for '.$product->name.' is '.$moq.'.']);
        }

        // Mandatory variant selection for products that have variants.
        $hasVariants = $product->variants()->exists();
        $variantId = isset($data['variant_id']) ? (int) $data['variant_id'] : null;
        if ($hasVariants && $variantId === null) {
            throw ValidationException::withMessages(['variant_id' => 'Select a variant for '.$product->name.'.']);
        }
        if ($hasVariants && $variantId !== null) {
            $validVariant = \App\Models\ProductVariant::query()
                ->where('business_id', $context->businessId())
                ->where('product_id', $product->id)
                ->whereKey($variantId)
                ->exists();
            if (! $validVariant) {
                throw ValidationException::withMessages(['variant_id' => 'Select a valid variant for '.$product->name.'.']);
            }
        }

        // Mandatory serial selection for serial-tracked products.
        $hasSerials = \App\Models\ProductSerial::query()
            ->where('business_id', $context->businessId())
            ->where('product_id', $product->id)
            ->exists();
        $serialIds = array_values(array_map('intval', array_filter($data['serial_ids'] ?? [], fn ($v) => $v !== null && $v !== '')));
        if ($hasSerials) {
            $qty = (float) ($data['quantity'] ?? 1);
            if (count($serialIds) !== (int) round($qty, 0) || abs($qty - round($qty, 0)) > 0.0001) {
                throw ValidationException::withMessages(['serial_ids' => 'Select one serial per unit for '.$product->name.'.']);
            }
        }

        $this->cart->add(
            $product->id,
            (float) ($data['quantity'] ?? 1),
            isset($data['variant_id']) ? (int) $data['variant_id'] : null,
            array_values(array_map('intval', array_filter($data['serial_ids'] ?? [], fn ($v) => $v !== null && $v !== ''))),
            array_values(array_map('intval', array_filter($data['modifiers'] ?? [], fn ($v) => $v !== null && $v !== ''))),
            isset($data['selling_unit_id']) ? (int) $data['selling_unit_id'] : null
        );

        if (! empty($data['order_type'])) {
            session(['pos_order_type' => $data['order_type']]);
        }
        if (array_key_exists('restaurant_table_id', $data)) {
            session(['pos_restaurant_table_id' => $data['restaurant_table_id']]);
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $product->name.' added to cart.', 'cart' => $this->cart->computed()]);
        }

        return redirect()->route('pos.index');
    }

    public function updateCart(Request $request, TenantContext $context): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $this->authorizeAction($context, 'sales.create');

        $data = $request->validate([
            'line_key' => ['nullable', 'string', 'max:120'],
            'product_id' => ['required', 'integer'],
            'variant_id' => ['nullable', 'integer'],
            'quantity' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);

        $exists = Product::query()
            ->where('business_id', $context->businessId())
            ->whereKey((int) $data['product_id'])
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages(['product' => 'This product is not available.']);
        }

        // Discounts need the discount permission, both here and at checkout.
        $discount = $context->hasPermission('sales.discount') ? (float) ($data['discount'] ?? 0) : 0.0;

        $this->cart->update(
            $data['line_key'] ?? (int) $data['product_id'],
            (float) ($data['quantity'] ?? 0),
            $discount,
            isset($data['variant_id']) ? (int) $data['variant_id'] : null
        );

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'cart' => $this->cart->computed()]);
        }

        return redirect()->route('pos.index');
    }

    public function removeFromCart(Request $request, TenantContext $context): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $this->authorizeAction($context, 'sales.create');

        $data = $request->validate([
            'line_key' => ['nullable', 'string', 'max:120'],
            'product_id' => ['required', 'integer'],
            'variant_id' => ['nullable', 'integer'],
        ]);
        $this->cart->remove(
            $data['line_key'] ?? (int) $data['product_id'],
            isset($data['variant_id']) ? (int) $data['variant_id'] : null
        );

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'cart' => $this->cart->computed()]);
        }

        return redirect()->route('pos.index');
    }

    public function clearCart(TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'sales.create');

        $this->cart->clear(true);
        $this->cart->regenerateKey();
        session()->forget(['pos_order_type', 'pos_restaurant_table_id', 'pos_delivery_phone', 'pos_delivery_address', 'pos_delivery_charge', 'pos_pending_kitchen_order_id']);

        return redirect()->route('pos.index')->with('status', 'Cart cleared.');
    }

    public function applyDiscount(Request $request, TenantContext $context): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $this->authorizeAction($context, 'sales.create');

        if (! $context->hasPermission('sales.discount')) {
            throw ValidationException::withMessages(['discount' => 'You do not have permission to apply discounts.']);
        }

        $data = $request->validate([
            'type' => ['required', 'string', 'in:percent,amount'],
            'value' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ]);

        $this->cart->setDiscount($data['type'], (float) $data['value']);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'cart' => $this->cart->computed()]);
        }

        return redirect()->route('pos.index');
    }

    public function clearDiscount(Request $request, TenantContext $context): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $this->authorizeAction($context, 'sales.create');

        $this->cart->clearDiscount();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'cart' => $this->cart->computed()]);
        }

        return redirect()->route('pos.index');
    }

    public function setCustomer(Request $request, TenantContext $context): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $this->authorizeAction($context, 'sales.create');

        $data = $request->validate(['customer_id' => ['nullable', 'integer']]);
        $customerId = $data['customer_id'] ?? null;

        if ($customerId !== null) {
            $exists = Customer::query()
                ->where('business_id', $context->businessId())
                ->where('is_active', true)
                ->whereKey((int) $customerId)
                ->exists();

            if (! $exists) {
                throw ValidationException::withMessages(['customer_id' => 'Select a valid customer.']);
            }

            $customerId = (int) $customerId;
        }

        $this->cart->setCustomer($customerId);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'cart' => $this->cart->computed()]);
        }

        return redirect()->route('pos.index');
    }

    public function setOrderDetails(Request $request, TenantContext $context): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $this->authorizeAction($context, 'sales.create');

        $data = $request->validate([
            'order_type' => ['nullable', 'string', 'in:dine_in,takeaway,delivery'],
            'restaurant_table_id' => ['nullable', 'integer'],
            'delivery_phone' => ['nullable', 'string', 'max:30'],
            'delivery_address' => ['nullable', 'string', 'max:500'],
            'delivery_charge' => ['nullable', 'numeric', 'min:0'],
        ]);

        if (! empty($data['order_type'])) {
            session(['pos_order_type' => $data['order_type']]);
        }
        if (array_key_exists('restaurant_table_id', $data)) {
            session(['pos_restaurant_table_id' => $data['restaurant_table_id']]);
        }
        if (array_key_exists('delivery_phone', $data)) {
            session(['pos_delivery_phone' => $data['delivery_phone']]);
        }
        if (array_key_exists('delivery_address', $data)) {
            session(['pos_delivery_address' => $data['delivery_address']]);
        }
        if (array_key_exists('delivery_charge', $data)) {
            session(['pos_delivery_charge' => $data['delivery_charge']]);
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect()->route('pos.index');
    }

    public function switchBranch(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'sales.create');

        $data = $request->validate(['branch_id' => ['required', 'integer']]);
        $branch = $this->findBranch($context, (int) $data['branch_id']);
        $this->authorizeBranch($context, $branch->id);

        if (! $branch->is_active) {
            throw ValidationException::withMessages(['branch_id' => 'This branch is not active.']);
        }

        session(['pos_branch_id' => $branch->id]);

        return redirect()->route('pos.index')->with('status', 'Now selling from '.$branch->name.'.');
    }

    public function hold(Request $request, TenantContext $context): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $this->authorizeAction($context, 'sales.hold');

        $data = $request->validate(['note' => ['nullable', 'string', 'max:255']]);

        if ($this->cart->items() === []) {
            throw ValidationException::withMessages(['cart' => 'Your cart is empty.']);
        }

        if ($this->cart->customerId() !== null && $this->cart->customer() === null) {
            $this->cart->setCustomer(null);
        }

        $branch = $this->resolveBranch($context);

        $held = new HeldSale([
            'branch_id' => $branch->id,
            'user_id' => $request->user()->id,
            'customer_id' => $this->cart->customerId(),
            'cart' => [
                'items' => $this->cart->items(),
                'discount_type' => $this->cart->discountType(),
                'discount_value' => $this->cart->discountValue(),
                'order_type' => session('pos_order_type'),
                'restaurant_table_id' => session('pos_restaurant_table_id'),
                'delivery_phone' => session('pos_delivery_phone'),
                'delivery_address' => session('pos_delivery_address'),
                'delivery_charge' => session('pos_delivery_charge'),
            ],
            'note' => $data['note'] ?? null,
        ]);
        $held->business_id = $context->businessId();
        $held->save();

        $this->cart->clear();
        session()->forget(['pos_order_type', 'pos_restaurant_table_id', 'pos_delivery_phone', 'pos_delivery_address', 'pos_delivery_charge', 'pos_pending_kitchen_order_id']);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => 'Sale held.']);
        }

        return redirect()->route('pos.index')->with('status', 'Sale held. You can resume it from Held sales.');
    }

    public function held(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'sales.hold');

        $request->session()->put('pos_mode', true);

        $business = $context->business();

        $held = HeldSale::query()
            ->where('business_id', $business->id)
            ->when($context->hasBranchRestriction(), fn ($query) => $query->whereIn('branch_id', $context->branchIds() ?? []))
            ->with(['user', 'branch'])
            ->latest('id')
            ->get();

        return view('tenant.pos.held', [
            'business' => $business,
            'held' => $held,
        ]);
    }

    public function resume(TenantContext $context, HeldSale $heldSale): RedirectResponse
    {
        $this->authorizeAction($context, 'sales.hold');
        $this->authorizeRecord($context, $heldSale->business_id);
        $this->authorizeBranch($context, (int) $heldSale->branch_id);

        $items = (array) ($heldSale->cart['items'] ?? []);
        $customerId = $heldSale->customer_id;
        $heldCart = (array) ($heldSale->cart ?? []);

        if ($customerId !== null) {
            $valid = Customer::query()->where('business_id', $context->businessId())->whereKey($customerId)->exists();
            $customerId = $valid ? $customerId : null;
        }

        $this->cart->loadFromHeld($items, $customerId, $heldCart);
        session(['pos_branch_id' => $heldSale->branch_id]);
        session()->forget(['pos_order_type', 'pos_restaurant_table_id', 'pos_delivery_phone', 'pos_delivery_address', 'pos_delivery_charge', 'pos_pending_kitchen_order_id']);
        if (! empty($heldCart['order_type'])) {
            session(['pos_order_type' => $heldCart['order_type']]);
        }
        if (! empty($heldCart['restaurant_table_id'])) {
            session(['pos_restaurant_table_id' => $heldCart['restaurant_table_id']]);
        }
        if (! empty($heldCart['delivery_phone'])) {
            session(['pos_delivery_phone' => $heldCart['delivery_phone']]);
        }
        if (! empty($heldCart['delivery_address'])) {
            session(['pos_delivery_address' => $heldCart['delivery_address']]);
        }
        if (isset($heldCart['delivery_charge'])) {
            session(['pos_delivery_charge' => $heldCart['delivery_charge']]);
        }

        $heldSale->delete();

        return redirect()->route('pos.index')->with('status', 'Held sale resumed.');
    }

    public function payment(Request $request, TenantContext $context): View|RedirectResponse
    {
        $this->authorizeAction($context, 'sales.create');

        $request->session()->put('pos_mode', true);

        $business = $context->business();
        $branch = $this->resolveBranch($context);

        $openSession = $this->registers->openSessionFor((int) $business->id, $branch->id, $request->user()->id);
        if ($openSession === null) {
            $openSession = \App\Models\CashRegisterSession::query()
                ->withoutGlobalScope('business')
                ->where('business_id', (int) $business->id)
                ->where('branch_id', $branch->id)
                ->where('status', \App\Models\CashRegisterSession::STATUS_OPEN)
                ->latest('id')
                ->first();
        }
        if ($context->isPosInterface() && $openSession === null) {
            return redirect()->route('cash.index')
                ->with('status', 'Open a cash register session before you start selling.');
        }

        $restaurantEnabled = $this->moduleAccess->allowsBusinessModule($business, 'restaurant');
        $restaurantTables = [];
        if ($restaurantEnabled) {
            $restaurantTables = \App\Models\RestaurantTable::query()
                ->where('business_id', $business->id)
                ->where('branch_id', $branch->id)
                ->orderBy('name')
                ->get();
        }

        return view('tenant.pos.payment', [
            'business' => $business,
            'branch' => $branch,
            'cart' => $this->cart->computed(),
            'customer' => $this->cart->customer(),
            'methods' => \App\Models\Sale::PAYMENT_METHODS,
            'restaurantTables' => $restaurantTables,
            'restaurantEnabled' => $restaurantEnabled,
            'posTemplate' => $this->templates->forBusiness($business),
        ]);
    }

    public function sendToKitchen(Request $request, TenantContext $context, \App\Services\RestaurantOrderService $restaurantOrders): \Illuminate\Http\JsonResponse
    {
        $this->authorizeAction($context, 'sales.create');
        $business = $context->business();

        // Same module check as the POS display: business type + module enabled + subscription.
        if (! $this->moduleAccess->allowsBusinessModule($business, 'restaurant')) {
            return response()->json(['success' => false, 'ok' => false, 'message' => 'Restaurant module is not available.'], 403);
        }

        $branch = $this->resolveBranch($context);
        $computed = $this->cart->computed();
        if ($computed['lines'] === []) {
            return response()->json(['success' => false, 'ok' => false, 'message' => 'Cart is empty. Add a product first.'], 422);
        }

        $orderType = (string) session('pos_order_type', 'dine_in');
        if (! in_array($orderType, ['dine_in', 'takeaway', 'delivery'], true)) {
            $orderType = 'dine_in';
        }
        $tableId = session('pos_restaurant_table_id');
        // Table is optional for Dine-in orders.

        $deliveryPhone = session('pos_delivery_phone');
        $deliveryAddress = session('pos_delivery_address');
        $deliveryCharge = session('pos_delivery_charge', 0);
        $customer = $this->cart->customer();

        if ($orderType === 'delivery' && (trim((string) $deliveryPhone) === '' || trim((string) $deliveryAddress) === '')) {
            return response()->json(['success' => false, 'ok' => false, 'message' => 'Enter delivery phone and address.'], 422);
        }

        $lock = \Illuminate\Support\Facades\Cache::lock('pos-kot-'.$business->id.'-'.$request->session()->getId(), 15);
        if (! $lock->get()) {
            return response()->json(['success' => false, 'ok' => false, 'message' => 'KOT creation is already in progress.'], 429);
        }

        try {
            $result = \Illuminate\Support\Facades\DB::transaction(function () use ($context, $request, $business, $branch, $computed, $orderType, $tableId, $deliveryPhone, $deliveryAddress, $deliveryCharge, $customer, $restaurantOrders) {
                $order = null;
                $pendingId = session('pos_pending_kitchen_order_id');
                if ($pendingId !== null) {
                    $order = \App\Models\KitchenOrder::query()->withoutGlobalScope('business')
                        ->where('business_id', $business->id)->whereKey($pendingId)->lockForUpdate()->first();
                    if ($order === null || $order->sale_id !== null || $order->bill_status === 'finalized') {
                        $order = null;
                    }
                }

                if ($order === null) {
                    $order = $restaurantOrders->createOrder($context, $request->user(), [
                        'branch_id' => $branch->id,
                        'order_type' => $orderType,
                        'restaurant_table_id' => $orderType === 'dine_in' ? (int) $tableId : null,
                        'customer_id' => $customer?->id,
                        'customer_name' => $customer?->name,
                        'customer_phone' => $deliveryPhone ?: $customer?->mobile,
                        'delivery_address' => $deliveryAddress,
                        'delivery_fee' => $deliveryCharge,
                        'notes' => $request->input('note'),
                    ]);
                }

                // Idempotency: skip cart lines that already exist on this pending order.
                $existing = $order->orderItems()->where('kitchen_status', '!=', 'cancelled')->get();
                $used = [];
                foreach ($existing as $item) {
                    $modIds = collect($item->modifiers ?? [])->pluck('option_id')->filter()->map(fn ($id) => (int) $id)->sort()->values()->implode(',');
                    $used[] = $item->product_id.'|'.number_format((float) $item->quantity, 3, '.', '').'|'.$modIds;
                }

                foreach ($computed['lines'] as $line) {
                    $modifierIds = collect($line['modifiers'] ?? [])->pluck('option_id')->filter()->map(fn ($id) => (int) $id)->values()->all();
                    sort($modifierIds);
                    $signature = $line['product_id'].'|'.number_format((float) $line['quantity'], 3, '.', '').'|'.implode(',', $modifierIds);
                    $idx = array_search($signature, $used, true);
                    if ($idx !== false) {
                        unset($used[$idx]);
                        continue;
                    }
                    $restaurantOrders->addItem($context, $order, $request->user(), [
                        'product_id' => $line['product_id'],
                        'quantity' => $line['quantity'],
                        'modifiers' => $modifierIds,
                        'notes' => null,
                    ]);
                }

                try {
                    $ticket = $restaurantOrders->sendKitchen($context, $order->fresh(), $request->user());
                } catch (\Illuminate\Validation\ValidationException $e) {
                    $existingTicket = $order->tickets()->latest('id')->first();
                    if ($existingTicket === null) {
                        throw $e;
                    }
                    $ticket = $existingTicket;
                }

                return ['order' => $order->fresh(), 'ticket' => $ticket];
            });
        } catch (\Illuminate\Validation\ValidationException $e) {
            $message = collect($e->errors())->flatten()->first() ?: 'Unable to create KOT. Please try again.';
            return response()->json(['success' => false, 'ok' => false, 'message' => $message, 'errors' => $e->errors()], 422);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('POS KOT failed', ['business_id' => $business->id, 'error' => $e->getMessage()]);
            return response()->json(['success' => false, 'ok' => false, 'message' => 'Unable to create KOT. Please try again.'], 500);
        } finally {
            optional($lock)->release();
        }

        $order = $result['order'];
        $ticket = $result['ticket'];
        session(['pos_pending_kitchen_order_id' => $order->id, 'pos_last_kitchen_order_id' => $order->id]);

        return response()->json([
            'success' => true,
            'ok' => true,
            'message' => 'KOT created successfully: '.$ticket->ticket_number,
            'kitchen_order_id' => $order->id,
            'kitchen_ticket_id' => $ticket->id,
            'ticket_number' => $ticket->ticket_number,
            'order_number' => $order->order_number,
            'kot_url' => route('restaurant.orders.kot', ['order' => $order->id, 'ticket' => $ticket->id]),
        ]);
    }
    public function checkout(Request $request, TenantContext $context, CheckoutService $checkout): RedirectResponse
    {
        $this->authorizeAction($context, 'sales.create');

        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
            'payments' => ['required', 'array', 'min:1'],
            'payments.*.method' => ['nullable', 'string', 'max:30'],
            'payments.*.amount' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'restaurant_table_id' => ['nullable', 'integer'],
            'order_type' => ['nullable', 'string', 'in:dine_in,takeaway,delivery'],
        ]);

        $branch = $this->resolveBranch($context);
        $customer = $this->cart->customer();

        if ($customer !== null && $customer->business_id !== $context->businessId()) {
            $customer = null;
        }

        $sale = $checkout->checkout(
            $context->business(),
            $context,
            $branch,
            $request->user(),
            $customer,
            $data['payments'],
            $data['note'] ?? null,
            $this->cart->key(),
            isset($data['restaurant_table_id']) ? (int) $data['restaurant_table_id'] : null,
            $data['order_type'] ?? null
        );

        $this->cart->clear();
        session()->forget(['pos_order_type', 'pos_restaurant_table_id', 'pos_delivery_phone', 'pos_delivery_address', 'pos_delivery_charge', 'pos_pending_kitchen_order_id']);

        if ($sale->kitchen_order_id !== null) {
            session(['pos_last_kitchen_order_id' => $sale->kitchen_order_id]);
        }

        return redirect()->route('sales.receipt', ['sale' => $sale, 'print' => 1])
            ->with('status', 'Sale '.$sale->invoice_number.' completed.');
    }

    private function accessibleBranches(TenantContext $context)
    {
        return Branch::query()
            ->where('business_id', $context->businessId())
            ->where('is_active', true)
            ->when($context->hasBranchRestriction(), fn ($query) => $query->whereIn('id', $context->branchIds() ?? []))
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();
    }

    private function resolveBranch(TenantContext $context): Branch
    {
        $branches = $this->accessibleBranches($context);

        abort_if($branches->isEmpty(), 403, 'You do not have access to an active branch.');

        $selectedId = session('pos_branch_id');

        if ($selectedId !== null) {
            $selected = $branches->firstWhere('id', (int) $selectedId);

            if ($selected !== null) {
                return $selected;
            }
        }

        return $branches->firstWhere('is_default', true) ?? $branches->first();
    }
}
