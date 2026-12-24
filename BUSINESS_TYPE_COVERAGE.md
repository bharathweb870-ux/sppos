# Business Type Coverage Matrix

Source of truth: `database/seeders/BusinessTypeSeeder.php` (45 types), `database/seeders/PosTemplateSeeder.php` (15 templates), `config/industry_profiles.php` (24 profiles), `config/modules.php` (8 industry modules). Status reflects code inspection + test coverage in this audit.

Legend: PT = product types, F = profile features, Mod = auto-enabled industry modules, Tpl = default POS template.

| # | Business type | Slug | Tpl | Profile PT | Profile attributes / features | Mod | Status / gaps |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 1 | Restaurant | restaurant | restaurant-pos | standard, prepared_food, ingredient, raw_material | Menu category, Preparation time, Portion size; recipes, modifiers | restaurant | Implemented. Prepared Food added this audit (recipe link, stock-off default, ingredient deduction POS/kitchen). Tests: PreparedFoodProductTest, ShopType* |
| 2 | Cafe & Coffee Shop | cafe | cafe-pos | standard, ingredient, raw_material | Size, Temperature, Milk type, Sugar level; recipes, modifiers | restaurant | Implemented; no dedicated cafe test but restaurant/kitchen tests cover shared module. |
| 3 | Fast Food & Takeaway | fast-food-takeaway | fast-food-pos | standard, ingredient, raw_material, bundle | Meal type, Portion size, Spicy level; recipes, modifiers | restaurant | Implemented; bundle component validation tested (ProductCatalog). |
| 4 | Bakery & Cake Shop | bakery | food-production-pos | standard, manufactured, ingredient, raw_material | Flavour, Weight, Production/Expiry; recipes, batches, expiry, barcode | grocery | Implemented; batch FEFO + recipe tests cover. |
| 5 | Ice Cream & Juice Shop | ice-cream-juice-shop | food-production-pos | standard, manufactured, ingredient, raw_material | Same as food production | grocery | Implemented (shared food production + grocery). |
| 6 | Catering Business | catering-business | catering-pos | standard, service, bundle | Event date, Guest count, Menu package; recipes | none | Partial: recipes/POS work via core; no event booking module (GAP-03). |
| 7 | Food Truck | food-truck | fast-food-pos | standard, ingredient, raw_material, bundle | Fast food profile | restaurant | Implemented (shared fast food module). |
| 8 | Clothing & Fashion | clothing-store | variant-retail-pos | standard, variable | Brand, Size, Colour, Fabric, Style; variants, barcode | clothing | Implemented; variant stock/sale/merge tested. |
| 9 | Footwear & Shoes | footwear-shoes | variant-retail-pos | standard, variable | Brand, Shoe size, Colour, Model; variants, barcode | clothing | Implemented (shared clothing). |
| 10 | Bags & Accessories | bags-accessories | variant-retail-pos | standard, variable | Brand, Colour, Material, Size; variants, barcode | clothing | Implemented (shared clothing). |
| 11 | Cosmetics & Beauty Products | cosmetics-beauty-products | batch-retail-pos | standard, variable | Shade, Volume, Skin type, Expiry; batches, expiry, variants, barcode | grocery | Implemented; combined batch + variant modules. |
| 12 | General Retail | retail-store | barcode-retail-pos | standard, bundle | Brand, Barcode; barcode | none | Implemented core; tested in PreparedFood non-restaurant test + POS. |
| 13 | Gift & Novelty Shop | gift-novelty-shop | barcode-retail-pos | standard, bundle | Retail profile | none | Implemented core retail. |
| 14 | Toy Shop | toy-shop | barcode-retail-pos | standard, bundle | Retail profile | none | Implemented core retail. |
| 15 | Bookshop & Stationery | bookshop-stationery | barcode-retail-pos | standard, bundle | Retail profile | none | Implemented core retail. |
| 16 | Grocery Shop | grocery-store | batch-retail-pos | standard, raw_material, bundle | Brand, Weight, Volume, Packaging, Unit; batches, expiry, unit conversion, barcode | grocery | Implemented; FEFO tested (ShopTypeModuleAutoEnableTest). |
| 17 | Supermarket | supermarket | batch-retail-pos | standard, bundle, raw_material | Same + wholesale feature | grocery | Implemented; wholesale price + price lists tested. |
| 18 | Mini Market | mini-market | barcode-retail-pos | standard | Brand, Weight, Packaging; batches, expiry, barcode | grocery | Implemented. |
| 19 | Pharmacy | pharmacy | batch-retail-pos | standard, raw_material | Generic name, Strength, Dosage, Prescription, Controlled, Batch, Expiry; batches, expiry, barcode | grocery | Implemented; Rx/controlled attributes only, no dispensing workflow (not requested). |
| 20 | Pet Shop | pet-shop | batch-retail-pos | standard | Brand, Weight, Life stage; batches, expiry, barcode | grocery | Implemented. |
| 21 | Agricultural & Farming Supplies | agricultural-farming-supplies | batch-retail-pos | standard, raw_material | Grade, Weight, Pack size; batches, expiry, unit conversion | grocery | Implemented. |
| 22 | Jewellery & Gold Shop | jewellery-gold-shop | jewellery-pos | standard | Metal, Purity, Gross/Net/Stone weight, Making charge, Asset number; serials, barcode | none | Partial: serials + attributes stored; no purity/making-charge pricing calc (FUNC-05). |
| 23 | Optical Shop | optical-shop | service-pos | standard, service | Frame size, Lens type, Prescription, Colour; variants, barcode | service | Implemented via service module; no appointment auto (not in config). |
| 24 | Mobile Phone Shop | mobile-phone-shop | serial-device-pos | standard, variable, service | Brand, Model, Storage, RAM, Colour, IMEI, Serial, Warranty; serials, imei, warranty, variants | mobile_shop | Implemented; serial scan/sale + repair tested. |
| 25 | Computer & Laptop Shop | computer-electronics | serial-device-pos | standard, variable, service | Brand, Model, Processor, RAM, Storage, Specs, Serial, Warranty; serials, warranty, variants | mobile_shop | Implemented. |
| 26 | Electronics Shop | electronics-shop | serial-device-pos | same as computer | same | mobile_shop | Implemented. |
| 27 | Hardware & Building Materials | hardware-store | unit-hardware-pos | standard, raw_material | Grade, Dimensions, Length, Weight; unit conversion, warehouse | none | Implemented; unit conversion tested; no industry module. |
| 28 | Furniture & Home Appliances | furniture-home-appliances | serial-device-pos | standard, variable | Material, Dimensions, Colour, Model, Warranty; variants, warranty | mobile_shop | Implemented (serial/warranty + variants). |
| 29 | Automobile Spare Parts | automobile-spare-parts | barcode-retail-pos | standard | Part number, Vehicle make/model, Warranty; barcode | none | Implemented core + attributes. |
| 30 | Electrical Supplies | electrical-supplies | unit-hardware-pos | standard | Voltage, Wattage, Length, Specs; unit conversion, warehouse | none | Implemented core + unit conversion. |
| 31 | Wholesale Business | wholesale-business | wholesale-pos | standard, bundle | Pack size, MOQ, Price tier; wholesale, unit conversion, warehouse | none | Partial: wholesale pricing + price lists implemented; MOQ not enforced (FUNC-04). |
| 32 | Distribution & Supply | distribution-supply | wholesale-pos | same as wholesale | same | none | Partial (same as #31). |
| 33 | Import & Export Trading | import-export-trading | wholesale-pos | same as wholesale | same | none | Partial (same as #31). |
| 34 | General Trading | general-trading | general-pos | standard, bundle | Brand, Barcode; barcode | none | Implemented core retail/general. |
| 35 | Warehouse & Stock Distribution | warehouse-stock-distribution | wholesale-pos | same as wholesale | Warehouse, unit conversion, wholesale | none | Implemented warehouse transfers + core; MOQ gap shared. |
| 36 | Salon & Beauty | salon-beauty | service-pos | service | Service duration, Staff, Job status; non-stock | service, appointment | Implemented; appointment lifecycle tested this audit. |
| 37 | Spa & Wellness | spa-wellness | service-pos | service | same | service, appointment | Implemented; same shared modules. |
| 38 | Automobile Service & Garage | automobile-service-garage | service-pos | service | same | service, repair | Implemented; RepairJobLifecycle + ServiceJobLifecycle pass. |
| 39 | Laundry & Dry Cleaning | laundry-dry-cleaning | service-pos | service | same | service | Implemented; ServiceJobLifecycle covers service module. |
| 40 | Computer & Mobile Repair | computer-mobile-repair | service-pos | service | same | service, repair | Implemented; repair tests pass. |
| 41 | Printing & Copy Shop | printing-copy-shop | service-pos | service | same | service | Implemented. |
| 42 | Photography & Studio | photography-studio | service-pos | service | same | service, appointment | Implemented; shared appointment tested. |
| 43 | Equipment Rental | equipment-rental | rental-pos | rental, service | Asset number, Rate period, Deposit, Serial; rental, serials, warranty | rental | Implemented; rental lifecycle tested this audit; reminder/MOQ not relevant. |
| 44 | Cleaning Services | cleaning-services | service-pos | service | same | service | Implemented; cleaning job lifecycle test passes. |
| 45 | Professional Service Business | service-business | service-pos | service | same | service, appointment | Implemented; appointment auto-enable bug fixed this audit + tested. |

## Template coverage (15)
All 15 template keys referenced by the 45 business types exist in `PosTemplateSeeder`: restaurant-pos, cafe-pos, fast-food-pos, food-production-pos, catering-pos, variant-retail-pos, batch-retail-pos, barcode-retail-pos, serial-device-pos, jewellery-pos, unit-hardware-pos, wholesale-pos, general-pos, service-pos, rental-pos.

## Cross-cutting requirements per type
- **Inventory tracking**: all product-based types use common `StockService`/`StockBalance`; batch (grocery), variant (clothing), serial (mobile/jewellery/furniture), unit conversion (grocery/supermarket/agriculture/hardware/electrical/wholesale), recipes (restaurant/cafe/fast food/food production/catering). Service/rental types default non-stock.
- **Purchase & supplier**: core inventory/purchases feature for all plans with `inventory`/`purchases`; supplier, PO, receipt tested.
- **Sales & POS**: `pos` feature for all plans; `pos` template controls pickers/hints.
- **Reports**: `reports` feature on Starter/Professional; sales/inventory/purchase/finance/export + alerts.
- **Roles & permissions**: default role templates; owner full access; permission slugs verified all defined (146 slugs).
- **Settings**: currency/tax/invoice/receipt/stock/recipe timing/service charge via Business Settings.

## Coverage gaps (summary)
1. Appointment reminder sending not scheduled (FUNC-03).
2. Wholesale minimum order quantity not enforced (FUNC-04).
3. Jewellery making-charge/purity pricing rule not implemented (FUNC-05).
4. Catering has no event-booking module; core recipes/POS/notes only (GAP-03).
5. Appointment/Rental list views do not yet apply branch restrictions (SEC-06).
