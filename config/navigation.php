<?php

/*
|--------------------------------------------------------------------------
| Interface navigation
|--------------------------------------------------------------------------
| Admin Management and Cashier POS have separate menus.
| Each item lists route names and the permissions that can see it.
| "permissions" means ANY of the listed permissions is enough.
| "feature" limits the item to plans that include that subscription feature.
| "module" limits the item to a compatible and enabled industry module.
*/

return [
    'admin' => [
        ['label' => 'Dashboard', 'section' => 'Overview', 'route' => 'dashboard', 'active' => 'dashboard', 'permissions' => [], 'feature' => 'core'],
        ['label' => 'Point of sale', 'section' => 'Sales', 'route' => 'pos.index', 'active' => 'pos.index', 'permissions' => ['sales.create'], 'feature' => 'pos'],
        ['label' => 'Sales', 'section' => 'Sales', 'route' => 'sales.index', 'active' => 'sales.*', 'permissions' => ['sales.view'], 'feature' => 'core'],
        ['label' => 'Cash registers', 'section' => 'Sales', 'route' => 'cash.index', 'active' => 'cash.*', 'permissions' => ['sales.create', 'sales.view', 'finance.view'], 'feature' => 'pos'],
        ['label' => 'Inventory', 'section' => 'Inventory', 'route' => 'inventory.index', 'active' => 'inventory.*', 'permissions' => ['inventory.view'], 'feature' => 'inventory'],
        ['label' => 'Stock transfers', 'section' => 'Inventory', 'route' => 'transfers.index', 'active' => 'transfers.*', 'permissions' => ['inventory.view'], 'feature' => 'inventory'],
        ['label' => 'Purchase orders', 'section' => 'Purchasing', 'route' => 'purchase-orders.index', 'active' => 'purchase-orders.*', 'permissions' => ['purchases.view'], 'feature' => 'purchases'],
        ['label' => 'Suppliers', 'section' => 'Purchasing', 'route' => 'suppliers.index', 'active' => 'suppliers.*', 'permissions' => ['suppliers.view'], 'feature' => 'inventory'],
        ['label' => 'Customers', 'section' => 'Customers & Finance', 'route' => 'customers.index', 'active' => 'customers.*', 'permissions' => ['customers.view'], 'feature' => 'core'],
        ['label' => 'Expenses', 'section' => 'Customers & Finance', 'route' => 'expenses.index', 'active' => 'expenses.*', 'permissions' => ['finance.view'], 'feature' => 'finance'],
        ['label' => 'Customer payments', 'section' => 'Customers & Finance', 'route' => 'customer-payments.index', 'active' => 'customer-payments.*', 'permissions' => ['finance.view'], 'feature' => 'finance'],
        ['label' => 'Supplier payments', 'section' => 'Customers & Finance', 'route' => 'supplier-payments.index', 'active' => 'supplier-payments.*', 'permissions' => ['finance.view'], 'feature' => 'finance'],
        ['label' => 'Finance ledger', 'section' => 'Customers & Finance', 'route' => 'finance.ledger', 'active' => 'finance.ledger', 'permissions' => ['finance.view'], 'feature' => 'finance'],
        ['label' => 'Finance reports', 'section' => 'Customers & Finance', 'route' => 'finance.reports', 'active' => 'finance.reports', 'permissions' => ['reports.view'], 'feature' => 'finance'],
        ['label' => 'Reports & analytics', 'section' => 'Customers & Finance', 'route' => 'reports.index', 'active' => 'reports.*', 'permissions' => ['reports.view'], 'feature' => 'reports'],
        ['label' => 'Alerts', 'section' => 'Customers & Finance', 'route' => 'notifications.index', 'active' => 'notifications.*', 'permissions' => ['reports.view', 'inventory.view', 'finance.view', 'purchases.view', 'grocery.view'], 'feature' => 'reports', 'badge' => 'alerts'],
        ['label' => 'Products', 'section' => 'Catalogue', 'route' => 'products.index', 'active' => 'products.*', 'permissions' => ['products.view'], 'feature' => 'core'],
        ['label' => 'Categories', 'section' => 'Catalogue', 'route' => 'categories.index', 'active' => 'categories.*', 'permissions' => ['products.view'], 'feature' => 'core'],
        ['label' => 'Brands', 'section' => 'Catalogue', 'route' => 'brands.index', 'active' => 'brands.*', 'permissions' => ['brands.view'], 'feature' => 'core'],
        ['label' => 'Attributes', 'section' => 'Catalogue', 'route' => 'attributes.index', 'active' => 'attributes.*', 'permissions' => ['attributes.view'], 'feature' => 'core'],
        ['label' => 'Units', 'section' => 'Catalogue', 'route' => 'units.index', 'active' => 'units.*', 'permissions' => ['units.view'], 'feature' => 'core'],
        ['label' => 'Price lists', 'section' => 'Catalogue', 'route' => 'price-lists.index', 'active' => 'price-lists.*', 'permissions' => ['price_lists.view'], 'feature' => 'core'],
        ['label' => 'Recipes', 'section' => 'Catalogue', 'route' => 'recipes.index', 'active' => 'recipes.*', 'permissions' => ['recipes.view'], 'feature' => 'core'],
        ['label' => 'Warehouses', 'section' => 'Inventory', 'route' => 'warehouses.index', 'active' => 'warehouses.*', 'permissions' => ['warehouses.view'], 'feature' => 'inventory'],
        ['label' => 'Warehouse transfers', 'section' => 'Inventory', 'route' => 'warehouse-transfers.index', 'active' => 'warehouse-transfers.*', 'permissions' => ['inventory.view'], 'feature' => 'inventory'],
        ['label' => 'Branches', 'section' => 'People & Settings', 'route' => 'branches.index', 'active' => 'branches.*', 'permissions' => ['branches.view'], 'feature' => 'core'],
        ['label' => 'Employees', 'section' => 'People & Settings', 'route' => 'employees.index', 'active' => 'employees.*', 'permissions' => ['employees.view'], 'feature' => 'core'],
        ['label' => 'Roles & permissions', 'section' => 'People & Settings', 'route' => 'roles.index', 'active' => 'roles.*', 'permissions' => ['roles.view'], 'feature' => 'core'],
        ['label' => 'Business settings', 'section' => 'People & Settings', 'route' => 'settings.edit', 'active' => 'settings.*', 'permissions' => ['settings.view'], 'feature' => 'core'],
        ['label' => 'Industry modules', 'section' => 'People & Settings', 'route' => 'modules.index', 'active' => 'modules.*', 'permissions' => ['modules.view'], 'feature' => 'core'],
        ['label' => 'Serials', 'section' => 'Industry', 'route' => 'serials.index', 'active' => 'serials.*', 'permissions' => ['mobile_shop.view'], 'feature' => 'industry_modules', 'module' => 'mobile_shop'],
        ['label' => 'Batches', 'section' => 'Industry', 'route' => 'batches.index', 'active' => 'batches.*', 'permissions' => ['grocery.view'], 'feature' => 'industry_modules', 'module' => 'grocery'],
        ['label' => 'Restaurant', 'section' => 'Industry', 'route' => 'restaurant.index', 'active' => 'restaurant.*', 'permissions' => ['restaurant.view'], 'feature' => 'industry_modules', 'module' => 'restaurant'],
        ['label' => 'Variants', 'section' => 'Industry', 'route' => 'variants.index', 'active' => 'variants.*', 'permissions' => ['clothing.view'], 'feature' => 'industry_modules', 'module' => 'clothing'],
        ['label' => 'Service jobs', 'section' => 'Industry', 'route' => 'service.jobs.index', 'active' => 'service.*', 'permissions' => ['service.view'], 'feature' => 'industry_modules', 'module' => 'service'],
        ['label' => 'Repair jobs', 'section' => 'Industry', 'route' => 'repair.jobs.index', 'active' => 'repair.*', 'permissions' => ['repair.view'], 'feature' => 'industry_modules', 'module' => 'repair'],
        ['label' => 'Appointments', 'section' => 'Industry', 'route' => 'appointment.index', 'active' => 'appointment.*', 'permissions' => ['appointment.view'], 'feature' => 'industry_modules', 'module' => 'appointment'],
        ['label' => 'Rentals', 'section' => 'Industry', 'route' => 'rental.index', 'active' => 'rental.*', 'permissions' => ['rental.view'], 'feature' => 'industry_modules', 'module' => 'rental'],
        ['label' => 'Setup wizard', 'section' => 'People & Settings', 'route' => 'onboarding', 'active' => 'onboarding', 'permissions' => ['settings.manage'], 'owner_only' => true, 'feature' => 'core'],
    ],

    'pos' => [
        ['label' => 'POS / New Sale', 'section' => 'Other', 'route' => 'pos.index', 'active' => 'pos.index', 'permissions' => ['sales.create'], 'feature' => 'pos', 'icon' => 'M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z'],
        ['label' => 'Held Orders', 'section' => 'Other', 'route' => 'pos.held', 'active' => 'pos.held', 'permissions' => ['sales.hold'], 'feature' => 'pos', 'icon' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
        ['label' => 'Sales History', 'section' => 'Other', 'route' => 'pos.sales', 'active' => 'pos.sales', 'permissions' => ['sales.view'], 'feature' => 'core', 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2'],
        ['label' => 'Kitchen Orders', 'section' => 'Other', 'route' => 'restaurant.index', 'active' => 'restaurant.*', 'permissions' => ['restaurant.view'], 'feature' => 'industry_modules', 'module' => 'restaurant', 'icon' => 'M4 5h16v14H4zM8 9h8M8 13h8'],
        ['label' => 'Waiter Orders', 'section' => 'Other', 'route' => 'restaurant.waiter', 'active' => 'restaurant.waiter', 'permissions' => ['restaurant.orders.view'], 'feature' => 'industry_modules', 'module' => 'restaurant', 'icon' => 'M5 5h14v4H5zM5 13h14v6H5z'],
        ['label' => 'Kitchen Display', 'section' => 'Other', 'route' => 'restaurant.kitchen', 'active' => 'restaurant.kitchen', 'permissions' => ['restaurant.kitchen.view'], 'feature' => 'industry_modules', 'module' => 'restaurant', 'icon' => 'M4 4h16v16H4zM8 8h8M8 12h8M8 16h5'],
        ['label' => 'Receipt Reprint', 'section' => 'Other', 'route' => 'pos.sales', 'active' => 'sales.receipt', 'permissions' => ['sales.view'], 'feature' => 'pos', 'icon' => 'M6 2h12a1 1 0 011 1v18l-3-2-3 2-3-2-3 2V3a1 1 0 011-1zm2 5h8M8 11h8M8 15h5'],
        ['label' => 'Customers', 'section' => 'Customers & Finance', 'route' => 'customers.index', 'active' => 'customers.*', 'permissions' => ['customers.view'], 'feature' => 'core', 'icon' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z'],
        ['label' => 'My Cash Register', 'section' => 'Other', 'route' => 'cash.index', 'active' => 'cash.*', 'permissions' => ['sales.create', 'sales.view'], 'feature' => 'pos', 'icon' => 'M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z'],
    ],
];