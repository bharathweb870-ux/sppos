<?php

/*
|--------------------------------------------------------------------------
| Default role templates
|--------------------------------------------------------------------------
| Each new business gets these roles. The owner role has every permission.
| Slugs follow "module.action" from config/permissions.php.
| "interface" selects the workspace: "admin" (Admin Management) or "pos"
| (Cashier POS interface).
*/

return [
    'templates' => [
        'owner' => [
            'name' => 'Business Owner',
            'description' => 'Full access to the business workspace.',
            'interface' => 'admin',
            'permissions' => ['*'],
        ],
        'branch_manager' => [
            'name' => 'Branch Manager',
            'description' => 'Runs daily operations for a branch.',
            'interface' => 'admin',
            'permissions' => [
                'products.view', 'products.create', 'products.edit', 'products.export',
                'inventory.view', 'inventory.adjust', 'inventory.transfer', 'inventory.approve', 'inventory.export',
                'brands.view', 'brands.create', 'brands.edit',
                'attributes.view', 'attributes.manage',
                'units.view', 'units.manage',
                'price_lists.view', 'price_lists.manage',
                'warehouses.view', 'warehouses.create', 'warehouses.edit',
                'recipes.view', 'recipes.manage',
                'sales.view', 'sales.create', 'sales.hold', 'sales.discount', 'sales.refund', 'sales.export',
                'customers.view', 'customers.create', 'customers.edit', 'customers.export',
                'suppliers.view', 'suppliers.create', 'suppliers.edit',
                'purchases.view', 'purchases.create', 'purchases.edit', 'purchases.approve', 'purchases.export',
                'finance.view', 'finance.create', 'finance.export',
                'reports.view', 'reports.export',
                'employees.view', 'employees.create', 'employees.edit',
                'branches.view', 'branches.edit',
                'roles.view',
                'settings.view',
            ],
        ],
        'supervisor' => [
            'name' => 'Supervisor',
            'description' => 'Supervises sales and stock in a branch.',
            'interface' => 'admin',
            'permissions' => [
                'products.view', 'products.create', 'products.edit',
                'inventory.view', 'inventory.adjust', 'inventory.transfer', 'inventory.export',
                'sales.view', 'sales.create', 'sales.hold', 'sales.discount', 'sales.refund',
                'customers.view', 'customers.create', 'customers.edit',
                'purchases.view', 'purchases.create',
                'reports.view',
                'employees.view',
            ],
        ],
        'cashier' => [
            'name' => 'Cashier',
            'description' => 'Sells at the point of sale.',
            'interface' => 'pos',
            'permissions' => [
                'sales.view', 'sales.create', 'sales.hold', 'sales.discount',
                'customers.view',
                'restaurant.view', 'restaurant.manage',
                'restaurant.tables.view', 'restaurant.orders.view', 'restaurant.orders.create', 'restaurant.orders.send',
                'restaurant.orders.bill', 'restaurant.kitchen.view', 'restaurant.modifiers.view',
            ],
        ],
        'pos_staff' => [
            'name' => 'POS Staff',
            'description' => 'Works at the point of sale.',
            'interface' => 'pos',
            'permissions' => [
                'sales.view', 'sales.create', 'sales.hold', 'sales.discount',
                'customers.view',
                'restaurant.view', 'restaurant.manage',
                'restaurant.tables.view', 'restaurant.orders.view', 'restaurant.orders.create', 'restaurant.orders.send',
                'restaurant.orders.bill', 'restaurant.kitchen.view', 'restaurant.modifiers.view',
            ],
        ],
        'waiter' => [
            'name' => 'Waiter',
            'description' => 'Takes and manages restaurant orders.',
            'interface' => 'pos',
            'permissions' => [
                'sales.view', 'customers.view',
                'restaurant.view', 'restaurant.manage',
                'restaurant.tables.view', 'restaurant.orders.view', 'restaurant.orders.create', 'restaurant.orders.edit',
                'restaurant.orders.send', 'restaurant.orders.bill', 'restaurant.orders.transfer', 'restaurant.orders.merge',
                'restaurant.waiters.view', 'restaurant.modifiers.view',
            ],
        ],
        'kitchen_staff' => [
            'name' => 'Kitchen Staff',
            'description' => 'Views and updates kitchen tickets.',
            'interface' => 'pos',
            'permissions' => [
                'restaurant.view', 'restaurant.manage',
                'restaurant.tables.view', 'restaurant.orders.view', 'restaurant.kitchen.view', 'restaurant.kitchen.manage',
                'restaurant.modifiers.view',
            ],
        ],
        'inventory_manager' => [
            'name' => 'Inventory Manager',
            'description' => 'Manages products, stock and stock counts.',
            'interface' => 'admin',
            'permissions' => [
                'products.view', 'products.create', 'products.edit', 'products.delete', 'products.export',
                'inventory.view', 'inventory.adjust', 'inventory.transfer', 'inventory.approve', 'inventory.export',
                'brands.view', 'brands.create', 'brands.edit', 'brands.delete',
                'attributes.view', 'attributes.manage',
                'units.view', 'units.manage',
                'price_lists.view', 'price_lists.manage',
                'warehouses.view', 'warehouses.create', 'warehouses.edit', 'warehouses.delete',
                'recipes.view', 'recipes.manage',
                'mobile_shop.view', 'mobile_shop.manage',
                'grocery.view', 'grocery.manage',
                'clothing.view', 'clothing.manage',
                'purchases.view',
                'suppliers.view',
                'reports.view', 'reports.export',
            ],
        ],
        'purchasing_manager' => [
            'name' => 'Purchasing Manager',
            'description' => 'Manages suppliers and purchase orders.',
            'interface' => 'admin',
            'permissions' => [
                'products.view',
                'inventory.view',
                'suppliers.view', 'suppliers.create', 'suppliers.edit', 'suppliers.delete', 'suppliers.export',
                'purchases.view', 'purchases.create', 'purchases.edit', 'purchases.delete', 'purchases.approve', 'purchases.export',
                'reports.view',
            ],
        ],
        'accountant' => [
            'name' => 'Accountant',
            'description' => 'Manages finance, payments and reports.',
            'interface' => 'admin',
            'permissions' => [
                'finance.view', 'finance.create', 'finance.edit', 'finance.approve', 'finance.export',
                'reports.view', 'reports.export',
                'sales.view', 'sales.export',
                'purchases.view', 'purchases.export',
                'customers.view', 'customers.export',
                'suppliers.view', 'suppliers.export',
                'products.view',
                'settings.view',
            ],
        ],
        'employee' => [
            'name' => 'Employee',
            'description' => 'Basic staff access.',
            'interface' => 'admin',
            'permissions' => [
                'products.view',
                'inventory.view',
                'sales.view', 'sales.create',
                'customers.view',
            ],
        ],
    ],
];
