<?php

use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminLoginController;
use App\Http\Controllers\Admin\BusinessCategoryController as AdminBusinessCategoryController;
use App\Http\Controllers\Admin\BusinessController as AdminBusinessController;
use App\Http\Controllers\Admin\BusinessTypeAdminController as AdminBusinessTypeController;
use App\Http\Controllers\Admin\PosTemplateController as AdminPosTemplateController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Admin\PlanController as AdminPlanController;
use App\Http\Controllers\Admin\PlatformAdminController;
use App\Http\Controllers\Admin\SettingController as AdminSettingController;
use App\Http\Controllers\Admin\SubscriptionController as AdminSubscriptionController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\BusinessLogoController;
use App\Http\Controllers\CashRegisterController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerPaymentController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\SupplierPaymentController;
use App\Http\Controllers\BusinessSwitchController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\ModuleController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\PayHereController;
use App\Http\Controllers\BatchController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\AttributeController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\PriceListController;
use App\Http\Controllers\WarehouseController;
use App\Http\Controllers\WarehouseTransferController;
use App\Http\Controllers\RecipeController;
use App\Http\Controllers\Admin\SharedAttributeController as AdminSharedAttributeController;
use App\Http\Controllers\Admin\GlobalUnitController as AdminGlobalUnitController;
use App\Http\Controllers\Admin\IndustryConfigController as AdminIndustryConfigController;
use App\Http\Controllers\RestaurantController;
use App\Http\Controllers\VariantController;
use App\Http\Controllers\SerialController;
use App\Http\Controllers\StockTransferController;
use App\Http\Controllers\SupplierController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');

