<?php

/*
|--------------------------------------------------------------------------
| Permission catalog
|--------------------------------------------------------------------------
| Every permission belongs to a module. Slugs are stored in the permissions
| table and checked by TenantContext::hasPermission() and Gate.
*/

return [
    'modules' => [
        'products' => [
            'label' => 'Products',
            'permissions' => [
                'view' => 'View products',
                'create' => 'Create products',
                'edit' => 'Edit products',
                'delete' => 'Delete products',
                'export' => 'Export products',
                'override_price' => 'Override minimum selling price',
            ],
        ],
        'inventory' => [
            'label' => 'Inventory',
            'permissions' => [
                'view' => 'View inventory',
                'adjust' => 'Adjust stock',
                'transfer' => 'Transfer stock',
                'approve' => 'Approve stock transfers',
                'export' => 'Export inventory',
            ],
        ],
        'sales' => [
            'label' => 'Sales',
            'permissions' => [
                'view' => 'View sales',
                'create' => 'Create sales',
                'hold' => 'Hold and resume sales',
                'discount' => 'Apply discounts',
                'refund' => 'Refund and return sales',
                'approve' => 'Approve sales corrections',
                'export' => 'Export sales',
            ],
        ],
        'customers' => [
            'label' => 'Customers',
            'permissions' => [
                'view' => 'View customers',
                'create' => 'Create customers',
                'edit' => 'Edit customers',
                'delete' => 'Delete customers',
                'export' => 'Export customers',
            ],
        ],
        'suppliers' => [
            'label' => 'Suppliers',
            'permissions' => [
                'view' => 'View suppliers',
                'create' => 'Create suppliers',
                'edit' => 'Edit suppliers',
                'delete' => 'Delete suppliers',
                'export' => 'Export suppliers',
            ],
        ],
        'purchases' => [
            'label' => 'Purchases',
            'permissions' => [
                'view' => 'View purchases',
                'create' => 'Create purchases',
                'edit' => 'Edit purchases',
                'delete' => 'Delete purchases',
                'approve' => 'Approve purchases',
                'export' => 'Export purchases',
            ],
        ],
        'finance' => [
            'label' => 'Finance',
            'permissions' => [
                'view' => 'View finance',
                'create' => 'Record finance entries',
                'edit' => 'Edit finance entries',
                'approve' => 'Approve finance entries',
                'export' => 'Export finance data',
            ],
        ],
        'reports' => [
            'label' => 'Reports',
            'permissions' => [
                'view' => 'View reports',
                'export' => 'Export reports',
            ],
        ],
        'employees' => [
            'label' => 'Employees',
            'permissions' => [
                'view' => 'View employees',
                'create' => 'Invite employees',
                'edit' => 'Edit employees',
                'delete' => 'Deactivate employees',
            ],
        ],
        'branches' => [
            'label' => 'Branches',
            'permissions' => [
                'view' => 'View branches',
                'create' => 'Create branches',
                'edit' => 'Edit branches',
                'delete' => 'Delete branches',
            ],
        ],
        'roles' => [
            'label' => 'Roles & Permissions',
            'permissions' => [
                'view' => 'View roles',
                'create' => 'Create roles',
                'edit' => 'Edit roles',
                'delete' => 'Delete roles',
                'assign' => 'Assign roles',
            ],
        ],
        'settings' => [
            'label' => 'Settings',
            'permissions' => [
                'view' => 'View settings',
                'manage' => 'Manage settings',
            ],
        ],
        'modules' => [
            'label' => 'Industry modules',
            'permissions' => [
                'view' => 'View modules',
                'manage' => 'Manage modules',
            ],
        ],
        'mobile_shop' => [
            'label' => 'Mobile / computer shop',
            'permissions' => [
                'view' => 'View serials',
                'manage' => 'Manage serials',
            ],
        ],
        'grocery' => [
            'label' => 'Grocery',
            'permissions' => [
                'view' => 'View batches',
                'manage' => 'Manage batches',
            ],
        ],
        'restaurant' => [
            'label' => 'Restaurant',
            'permissions' => [
                'view' => 'View restaurant',
                'manage' => 'Manage restaurant',
                'tables.view' => 'View tables',
                'tables.manage' => 'Manage tables',
                'orders.view' => 'View restaurant orders',
                'orders.create' => 'Create restaurant orders',
                'orders.edit' => 'Edit restaurant orders',
                'orders.cancel' => 'Cancel restaurant orders',
                'orders.send' => 'Send restaurant orders to kitchen',
                'orders.bill' => 'Generate and settle restaurant bills',
                'orders.transfer' => 'Transfer restaurant orders between tables',
                'orders.merge' => 'Merge restaurant orders',
                'waiters.view' => 'View waiters',
                'waiters.manage' => 'Assign and reassign waiters',
                'kitchen.view' => 'View kitchen display',
                'kitchen.manage' => 'Manage kitchen tickets',
                'modifiers.view' => 'View modifiers',
                'modifiers.manage' => 'Manage modifiers',
                'reports.view' => 'View restaurant reports',
            ],
        ],
        'clothing' => [
            'label' => 'Clothing',
            'permissions' => [
                'view' => 'View variants',
                'manage' => 'Manage variants',
            ],
        ],
        'service' => [
            'label' => 'Service & Job Management',
            'permissions' => [
                'view' => 'View services and jobs',
                'manage' => 'Manage services and jobs',
                'catalogue.view' => 'View service catalogue',
                'catalogue.manage' => 'Manage service catalogue',
                'jobs.view' => 'View service jobs',
                'jobs.create' => 'Create service jobs',
                'jobs.edit' => 'Edit service jobs',
                'jobs.assign' => 'Assign service jobs',
                'jobs.transition' => 'Transition service job status',
                'jobs.cancel' => 'Cancel service jobs',
                'charges.manage' => 'Manage service charges',
                'payments.record' => 'Record service payments',
            ],
        ],
        'repair' => [
            'label' => 'Repair & Job Management',
            'permissions' => [
                'view' => 'View repairs',
                'manage' => 'Manage repairs',
                'devices.view' => 'View devices',
                'devices.create' => 'Register devices',
                'devices.edit' => 'Edit devices',
                'jobs.view' => 'View repair jobs',
                'jobs.create' => 'Create repair jobs',
                'jobs.edit' => 'Edit repair jobs',
                'jobs.assign' => 'Assign repair jobs',
                'jobs.transition' => 'Transition repair job status',
                'jobs.approve' => 'Approve repair estimates',
                'jobs.deliver' => 'Deliver repaired devices',
                'charges.manage' => 'Manage repair charges',
                'payments.record' => 'Record repair payments',
                'warranty.manage' => 'Manage warranty claims',
                'vehicles.view' => 'View vehicles',
                'vehicles.manage' => 'Manage vehicles',
            ],
        ],
        'appointment' => [
            'label' => 'Appointment Management',
            'permissions' => [
                'view' => 'View appointments',
                'manage' => 'Manage appointments',
                'services.view' => 'View appointment services',
                'services.manage' => 'Manage appointment services',
                'staff.view' => 'View appointment staff',
                'staff.manage' => 'Manage appointment staff',
                'book' => 'Book appointments',
                'reschedule' => 'Reschedule appointments',
                'cancel' => 'Cancel appointments',
                'payments.record' => 'Record appointment payments',
            ],
        ],
        'rental' => [
            'label' => 'Rental Management',
            'permissions' => [
                'view' => 'View rentals',
                'manage' => 'Manage rentals',
                'assets.view' => 'View rental assets',
                'assets.manage' => 'Manage rental assets',
                'book' => 'Create rental bookings',
                'checkout' => 'Checkout rental assets',
                'return' => 'Process rental returns',
                'cancel' => 'Cancel rental bookings',
            ],
        ],
        'brands' => [
            'label' => 'Brands',
            'permissions' => [
                'view' => 'View brands',
                'create' => 'Create brands',
                'edit' => 'Edit brands',
                'delete' => 'Delete brands',
            ],
        ],
        'attributes' => [
            'label' => 'Product attributes',
            'permissions' => [
                'view' => 'View attributes',
                'manage' => 'Manage attributes',
            ],
        ],
        'units' => [
            'label' => 'Units',
            'permissions' => [
                'view' => 'View units',
                'manage' => 'Manage units',
            ],
        ],
        'price_lists' => [
            'label' => 'Price lists',
            'permissions' => [
                'view' => 'View price lists',
                'manage' => 'Manage price lists',
            ],
        ],
        'warehouses' => [
            'label' => 'Warehouses',
            'permissions' => [
                'view' => 'View warehouses',
                'create' => 'Create warehouses',
                'edit' => 'Edit warehouses',
                'delete' => 'Delete warehouses',
            ],
        ],
        'recipes' => [
            'label' => 'Recipes',
            'permissions' => [
                'view' => 'View recipes',
                'manage' => 'Manage recipes',
            ],
        ],
    ],
];
