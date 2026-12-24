<?php

namespace Database\Seeders;

use App\Models\BusinessCategory;
use Illuminate\Database\Seeder;

class BusinessCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'Food & Beverage', 'slug' => 'food-beverage', 'description' => 'Restaurants, cafes, bakeries, catering and food outlets.', 'sort_order' => 1],
            ['name' => 'Retail & Fashion', 'slug' => 'retail-fashion', 'description' => 'Fashion, footwear, accessories, cosmetics and general retail.', 'sort_order' => 2],
            ['name' => 'Grocery & Specialized Retail', 'slug' => 'grocery-specialized-retail', 'description' => 'Grocery, pharmacy, pet, agriculture, jewellery and optical shops.', 'sort_order' => 3],
            ['name' => 'Electronics & Hardware', 'slug' => 'electronics-hardware', 'description' => 'Mobile, computer, electronics, hardware, furniture and spare parts.', 'sort_order' => 4],
            ['name' => 'Wholesale & Distribution', 'slug' => 'wholesale-distribution', 'description' => 'Wholesale, distribution, import/export and warehouse operations.', 'sort_order' => 5],
            ['name' => 'Service Businesses', 'slug' => 'service-businesses', 'description' => 'Salon, spa, garage, laundry, repair, rental and professional services.', 'sort_order' => 6],
        ];

        foreach ($categories as $category) {
            BusinessCategory::query()->updateOrCreate(
                ['slug' => $category['slug']],
                [
                    'name' => $category['name'],
                    'description' => $category['description'],
                    'sort_order' => $category['sort_order'],
                    'is_active' => true,
                ]
            );
        }
    }
}
