<?php

namespace Database\Seeders;

use App\Models\BusinessCategory;
use App\Models\BusinessType;
use App\Models\PosTemplate;
use Illuminate\Database\Seeder;

class BusinessTypeSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            BusinessCategorySeeder::class,
            PosTemplateSeeder::class,
        ]);

        $categories = BusinessCategory::query()->pluck('id', 'slug');
        $templates = PosTemplate::query()->pluck('id', 'key');

        // Legacy slugs are kept for all 14 existing types so existing records stay linked.
        $types = [
            // Food & Beverage
            ['Restaurant', 'restaurant', 'food-beverage', 'restaurant-pos', 'Dine-in, takeaway, delivery and kitchen tickets'],
            ['Cafe & Coffee Shop', 'cafe', 'food-beverage', 'cafe-pos', 'Drinks, snacks and quick service'],
            ['Fast Food & Takeaway', 'fast-food-takeaway', 'food-beverage', 'fast-food-pos', 'Quick orders, combos, takeaway and delivery'],
            ['Bakery & Cake Shop', 'bakery', 'food-beverage', 'food-production-pos', 'Baked goods with batch and expiry tracking'],
            ['Ice Cream & Juice Shop', 'ice-cream-juice-shop', 'food-beverage', 'food-production-pos', 'Cups, flavours, toppings and quick counter checkout'],
            ['Catering Business', 'catering-business', 'food-beverage', 'catering-pos', 'Event bookings, menu packages and guest counts'],
            ['Food Truck', 'food-truck', 'food-beverage', 'fast-food-pos', 'Mobile counter checkout and daily sales'],

            // Retail & Fashion
            ['Clothing & Fashion', 'clothing-store', 'retail-fashion', 'variant-retail-pos', 'Fashion with size, colour and style variants'],
            ['Footwear & Shoes', 'footwear-shoes', 'retail-fashion', 'variant-retail-pos', 'Shoe size, colour and model variants'],
            ['Bags & Accessories', 'bags-accessories', 'retail-fashion', 'variant-retail-pos', 'Bags and accessories with brand and material details'],
            ['Cosmetics & Beauty Products', 'cosmetics-beauty-products', 'retail-fashion', 'batch-retail-pos', 'Beauty products with shade, batch and expiry'],
            ['General Retail', 'retail-store', 'retail-fashion', 'barcode-retail-pos', 'General retail shop'],
            ['Gift & Novelty Shop', 'gift-novelty-shop', 'retail-fashion', 'barcode-retail-pos', 'Gifts, novelties and seasonal items'],
            ['Toy Shop', 'toy-shop', 'retail-fashion', 'barcode-retail-pos', 'Toys with age, brand and model details'],
            ['Bookshop & Stationery', 'bookshop-stationery', 'retail-fashion', 'barcode-retail-pos', 'Books, stationery and school packages'],

            // Grocery & Specialized Retail
            ['Grocery Shop', 'grocery-store', 'grocery-specialized-retail', 'batch-retail-pos', 'Groceries, fresh food and household goods'],
            ['Supermarket', 'supermarket', 'grocery-specialized-retail', 'batch-retail-pos', 'High-volume retail with many product lines'],
            ['Mini Market', 'mini-market', 'grocery-specialized-retail', 'barcode-retail-pos', 'Quick checkout mini market'],
            ['Pharmacy', 'pharmacy', 'grocery-specialized-retail', 'batch-retail-pos', 'Medicines with batch and expiry control'],
            ['Pet Shop', 'pet-shop', 'grocery-specialized-retail', 'batch-retail-pos', 'Pet food, accessories and grooming'],
            ['Agricultural & Farming Supplies', 'agricultural-farming-supplies', 'grocery-specialized-retail', 'batch-retail-pos', 'Farming supplies by unit, weight and batch'],
            ['Jewellery & Gold Shop', 'jewellery-gold-shop', 'grocery-specialized-retail', 'jewellery-pos', 'Metal, purity, weight and item-level pricing'],
            ['Optical Shop', 'optical-shop', 'grocery-specialized-retail', 'service-pos', 'Frames, lenses and prescription orders'],

            // Electronics & Hardware
            ['Mobile Phone Shop', 'mobile-phone-shop', 'electronics-hardware', 'serial-device-pos', 'Phones, accessories, IMEI and warranty tracking'],
            ['Computer & Laptop Shop', 'computer-electronics', 'electronics-hardware', 'serial-device-pos', 'Computers, electronics and repair services'],
            ['Electronics Shop', 'electronics-shop', 'electronics-hardware', 'serial-device-pos', 'Electronics, serials, warranty and repairs'],
            ['Hardware & Building Materials', 'hardware-store', 'electronics-hardware', 'unit-hardware-pos', 'Tools, building materials and supplies'],
            ['Furniture & Home Appliances', 'furniture-home-appliances', 'electronics-hardware', 'serial-device-pos', 'Furniture and appliances with delivery and warranty'],
            ['Automobile Spare Parts', 'automobile-spare-parts', 'electronics-hardware', 'barcode-retail-pos', 'Spare parts with part number and vehicle fitment'],
            ['Electrical Supplies', 'electrical-supplies', 'electronics-hardware', 'unit-hardware-pos', 'Electrical items with specifications and units'],

            // Wholesale & Distribution
            ['Wholesale Business', 'wholesale-business', 'wholesale-distribution', 'wholesale-pos', 'Bulk sales to other businesses'],
            ['Distribution & Supply', 'distribution-supply', 'wholesale-distribution', 'wholesale-pos', 'Distribution, dispatch and customer accounts'],
            ['Import & Export Trading', 'import-export-trading', 'wholesale-distribution', 'wholesale-pos', 'Trading with foreign suppliers and multi-currency records'],
            ['General Trading', 'general-trading', 'wholesale-distribution', 'general-pos', 'Mixed trading business'],
            ['Warehouse & Stock Distribution', 'warehouse-stock-distribution', 'wholesale-distribution', 'wholesale-pos', 'Warehouse stock, transfers, receiving and dispatch'],

            // Service Businesses
            ['Salon & Beauty', 'salon-beauty', 'service-businesses', 'service-pos', 'Services, staff, appointments and commissions'],
            ['Spa & Wellness', 'spa-wellness', 'service-businesses', 'service-pos', 'Packages, appointments, memberships and services'],
            ['Automobile Service & Garage', 'automobile-service-garage', 'service-businesses', 'service-pos', 'Vehicle jobs, labour charges, parts and service history'],
            ['Laundry & Dry Cleaning', 'laundry-dry-cleaning', 'service-businesses', 'service-pos', 'Garments, weight pricing, job status and collection'],
            ['Computer & Mobile Repair', 'computer-mobile-repair', 'service-businesses', 'service-pos', 'Device repairs, estimates, parts, labour and warranty'],
            ['Printing & Copy Shop', 'printing-copy-shop', 'service-businesses', 'service-pos', 'Print jobs, paper size, copies, binding and lamination'],
            ['Photography & Studio', 'photography-studio', 'service-businesses', 'service-pos', 'Packages, bookings, photographers and delivery'],
            ['Equipment Rental', 'equipment-rental', 'service-businesses', 'rental-pos', 'Rental assets, availability, deposits and late fees'],
            ['Cleaning Services', 'cleaning-services', 'service-businesses', 'service-pos', 'Service catalog, schedules, staff and job status'],
            ['Professional Service Business', 'service-business', 'service-businesses', 'service-pos', 'Services, bookings and invoices'],
        ];

        foreach ($types as [$name, $slug, $categorySlug, $templateKey, $description]) {
            BusinessType::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'description' => $description,
                    'business_category_id' => $categories[$categorySlug] ?? null,
                    'pos_template_id' => $templates[$templateKey] ?? null,
                    'is_active' => true,
                ]
            );
        }
    }
}