Route::post('/payments/payhere/notify', [PayHereController::class, 'notify'])
    ->name('payments.payhere.notify')
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class]);

Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])->middleware('throttle:10,1');

    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:20,1');

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:6,1')->name('password.email');

    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->middleware('throttle:6,1')->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::get('/verify-email', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/verify-email/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/businesses', [BusinessSwitchController::class, 'index'])->name('businesses.choose');
    Route::post('/businesses/{business}/switch', [BusinessSwitchController::class, 'switch'])->name('businesses.switch');

    Route::middleware(['verified', 'tenant', 'subscription'])->group(function () {
        Route::get('/business/logo', [BusinessLogoController::class, 'show'])->name('business.logo');

        // Tenant-facing subscription package selection and payment status.
        Route::prefix('subscription')->name('subscription.')->group(function () {
            Route::get('/', [SubscriptionController::class, 'index'])->name('index');
            Route::post('/select', [SubscriptionController::class, 'select'])->name('select');
            Route::post('/store', [SubscriptionController::class, 'select'])->name('store');
            Route::get('/checkout', [SubscriptionController::class, 'checkout'])->name('checkout');
            Route::post('/checkout', [SubscriptionController::class, 'select'])->name('checkout.store');
            Route::get('/callback', [SubscriptionController::class, 'callback'])->name('callback');
            Route::get('/status', [SubscriptionController::class, 'status'])->name('status');
            Route::post('/status', [SubscriptionController::class, 'callback'])->name('status.check');
            Route::get('/upgrade', [SubscriptionController::class, 'upgrade'])->name('upgrade');
        });

        // Compatibility aliases used by tests and older links.
        Route::get('/subscriptions', [SubscriptionController::class, 'index'])->name('subscriptions.index');
        Route::post('/subscriptions/select', [SubscriptionController::class, 'select'])->name('subscriptions.select');
        Route::get('/subscriptions/checkout', [SubscriptionController::class, 'checkout'])->name('subscriptions.checkout');
        Route::get('/subscriptions/callback', [SubscriptionController::class, 'callback'])->name('subscriptions.callback');
        Route::get('/subscriptions/status', [SubscriptionController::class, 'status'])->name('subscriptions.status');
Route::get('/subscriptions/upgrade', [SubscriptionController::class, 'upgrade'])->name('subscriptions.upgrade');
        Route::get('/subscription/packages', [SubscriptionController::class, 'index'])->name('subscription.packages');
        Route::get('/subscription/plans', [SubscriptionController::class, 'index'])->name('subscription.plans');
        Route::get('/subscriptions/packages', [SubscriptionController::class, 'index'])->name('subscriptions.packages');
        Route::get('/subscriptions/plans', [SubscriptionController::class, 'index'])->name('subscriptions.plans');
        Route::post('/subscription/choose', [SubscriptionController::class, 'select'])->name('subscription.choose');
        Route::post('/subscriptions/choose', [SubscriptionController::class, 'select'])->name('subscriptions.choose');
        Route::get('/subscription/payment', [SubscriptionController::class, 'checkout'])->name('subscription.payment');
        Route::get('/subscriptions/payment', [SubscriptionController::class, 'checkout'])->name('subscriptions.payment');

        // Admin Management interface routes.
        Route::middleware(['interface.admin','feature:core'])->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/dashboard/summary', [DashboardController::class, 'summary'])->name('dashboard.summary');

        Route::prefix('onboarding')->name('onboarding')->group(function () {
            Route::get('/', [OnboardingController::class, 'show']);
            Route::post('/profile', [OnboardingController::class, 'updateProfile'])->name('.profile');
            Route::post('/tax', [OnboardingController::class, 'updateTax'])->name('.tax');
            Route::post('/branch', [OnboardingController::class, 'storeBranch'])->name('.branch');
            Route::post('/employee', [OnboardingController::class, 'storeEmployee'])->name('.employee');
            Route::post('/category', [OnboardingController::class, 'storeCategory'])->name('.category');
            Route::post('/product', [OnboardingController::class, 'storeProduct'])->name('.product');
            Route::post('/complete', [OnboardingController::class, 'complete'])->name('.complete');
        });

        // Phase 4: business management.
        Route::get('/branches', [BranchController::class, 'index'])->name('branches.index');
        Route::post('/branches', [BranchController::class, 'store'])->name('branches.store');
        Route::get('/branches/{branch}/edit', [BranchController::class, 'edit'])->name('branches.edit');
        Route::put('/branches/{branch}', [BranchController::class, 'update'])->name('branches.update');
        Route::delete('/branches/{branch}', [BranchController::class, 'destroy'])->name('branches.destroy');

        Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index');
        Route::get('/employees/create', [EmployeeController::class, 'create'])->name('employees.create');
        Route::post('/employees', [EmployeeController::class, 'store'])->name('employees.store');
        Route::get('/employees/{employee}/edit', [EmployeeController::class, 'edit'])->name('employees.edit');
        Route::put('/employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update');
        Route::post('/employees/{employee}/deactivate', [EmployeeController::class, 'deactivate'])->name('employees.deactivate');
        Route::post('/employees/{employee}/activate', [EmployeeController::class, 'activate'])->name('employees.activate');
        Route::post('/employees/{employee}/reset-access', [EmployeeController::class, 'resetAccess'])->name('employees.reset-access');

        Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
        Route::get('/roles/create', [RoleController::class, 'create'])->name('roles.create');
        Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
        Route::get('/roles/{role}/edit', [RoleController::class, 'edit'])->name('roles.edit');
        Route::put('/roles/{role}', [RoleController::class, 'update'])->name('roles.update');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');

        Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('/settings/profile', [SettingsController::class, 'updateProfile'])->name('settings.profile');

        Route::get('/modules', [ModuleController::class, 'index'])->name('modules.index');
        Route::post('/modules/{module}/toggle', [ModuleController::class, 'toggle'])->name('modules.toggle');

        Route::get('/batches', [BatchController::class, 'index'])->name('batches.index');
        Route::get('/batches/create', [BatchController::class, 'create'])->name('batches.create');
        Route::post('/batches', [BatchController::class, 'store'])->name('batches.store');
        Route::delete('/batches/{batch}', [BatchController::class, 'destroy'])->name('batches.destroy');


        Route::get('/variants', [VariantController::class, 'index'])->name('variants.index');
        Route::get('/variants/create', [VariantController::class, 'create'])->name('variants.create');
        Route::post('/variants', [VariantController::class, 'store'])->name('variants.store');
        Route::get('/variants/generate', [VariantController::class, 'generateForm'])->name('variants.generate');
        Route::post('/variants/generate', [VariantController::class, 'generate'])->name('variants.generate.store');
        Route::post('/variants/stock/allocate', [VariantController::class, 'allocateStock'])->name('variants.stock.allocate');
        Route::delete('/variants/{variant}', [VariantController::class, 'destroy'])->name('variants.destroy');

        Route::get('/serials', [SerialController::class, 'index'])->name('serials.index');
        Route::get('/serials/create', [SerialController::class, 'create'])->name('serials.create');
        Route::post('/serials', [SerialController::class, 'store'])->name('serials.store');
        Route::delete('/serials/{serial}', [SerialController::class, 'destroy'])->name('serials.destroy');
        Route::put('/settings/tax', [SettingsController::class, 'updateTax'])->name('settings.tax');
        Route::put('/settings/inventory', [SettingsController::class, 'updateInventory'])->name('settings.inventory');
        Route::put('/serials/{serial}/status', [SerialController::class, 'updateStatus'])->name('serials.status');

        // Phase 3: brands, attributes, units, price lists, recipes.
        Route::get('/brands', [BrandController::class, 'index'])->name('brands.index');
        Route::get('/brands/create', [BrandController::class, 'create'])->name('brands.create');
        Route::post('/brands', [BrandController::class, 'store'])->name('brands.store');
        Route::get('/brands/{brand}/edit', [BrandController::class, 'edit'])->name('brands.edit');
        Route::put('/brands/{brand}', [BrandController::class, 'update'])->name('brands.update');
        Route::delete('/brands/{brand}', [BrandController::class, 'destroy'])->name('brands.destroy');

        Route::get('/attributes', [AttributeController::class, 'index'])->name('attributes.index');
        Route::get('/attributes/create', [AttributeController::class, 'create'])->name('attributes.create');
        Route::post('/attributes', [AttributeController::class, 'store'])->name('attributes.store');
        Route::get('/attributes/{attribute}/edit', [AttributeController::class, 'edit'])->name('attributes.edit');
        Route::put('/attributes/{attribute}', [AttributeController::class, 'update'])->name('attributes.update');
        Route::delete('/attributes/{attribute}', [AttributeController::class, 'destroy'])->name('attributes.destroy');

        Route::get('/units', [UnitController::class, 'index'])->name('units.index');
        Route::get('/units/create', [UnitController::class, 'create'])->name('units.create');
        Route::post('/units', [UnitController::class, 'store'])->name('units.store');
        Route::get('/units/{unit}/edit', [UnitController::class, 'edit'])->name('units.edit');
        Route::put('/units/{unit}', [UnitController::class, 'update'])->name('units.update');
        Route::delete('/units/{unit}', [UnitController::class, 'destroy'])->name('units.destroy');

        Route::get('/price-lists', [PriceListController::class, 'index'])->name('price-lists.index');
        Route::get('/price-lists/create', [PriceListController::class, 'create'])->name('price-lists.create');
        Route::post('/price-lists', [PriceListController::class, 'store'])->name('price-lists.store');
        Route::get('/price-lists/{priceList}/edit', [PriceListController::class, 'edit'])->name('price-lists.edit');
        Route::put('/price-lists/{priceList}', [PriceListController::class, 'update'])->name('price-lists.update');
        Route::delete('/price-lists/{priceList}', [PriceListController::class, 'destroy'])->name('price-lists.destroy');

        Route::get('/recipes', [RecipeController::class, 'index'])->name('recipes.index');
        Route::get('/recipes/create', [RecipeController::class, 'create'])->name('recipes.create');
        Route::post('/recipes', [RecipeController::class, 'store'])->name('recipes.store');
        Route::get('/recipes/{recipe}/edit', [RecipeController::class, 'edit'])->name('recipes.edit');
        Route::put('/recipes/{recipe}', [RecipeController::class, 'update'])->name('recipes.update');
        Route::delete('/recipes/{recipe}', [RecipeController::class, 'destroy'])->name('recipes.destroy');

        // Phase 5: product catalog.
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
        Route::get('/products/export', [ProductController::class, 'export'])->name('products.export');
        Route::get('/products/import', [ProductController::class, 'importForm'])->name('products.import');
        Route::get('/products/import/template', [ProductController::class, 'importTemplate'])->name('products.import.template');
        Route::post('/products/import/preview', [ProductController::class, 'importPreview'])->name('products.import.preview');
        Route::post('/products/import/confirm', [ProductController::class, 'importConfirm'])->name('products.import.confirm');
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
        Route::post('/products/{product}/stock', [ProductController::class, 'adjustStock'])->name('products.stock');

        Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::get('/categories/create', [CategoryController::class, 'create'])->name('categories.create');
        Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::get('/categories/{category}/edit', [CategoryController::class, 'edit'])->name('categories.edit');
        Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');

        }); // end Admin Management interface routes

        // Restaurant operations are shared by Admin and POS interfaces.
        // Controllers enforce module, subscription, permission and branch access.
        // Industry modules depend on business type compatibility and the module toggle, not the plan.
        Route::group([], function () {
            Route::get('/restaurant', [RestaurantController::class, 'index'])->name('restaurant.index');
            Route::get('/restaurant/waiter', [RestaurantController::class, 'waiter'])->name('restaurant.waiter');
            Route::get('/restaurant/kitchen', [RestaurantController::class, 'kitchen'])->name('restaurant.kitchen');
            Route::get('/restaurant/kitchen/poll', [RestaurantController::class, 'kitchenPoll'])->name('restaurant.kitchen.poll');
            Route::get('/restaurant/modifiers', [RestaurantController::class, 'modifiers'])->name('restaurant.modifiers.index');
            Route::get('/restaurant/reports', [RestaurantController::class, 'reports'])->name('restaurant.reports.index');

            Route::post('/restaurant/sections', [RestaurantController::class, 'storeSection'])->name('restaurant.sections.store');
            Route::post('/restaurant/tables', [RestaurantController::class, 'storeTable'])->name('restaurant.tables.store');
            Route::put('/restaurant/tables/{table}', [RestaurantController::class, 'updateTable'])->name('restaurant.tables.update');
            Route::post('/restaurant/tables/{table}/release', [RestaurantController::class, 'releaseTable'])->name('restaurant.tables.release');

            Route::post('/restaurant/orders', [RestaurantController::class, 'storeOrder'])->name('restaurant.orders.store');
            Route::get('/restaurant/orders/{order}', [RestaurantController::class, 'showOrder'])->name('restaurant.orders.show');
            Route::put('/restaurant/orders/{order}', [RestaurantController::class, 'updateOrder'])->name('restaurant.orders.update');
            Route::post('/restaurant/orders/{order}/items', [RestaurantController::class, 'addItem'])->name('restaurant.orders.items.store');
            Route::put('/restaurant/orders/{order}/items/{item}', [RestaurantController::class, 'updateItem'])->name('restaurant.orders.items.update');
            Route::delete('/restaurant/orders/{order}/items/{item}', [RestaurantController::class, 'removeItem'])->name('restaurant.orders.items.destroy');
            Route::post('/restaurant/orders/{order}/send', [RestaurantController::class, 'sendKitchen'])->name('restaurant.orders.send');
            Route::post('/restaurant/orders/{order}/waiter', [RestaurantController::class, 'assignWaiter'])->name('restaurant.orders.assign_waiter');
            Route::post('/restaurant/orders/{order}/transfer', [RestaurantController::class, 'transferTable'])->name('restaurant.orders.transfer');
            Route::post('/restaurant/orders/{order}/merge', [RestaurantController::class, 'mergeOrders'])->name('restaurant.orders.merge');
            Route::post('/restaurant/orders/{order}/cancel', [RestaurantController::class, 'cancelOrder'])->name('restaurant.orders.cancel');
            Route::post('/restaurant/orders/{order}/bill', [RestaurantController::class, 'finalizeBill'])->name('restaurant.orders.bill');
            Route::post('/restaurant/orders/{order}/pay', [RestaurantController::class, 'payBill'])->name('restaurant.orders.pay');
            Route::post('/restaurant/orders/{order}/split', [RestaurantController::class, 'splitBill'])->name('restaurant.orders.split');
            Route::get('/restaurant/orders/{order}/kot', [RestaurantController::class, 'kot'])->name('restaurant.orders.kot');

            Route::post('/restaurant/kitchen/tickets/{ticket}/{action}', [RestaurantController::class, 'kitchenTransition'])->name('restaurant.kitchen.tickets.transition');
            Route::post('/restaurant/kitchen/tickets/{ticket}/items/{item}/ready', [RestaurantController::class, 'kitchenItemReady'])->name('restaurant.kitchen.items.ready');

            Route::post('/restaurant/modifiers/groups', [RestaurantController::class, 'storeModifierGroup'])->name('restaurant.modifiers.groups.store');
            Route::put('/restaurant/modifiers/groups/{group}', [RestaurantController::class, 'updateModifierGroup'])->name('restaurant.modifiers.groups.update');
            Route::delete('/restaurant/modifiers/groups/{group}', [RestaurantController::class, 'destroyModifierGroup'])->name('restaurant.modifiers.groups.destroy');
            Route::post('/restaurant/modifiers/groups/{group}/options', [RestaurantController::class, 'storeModifierOption'])->name('restaurant.modifiers.options.store');
            Route::post('/restaurant/modifiers/assign', [RestaurantController::class, 'assignModifiers'])->name('restaurant.modifiers.assign');

            // Service & Job Management module.
            Route::prefix('service')->name('service.')->middleware('module:service')->group(function () {
                Route::get('/catalogue', [\App\Http\Controllers\ServiceJobController::class, 'catalogueIndex'])->name('catalogue.index');
                Route::get('/catalogue/create', [\App\Http\Controllers\ServiceJobController::class, 'catalogueCreate'])->name('catalogue.create');
                Route::post('/catalogue', [\App\Http\Controllers\ServiceJobController::class, 'catalogueStore'])->name('catalogue.store');
                Route::get('/catalogue/{service}/edit', [\App\Http\Controllers\ServiceJobController::class, 'catalogueEdit'])->name('catalogue.edit');
                Route::put('/catalogue/{service}', [\App\Http\Controllers\ServiceJobController::class, 'catalogueUpdate'])->name('catalogue.update');
                Route::delete('/catalogue/{service}', [\App\Http\Controllers\ServiceJobController::class, 'catalogueDestroy'])->name('catalogue.destroy');

                Route::get('/jobs', [\App\Http\Controllers\ServiceJobController::class, 'jobsIndex'])->name('jobs.index');
                Route::get('/jobs/create', [\App\Http\Controllers\ServiceJobController::class, 'jobsCreate'])->name('jobs.create');
                Route::post('/jobs', [\App\Http\Controllers\ServiceJobController::class, 'jobsStore'])->name('jobs.store');
                Route::get('/jobs/{job}', [\App\Http\Controllers\ServiceJobController::class, 'jobsShow'])->name('jobs.show');
                Route::get('/jobs/{job}/edit', [\App\Http\Controllers\ServiceJobController::class, 'jobsEdit'])->name('jobs.edit');
                Route::put('/jobs/{job}', [\App\Http\Controllers\ServiceJobController::class, 'jobsUpdate'])->name('jobs.update');
                Route::post('/jobs/{job}/assign', [\App\Http\Controllers\ServiceJobController::class, 'jobsAssign'])->name('jobs.assign');
                Route::post('/jobs/{job}/transition', [\App\Http\Controllers\ServiceJobController::class, 'jobsTransition'])->name('jobs.transition');
                Route::post('/jobs/{job}/cancel', [\App\Http\Controllers\ServiceJobController::class, 'jobsCancel'])->name('jobs.cancel');
                Route::post('/jobs/{job}/charges', [\App\Http\Controllers\ServiceJobController::class, 'jobsAddCharge'])->name('jobs.charges.store');
                Route::delete('/jobs/{job}/charges/{item}', [\App\Http\Controllers\ServiceJobController::class, 'jobsRemoveCharge'])->name('jobs.charges.destroy');
                Route::post('/jobs/{job}/payments', [\App\Http\Controllers\ServiceJobController::class, 'jobsRecordPayment'])->name('jobs.payments.store');
                Route::post('/jobs/{job}/attachments', [\App\Http\Controllers\ServiceJobController::class, 'jobsAddAttachment'])->name('jobs.attachments.store');
                Route::get('/customers/{customer}/history', [\App\Http\Controllers\ServiceJobController::class, 'customerHistory'])->name('customers.history');
            });

            // Repair & Automotive module.
            Route::prefix('repair')->name('repair.')->middleware('module:repair')->group(function () {
                Route::get('/devices', [\App\Http\Controllers\RepairController::class, 'devicesIndex'])->name('devices.index');
                Route::get('/devices/create', [\App\Http\Controllers\RepairController::class, 'devicesCreate'])->name('devices.create');
                Route::post('/devices', [\App\Http\Controllers\RepairController::class, 'devicesStore'])->name('devices.store');
                Route::get('/devices/{device}/edit', [\App\Http\Controllers\RepairController::class, 'devicesEdit'])->name('devices.edit');
                Route::put('/devices/{device}', [\App\Http\Controllers\RepairController::class, 'devicesUpdate'])->name('devices.update');

                Route::get('/vehicles', [\App\Http\Controllers\RepairController::class, 'vehiclesIndex'])->name('vehicles.index');
                Route::get('/vehicles/create', [\App\Http\Controllers\RepairController::class, 'vehiclesCreate'])->name('vehicles.create');
                Route::post('/vehicles', [\App\Http\Controllers\RepairController::class, 'vehiclesStore'])->name('vehicles.store');

                Route::get('/jobs', [\App\Http\Controllers\RepairController::class, 'jobsIndex'])->name('jobs.index');
                Route::get('/jobs/create', [\App\Http\Controllers\RepairController::class, 'jobsCreate'])->name('jobs.create');
                Route::post('/jobs', [\App\Http\Controllers\RepairController::class, 'jobsStore'])->name('jobs.store');
                Route::get('/jobs/{job}', [\App\Http\Controllers\RepairController::class, 'jobsShow'])->name('jobs.show');
                Route::get('/jobs/{job}/edit', [\App\Http\Controllers\RepairController::class, 'jobsEdit'])->name('jobs.edit');
                Route::put('/jobs/{job}', [\App\Http\Controllers\RepairController::class, 'jobsUpdate'])->name('jobs.update');
                Route::post('/jobs/{job}/transition', [\App\Http\Controllers\RepairController::class, 'jobsTransition'])->name('jobs.transition');
                Route::post('/jobs/{job}/approve', [\App\Http\Controllers\RepairController::class, 'jobsApprove'])->name('jobs.approve');
                Route::post('/jobs/{job}/deliver', [\App\Http\Controllers\RepairController::class, 'jobsDeliver'])->name('jobs.deliver');
                Route::post('/jobs/{job}/cancel', [\App\Http\Controllers\RepairController::class, 'jobsCancel'])->name('jobs.cancel');
                Route::post('/jobs/{job}/charges', [\App\Http\Controllers\RepairController::class, 'jobsAddCharge'])->name('jobs.charges.store');
                Route::delete('/jobs/{job}/charges/{item}', [\App\Http\Controllers\RepairController::class, 'jobsRemoveCharge'])->name('jobs.charges.destroy');
                Route::post('/jobs/{job}/payments', [\App\Http\Controllers\RepairController::class, 'jobsRecordPayment'])->name('jobs.payments.store');
                Route::post('/jobs/{job}/warranty', [\App\Http\Controllers\RepairController::class, 'jobsAddWarrantyClaim'])->name('jobs.warranty.store');
                Route::post('/jobs/{job}/attachments', [\App\Http\Controllers\RepairController::class, 'jobsAddAttachment'])->name('jobs.attachments.store');
            });

            // Appointment Management module.
            Route::prefix('appointment')->name('appointment.')->middleware('module:appointment')->group(function () {
                Route::get('/', [\App\Http\Controllers\AppointmentController::class, 'index'])->name('index');
                Route::get('/create', [\App\Http\Controllers\AppointmentController::class, 'create'])->name('create');
                Route::post('/', [\App\Http\Controllers\AppointmentController::class, 'store'])->name('store');
                // Static paths must be registered before the {appointment} wildcard.
                Route::get('/services', [\App\Http\Controllers\AppointmentController::class, 'servicesIndex'])->name('services.index');
                Route::post('/services', [\App\Http\Controllers\AppointmentController::class, 'servicesStore'])->name('services.store');
                Route::get('/staff', [\App\Http\Controllers\AppointmentController::class, 'staffIndex'])->name('staff.index');
                Route::post('/staff', [\App\Http\Controllers\AppointmentController::class, 'staffStore'])->name('staff.store');
                Route::get('/performance', [\App\Http\Controllers\AppointmentController::class, 'staffPerformance'])->name('performance');
                Route::get('/{appointment}', [\App\Http\Controllers\AppointmentController::class, 'show'])->name('show');
                Route::post('/{appointment}/reschedule', [\App\Http\Controllers\AppointmentController::class, 'reschedule'])->name('reschedule');
                Route::post('/{appointment}/cancel', [\App\Http\Controllers\AppointmentController::class, 'cancel'])->name('cancel');
                Route::post('/{appointment}/no-show', [\App\Http\Controllers\AppointmentController::class, 'noShow'])->name('no-show');
                Route::post('/{appointment}/payments', [\App\Http\Controllers\AppointmentController::class, 'recordPayment'])->name('payments.store');
            });

            // Rental Management module.
            Route::prefix('rental')->name('rental.')->middleware('module:rental')->group(function () {
                Route::get('/', [\App\Http\Controllers\RentalController::class, 'index'])->name('index');
                Route::get('/create', [\App\Http\Controllers\RentalController::class, 'create'])->name('create');
                Route::post('/', [\App\Http\Controllers\RentalController::class, 'store'])->name('store');
                // Static paths must be registered before the {booking} wildcard.
                Route::get('/assets', [\App\Http\Controllers\RentalController::class, 'assetsIndex'])->name('assets.index');
                Route::post('/assets', [\App\Http\Controllers\RentalController::class, 'assetsStore'])->name('assets.store');
                Route::post('/categories', [\App\Http\Controllers\RentalController::class, 'categoriesStore'])->name('categories.store');
                Route::get('/{booking}', [\App\Http\Controllers\RentalController::class, 'show'])->name('show');
                Route::post('/{booking}/checkout', [\App\Http\Controllers\RentalController::class, 'checkout'])->name('checkout');
                Route::post('/{booking}/return', [\App\Http\Controllers\RentalController::class, 'processReturn'])->name('return');
                Route::post('/{booking}/cancel', [\App\Http\Controllers\RentalController::class, 'cancel'])->name('cancel');
            });
        });

        // Product images are shared by Admin and Cashier POS screens.
        Route::get('/products/{product}/image', [ProductController::class, 'image'])->name('products.image');

        Route::middleware('feature:pos')->group(function () {
        // Phase 5: point of sale.
        Route::get('/pos', [PosController::class, 'index'])->name('pos.index');
        Route::get('/pos/payment', [PosController::class, 'payment'])->name('pos.payment');
        Route::post('/pos/scan', [PosController::class, 'scan'])->name('pos.scan');
        Route::post('/pos/cart/add', [PosController::class, 'addToCart'])->name('pos.cart.add');
        Route::post('/pos/cart/update', [PosController::class, 'updateCart'])->name('pos.cart.update');
        Route::post('/pos/cart/remove', [PosController::class, 'removeFromCart'])->name('pos.cart.remove');
        Route::post('/pos/cart/clear', [PosController::class, 'clearCart'])->name('pos.cart.clear');
        Route::post('/pos/cart/discount', [PosController::class, 'applyDiscount'])->name('pos.cart.discount');
        Route::post('/pos/cart/discount/clear', [PosController::class, 'clearDiscount'])->name('pos.cart.discount.clear');
        Route::post('/pos/customer', [PosController::class, 'setCustomer'])->name('pos.customer');
        Route::post('/pos/order-details', [PosController::class, 'setOrderDetails'])->name('pos.order-details');
        Route::post('/pos/send-kitchen', [PosController::class, 'sendToKitchen'])->name('pos.send-kitchen');
        Route::post('/pos/branch', [PosController::class, 'switchBranch'])->name('pos.branch');
        Route::post('/pos/hold', [PosController::class, 'hold'])->name('pos.hold');
        Route::get('/pos/held', [PosController::class, 'held'])->name('pos.held');
        Route::post('/pos/held/{heldSale}/resume', [PosController::class, 'resume'])->name('pos.held.resume');
        Route::post('/pos/checkout', [PosController::class, 'checkout'])->name('pos.checkout');
        }); // end pos features

        // Cashier POS sales history (separate from Admin Sales Management).
        Route::get('/pos/sales-history', [SaleController::class, 'posIndex'])->middleware('feature:pos')->name('pos.sales');

        Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('/customers/create', [CustomerController::class, 'create'])->name('customers.create');
        Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
        Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
        Route::get('/customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
        Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
        Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->name('customers.destroy');

        // Phase 5: sales, returns and refunds.
        // Admin Sales Management. POS users are sent to their own sales history.
        Route::get('/sales', [SaleController::class, 'index'])->middleware('interface.admin')->name('sales.index');
        Route::get('/sales/{sale}', [SaleController::class, 'show'])->name('sales.show');
        Route::get('/sales/{sale}/receipt', [SaleController::class, 'receipt'])->name('sales.receipt');
        Route::post('/sales/{sale}/refund', [SaleController::class, 'refund'])->name('sales.refund');

        Route::middleware('feature:pos')->group(function () {
        // Phase 5: cash registers.
        Route::get('/cash-registers', [CashRegisterController::class, 'index'])->name('cash.index');
        Route::post('/cash-registers/open', [CashRegisterController::class, 'open'])->name('cash.open');
        Route::post('/cash-registers/sessions/{session}/movement', [CashRegisterController::class, 'cashMove'])->name('cash.movement');
        Route::post('/cash-registers/sessions/{session}/close', [CashRegisterController::class, 'close'])->name('cash.close');
        }); // end pos features

        // Admin Management interface: inventory, purchasing, finance, reports and alerts.
        Route::middleware('interface.admin')->group(function () {
        Route::middleware('feature:inventory')->group(function () {
        // Phase 6: inventory, purchasing and transfers.
        Route::get('/suppliers', [SupplierController::class, 'index'])->name('suppliers.index');
        Route::get('/suppliers/create', [SupplierController::class, 'create'])->name('suppliers.create');
        Route::post('/suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
        Route::get('/suppliers/{supplier}/edit', [SupplierController::class, 'edit'])->name('suppliers.edit');
        Route::put('/suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
        Route::delete('/suppliers/{supplier}', [SupplierController::class, 'destroy'])->name('suppliers.destroy');

        Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->middleware('feature:purchases')->name('purchase-orders.index');
        Route::get('/purchase-orders/create', [PurchaseOrderController::class, 'create'])->middleware('feature:purchases')->name('purchase-orders.create');
        Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])->middleware('feature:purchases')->name('purchase-orders.store');
        Route::get('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->middleware('feature:purchases')->name('purchase-orders.show');
        Route::get('/purchase-orders/{purchaseOrder}/edit', [PurchaseOrderController::class, 'edit'])->middleware('feature:purchases')->name('purchase-orders.edit');
        Route::put('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'update'])->middleware('feature:purchases')->name('purchase-orders.update');
        Route::delete('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'destroy'])->middleware('feature:purchases')->name('purchase-orders.destroy');
        Route::post('/purchase-orders/{purchaseOrder}/receive', [PurchaseOrderController::class, 'receive'])->middleware('feature:purchases')->name('purchase-orders.receive');
        Route::post('/purchase-orders/{purchaseOrder}/cancel', [PurchaseOrderController::class, 'cancel'])->middleware('feature:purchases')->name('purchase-orders.cancel');

        Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
        Route::get('/inventory/movements', [InventoryController::class, 'movements'])->name('inventory.movements');
        Route::post('/inventory/adjust', [InventoryController::class, 'adjust'])->name('inventory.adjust');

        Route::get('/warehouses', [WarehouseController::class, 'index'])->name('warehouses.index');
        Route::get('/warehouses/create', [WarehouseController::class, 'create'])->name('warehouses.create');
        Route::post('/warehouses', [WarehouseController::class, 'store'])->name('warehouses.store');
        Route::get('/warehouses/{warehouse}/edit', [WarehouseController::class, 'edit'])->name('warehouses.edit');
        Route::put('/warehouses/{warehouse}', [WarehouseController::class, 'update'])->name('warehouses.update');
        Route::delete('/warehouses/{warehouse}', [WarehouseController::class, 'destroy'])->name('warehouses.destroy');

        Route::get('/warehouse-transfers', [WarehouseTransferController::class, 'index'])->name('warehouse-transfers.index');
        Route::get('/warehouse-transfers/create', [WarehouseTransferController::class, 'create'])->name('warehouse-transfers.create');
        Route::post('/warehouse-transfers', [WarehouseTransferController::class, 'store'])->name('warehouse-transfers.store');
        Route::get('/warehouse-transfers/{warehouseTransfer}', [WarehouseTransferController::class, 'show'])->name('warehouse-transfers.show');
        Route::post('/warehouse-transfers/{warehouseTransfer}/submit', [WarehouseTransferController::class, 'submit'])->name('warehouse-transfers.submit');
        Route::post('/warehouse-transfers/{warehouseTransfer}/approve', [WarehouseTransferController::class, 'approve'])->name('warehouse-transfers.approve');
        Route::post('/warehouse-transfers/{warehouseTransfer}/dispatch', [WarehouseTransferController::class, 'dispatch'])->name('warehouse-transfers.dispatch');
        Route::post('/warehouse-transfers/{warehouseTransfer}/receive', [WarehouseTransferController::class, 'receive'])->name('warehouse-transfers.receive');
        Route::post('/warehouse-transfers/{warehouseTransfer}/complete', [WarehouseTransferController::class, 'complete'])->name('warehouse-transfers.complete');
        Route::post('/warehouse-transfers/{warehouseTransfer}/cancel', [WarehouseTransferController::class, 'cancel'])->name('warehouse-transfers.cancel');

        }); // end inventory features
        Route::middleware('feature:finance')->group(function () {
        // Phase 7: finance.
        Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
        Route::get('/expenses/create', [ExpenseController::class, 'create'])->name('expenses.create');
        Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
        Route::get('/expenses/{expense}/edit', [ExpenseController::class, 'edit'])->name('expenses.edit');
        Route::put('/expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
        Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');

        Route::get('/customer-payments', [CustomerPaymentController::class, 'index'])->name('customer-payments.index');
        Route::get('/customer-payments/create', [CustomerPaymentController::class, 'create'])->name('customer-payments.create');
        Route::post('/customer-payments', [CustomerPaymentController::class, 'store'])->name('customer-payments.store');

        Route::get('/supplier-payments', [SupplierPaymentController::class, 'index'])->name('supplier-payments.index');
        Route::get('/supplier-payments/create', [SupplierPaymentController::class, 'create'])->name('supplier-payments.create');
        Route::post('/supplier-payments', [SupplierPaymentController::class, 'store'])->name('supplier-payments.store');

        Route::get('/finance/ledger', [FinanceController::class, 'ledger'])->name('finance.ledger');
        Route::get('/finance/reports', [FinanceController::class, 'reports'])->name('finance.reports');

        }); // end finance features

        Route::middleware('feature:inventory')->group(function () {
        Route::get('/stock-transfers', [StockTransferController::class, 'index'])->name('transfers.index');
        Route::get('/stock-transfers/create', [StockTransferController::class, 'create'])->name('transfers.create');
        Route::post('/stock-transfers', [StockTransferController::class, 'store'])->name('transfers.store');
        Route::get('/stock-transfers/{stockTransfer}', [StockTransferController::class, 'show'])->name('transfers.show');
        }); // end inventory features

        // Phase 9: reports, analytics, exports and notifications.
        Route::middleware('feature:reports')->prefix('reports')->name('reports.')->group(function () {
            Route::get('/', [ReportController::class, 'index'])->name('index');
            Route::get('/sales', [ReportController::class, 'sales'])->name('sales');
            Route::get('/legacy-refunds', [ReportController::class, 'legacyRefunds'])->name('legacy-refunds');
            Route::get('/inventory', [ReportController::class, 'inventory'])->name('inventory');
            Route::get('/purchases', [ReportController::class, 'purchases'])->name('purchases');
            Route::get('/finance', [ReportController::class, 'finance'])->name('finance');
            Route::get('/export', [ReportController::class, 'export'])->name('export');
        });

        Route::middleware('feature:reports')->group(function () {
            Route::get('/alerts', [NotificationController::class, 'index'])->name('notifications.index');
            Route::post('/alerts/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
            Route::post('/alerts/{notification}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
        }); // end reports features
        }); // end Admin Management interface routes
    });
});

/*
|--------------------------------------------------------------------------
| Platform (Super Admin) panel
|--------------------------------------------------------------------------
*/
Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AdminLoginController::class, 'showLogin'])->name('login');
    Route::post('/login', [AdminLoginController::class, 'login'])->middleware('throttle:20,1')->name('login.store');
    Route::get('/mfa', [AdminLoginController::class, 'showMfa'])->name('mfa');
    Route::post('/mfa', [AdminLoginController::class, 'verifyMfa'])->middleware('throttle:10,1')->name('mfa.verify');

    Route::middleware(['auth:platform_admin', 'platform.admin'])->group(function () {
        Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
        Route::post('/logout', [AdminLoginController::class, 'destroy'])->name('logout');

        Route::get('/businesses', [AdminBusinessController::class, 'index'])->name('businesses.index');
        Route::get('/businesses/{business}', [AdminBusinessController::class, 'show'])->name('businesses.show');
        Route::patch('/businesses/{business}/notes', [AdminBusinessController::class, 'updateNotes'])->name('businesses.notes');

        Route::middleware('platform.role:super_admin')->group(function () {
            Route::post('/businesses/{business}/suspend', [AdminBusinessController::class, 'suspend'])->name('businesses.suspend');
            Route::post('/businesses/{business}/activate', [AdminBusinessController::class, 'activate'])->name('businesses.activate');

            Route::get('/business-categories', [AdminBusinessCategoryController::class, 'index'])->name('business-categories.index');
            Route::get('/business-categories/create', [AdminBusinessCategoryController::class, 'create'])->name('business-categories.create');
            Route::post('/business-categories', [AdminBusinessCategoryController::class, 'store'])->name('business-categories.store');
            Route::get('/business-categories/{businessCategory}/edit', [AdminBusinessCategoryController::class, 'edit'])->name('business-categories.edit');
            Route::put('/business-categories/{businessCategory}', [AdminBusinessCategoryController::class, 'update'])->name('business-categories.update');
            Route::post('/business-categories/{businessCategory}/toggle', [AdminBusinessCategoryController::class, 'toggle'])->name('business-categories.toggle');

            Route::get('/business-types', [AdminBusinessTypeController::class, 'index'])->name('business-types.index');
            Route::get('/business-types/create', [AdminBusinessTypeController::class, 'create'])->name('business-types.create');
            Route::post('/business-types', [AdminBusinessTypeController::class, 'store'])->name('business-types.store');
            Route::get('/business-types/{businessType}/edit', [AdminBusinessTypeController::class, 'edit'])->name('business-types.edit');
            Route::put('/business-types/{businessType}', [AdminBusinessTypeController::class, 'update'])->name('business-types.update');
            Route::post('/business-types/{businessType}/toggle', [AdminBusinessTypeController::class, 'toggle'])->name('business-types.toggle');

            Route::get('/pos-templates', [AdminPosTemplateController::class, 'index'])->name('pos-templates.index');
            Route::get('/pos-templates/create', [AdminPosTemplateController::class, 'create'])->name('pos-templates.create');
            Route::post('/pos-templates', [AdminPosTemplateController::class, 'store'])->name('pos-templates.store');
            Route::get('/pos-templates/{posTemplate}/edit', [AdminPosTemplateController::class, 'edit'])->name('pos-templates.edit');
            Route::put('/pos-templates/{posTemplate}', [AdminPosTemplateController::class, 'update'])->name('pos-templates.update');
            Route::post('/pos-templates/{posTemplate}/toggle', [AdminPosTemplateController::class, 'toggle'])->name('pos-templates.toggle');

            Route::get('/plans', [AdminPlanController::class, 'index'])->name('plans.index');
            Route::get('/plans/create', [AdminPlanController::class, 'create'])->name('plans.create');
            Route::post('/plans', [AdminPlanController::class, 'store'])->name('plans.store');
            Route::get('/plans/{plan}/edit', [AdminPlanController::class, 'edit'])->name('plans.edit');
            Route::put('/plans/{plan}', [AdminPlanController::class, 'update'])->name('plans.update');

            Route::get('/settings', [AdminSettingController::class, 'edit'])->name('settings.edit');
            Route::put('/settings', [AdminSettingController::class, 'update'])->name('settings.update');
            Route::match(['post','put'],'/settings/test-mail', [AdminSettingController::class, 'testMail'])->name('settings.test-mail');
            Route::match(['post','put'],'/settings/test-sms', [AdminSettingController::class, 'testSms'])->name('settings.test-sms');
            Route::match(['post','put'],'/settings/test-payment', [AdminSettingController::class, 'testPayment'])->name('settings.test-payment');

            Route::get('/shared-attributes', [AdminSharedAttributeController::class, 'index'])->name('shared-attributes.index');
            Route::post('/shared-attributes', [AdminSharedAttributeController::class, 'store'])->name('shared-attributes.store');
            Route::delete('/shared-attributes/{attribute}', [AdminSharedAttributeController::class, 'destroy'])->name('shared-attributes.destroy');

            Route::get('/global-units', [AdminGlobalUnitController::class, 'index'])->name('global-units.index');
            Route::post('/global-units', [AdminGlobalUnitController::class, 'store'])->name('global-units.store');
            Route::put('/global-units/{unit}', [AdminGlobalUnitController::class, 'update'])->name('global-units.update');
            Route::delete('/global-units/{unit}', [AdminGlobalUnitController::class, 'destroy'])->name('global-units.destroy');

            Route::get('/industry-config', [AdminIndustryConfigController::class, 'index'])->name('industry-config.index');
            Route::get('/industry-config/{businessType}/edit', [AdminIndustryConfigController::class, 'edit'])->name('industry-config.edit');
            Route::put('/industry-config/{businessType}', [AdminIndustryConfigController::class, 'update'])->name('industry-config.update');

            Route::get('/admins', [PlatformAdminController::class, 'index'])->name('admins.index');
            Route::post('/admins', [PlatformAdminController::class, 'store'])->name('admins.store');
            Route::post('/admins/{admin}/toggle', [PlatformAdminController::class, 'toggle'])->name('admins.toggle');
            Route::post('/admins/{admin}/reset-password', [PlatformAdminController::class, 'resetPassword'])->name('admins.reset-password');
        });

        Route::middleware('platform.role:finance_admin')->group(function () {
            Route::get('/subscriptions', [AdminSubscriptionController::class, 'index'])->name('subscriptions.index');
            Route::get('/subscriptions/{subscription}/edit', [AdminSubscriptionController::class, 'edit'])->name('subscriptions.edit');
            Route::put('/subscriptions/{subscription}', [AdminSubscriptionController::class, 'update'])->name('subscriptions.update');

            Route::get('/payments', [AdminPaymentController::class, 'index'])->name('payments.index');
            Route::get('/payments/create', [AdminPaymentController::class, 'create'])->name('payments.create');
            Route::post('/payments', [AdminPaymentController::class, 'store'])->name('payments.store');
            Route::post('/payments/{payment}/status', [AdminPaymentController::class, 'updateStatus'])->name('payments.status');
        });
    });
});
