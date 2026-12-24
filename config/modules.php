<?php

return [
    'modules' => [
        'restaurant' => [
            'label' => 'Restaurant',
            'description' => 'Table management, kitchen orders, modifiers and courses.',
            'permissions' => ['restaurant.view', 'restaurant.manage'],
            'business_types' => ['restaurant', 'cafe', 'fast-food-takeaway', 'food-truck'],
        ],
        'grocery' => [
            'label' => 'Grocery',
            'description' => 'Weight-based selling, batch and expiry tracking.',
            'permissions' => ['grocery.view', 'grocery.manage'],
            'business_types' => [
                'grocery-store', 'supermarket', 'mini-market', 'bakery', 'ice-cream-juice-shop',
                'pharmacy', 'cosmetics-beauty-products', 'pet-shop', 'agricultural-farming-supplies',
            ],
        ],
        'mobile_shop' => [
            'label' => 'Mobile / computer shop',
            'description' => 'IMEI and serial tracking, warranty and repairs.',
            'permissions' => ['mobile_shop.view', 'mobile_shop.manage'],
            'business_types' => ['mobile-phone-shop', 'computer-electronics', 'electronics-shop', 'furniture-home-appliances'],
        ],
        'clothing' => [
            'label' => 'Clothing',
            'description' => 'Size and color variants with per-variant stock.',
            'permissions' => ['clothing.view', 'clothing.manage'],
            'business_types' => ['clothing-store', 'footwear-shoes', 'bags-accessories'],
        ],
        'service' => [
            'label' => 'Service & Job Management',
            'description' => 'Service catalogue, bookings, job lifecycle, charges, invoicing.',
            'permissions' => ['service.view', 'service.manage'],
            'business_types' => [
                'service-business', 'cleaning-services', 'salon-beauty', 'spa-wellness',
                'optical-shop', 'laundry-dry-cleaning', 'printing-copy-shop',
                'photography-studio', 'computer-mobile-repair', 'automobile-service-garage',
            ],
        ],
        'repair' => [
            'label' => 'Repair & Job Management',
            'description' => 'Device/vehicle registration, repair workflow, parts, warranty.',
            'permissions' => ['repair.view', 'repair.manage'],
            'business_types' => ['computer-mobile-repair', 'automobile-service-garage'],
        ],
        'appointment' => [
            'label' => 'Appointment Management',
            'description' => 'Staff, availability, bookings, reminders.',
            'permissions' => ['appointment.view', 'appointment.manage'],
            'business_types' => ['salon-beauty', 'spa-wellness', 'photography-studio', 'service-business'],
        ],
        'rental' => [
            'label' => 'Rental Management',
            'description' => 'Rental assets, availability, checkout, returns.',
            'permissions' => ['rental.view', 'rental.manage'],
            'business_types' => ['equipment-rental'],
        ],
    ],
];
