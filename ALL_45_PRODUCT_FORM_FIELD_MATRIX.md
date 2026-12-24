# All 45 Product Form Field Matrix

## Standard
- Basic view: product name (business-specific label), category, selling price, image, description.
- Advanced view (collapsible "Advanced Options – View more"): SKU, brand, supplier, product type, business type, barcode (if feature), warranty (if feature), cost/wholesale/min-selling/tax, discount/tax flags, stock thresholds, active/track stock, units and conversions (if feature), attributes, recipe (if feature), bundles (if applicable).
- Hidden by feature flag: barcode (unless `barcode`), warranty (unless `warranty`), wholesale (unless `wholesale`), unit conversions (unless `unit_conversion`), recipe (unless `recipes` or prepared food type).
- Validation: name and selling_price required; all others nullable; min_selling_price <= selling_price; wholesale_price <= selling_price; hidden fields not required.
- Related modules: per business type via `config/modules.php` (core, pos, inventory, purchases, reports, finance, industry_modules).

## Matrix (business type → profile → basic label → advanced highlights)

| # | Business type (slug) | Profile | Basic label | Advanced highlights | Product types | Related modules |
|---|---|---|---|---|---|---|
| 1 | restaurant | restaurant | Food / item name | SKU, barcode*, cost, tax, recipes, modifiers, modifiers, dine-in/takeaway | standard, prepared_food, ingredient, raw_material | pos, inventory, restaurant |
| 2 | cafe | cafe | Food / item name | Size, milk options, add-ons, recipes | standard, ingredient, raw_material | pos, inventory |
| 3 | bakery | food_production | Food / item name | Ingredients, recipe, batch, expiry, preorder | standard, manufactured, ingredient, raw_material | pos, inventory, manufacturing |
| 4 | fast-food-takeaway | fast_food | Food / item name | Sizes, extras, combos, modifiers, recipes | standard, ingredient, raw_material, bundle | pos, inventory |
| 5 | ice-cream-juice-shop | food_production | Food / item name | Flavour, size, toppings, add-ons, recipe | standard, manufactured, ingredient, raw_material | pos, inventory |
| 6 | catering-business | catering | Package name | Guest count, menu options, event duration, advance payment, quotation | standard, service, bundle | pos, inventory |
| 7 | food-truck | fast_food | Food / item name | Sizes, modifiers, combos, ingredients | standard, ingredient, raw_material, bundle | pos, inventory |
| 8 | grocery-store | grocery | Product name | Brand, cost, supplier, batch, expiry, unit conversions, weighing | standard, raw_material, bundle | pos, inventory, purchases |
| 9 | supermarket | supermarket | Product name | Brand, variants, units, batches, expiry, supplier, bulk pricing | standard, bundle, raw_material | pos, inventory, purchases |
| 10 | clothing-store | fashion | Product name | Size, colour, brand, variants, barcode, fabric, style | standard, variable | pos, inventory |
| 11 | footwear-shoes | footwear | Product name | Shoe size, colour, brand, style, variants, barcode | standard, variable | pos, inventory |
| 12 | bags-accessories | bag_accessories | Product name | Brand, model, colour, material, barcode, variants | standard, variable | pos, inventory |
| 13 | cosmetics-beauty-products | cosmetics | Product name | Brand, shade, skin type, batch, expiry, size, barcode | standard, variable | pos, inventory |
| 14 | gift-novelty-shop | retail | Product name | Gift wrapping, customization, material, barcode, variants | standard, bundle | pos, inventory |
| 15 | toy-shop | retail | Product name | Brand, age group, model, barcode, safety details | standard, bundle | pos, inventory |
| 16 | bookshop-stationery | retail | Product name | ISBN, author, publisher, edition, stationery unit, barcode | standard, bundle | pos, inventory |
| 17 | mini-market | mini_market | Product name | Brand, expiry, batch, weighing, stock alerts | standard | pos, inventory |
| 18 | pet-shop | pet_shop | Product name | Pet type, brand, weight, unit, batch, expiry | standard | pos, inventory |
| 19 | mobile-phone-shop | mobile | Product name | Storage, RAM, colour, IMEI, serial number, warranty | standard, variable, service | pos, inventory, serials |
| 20 | computer-electronics | computer | Product name | Processor, RAM, storage, specifications, serial number, warranty | standard, variable, service | pos, inventory |
| 21 | electronics-shop | computer | Product name | Specifications, serial number, warranty, accessories | standard, variable, service | pos, inventory |
| 22 | hardware-store | hardware | Product name | Dimensions, measurement, unit conversions, bulk pricing, supplier | standard, raw_material | pos, inventory |
| 23 | pharmacy | pharmacy | Product name | Generic name, strength, dosage form, batch, expiry, manufacturer, prescription | standard, raw_material | pos, inventory, purchases |
| 24 | jewellery-gold-shop | jewellery | Product name | Metal type, purity, weights, making charge, wastage, gold rate, valuation | standard | pos, inventory |
| 25 | optical-shop | optical | Product name | Frame type, lens type, prescription details, measurements | standard, service | pos, inventory |
| 26 | furniture-home-appliances | furniture | Product name | Dimensions, colour, material, serial number, warranty, delivery/installation | standard, variable | pos, inventory |
| 27 | automobile-spare-parts | automobile_parts | Part name | Compatible vehicle make/model/year, OEM number, alternatives | standard | pos, inventory |
| 28 | electrical-supplies | electrical | Product name | Voltage, wattage, cable length, dimensions, unit conversion, bulk pricing | standard | pos, inventory |
| 29 | wholesale-business | wholesale | Product name | MOQ, wholesale price, quantity tiers, customer-specific pricing, bulk units | standard, bundle | pos, inventory, purchases |
| 30 | distribution-supply | wholesale | Product name | Distributor price, bulk pricing, warehouse, dispatch, supplier/stock transfer | standard, bundle | pos, inventory, purchases, warehouse |
| 31 | import-export-trading | wholesale | Product name | Currency, import cost, shipping, customs, landed cost, supplier country, HS code | standard, bundle | pos, inventory, purchases |
| 32 | warehouse-stock-distribution | wholesale | Item name | Warehouse location, bin, batch, picking, packing, dispatch, transfers | standard, bundle | pos, inventory, warehouse |
| 33 | general-trading | retail | Product name | Barcode, brand, supplier, cost, stock, units and variants | standard, bundle | pos, inventory |
| 34 | retail-store | retail | Product name | Barcode, brand, variants, supplier, cost, stock alerts | standard, bundle | pos, inventory |
| 35 | service-business | service | Service name | Duration, staff, commission, materials, appointment/scheduling | service | pos, service_jobs |
| 36 | salon-beauty | service | Service name | Staff, commission, packages, add-ons, appointment settings | service | pos, service_jobs |
| 37 | spa-wellness | service | Service name | Therapist, treatment package, room, appointment, commission | service | pos, service_jobs |
| 38 | automobile-service-garage | service | Service name | Vehicle compatibility, labour duration, spare parts, mechanic, warranty, job card | service | pos, service_jobs, repairs |
| 39 | laundry-dry-cleaning | service | Service name | Garment type, weight pricing, turnaround time, pickup/delivery | service | pos, service_jobs |
| 40 | computer-mobile-repair | service | Service name | Device type, diagnosis, labour, spare parts, warranty, repair duration | service | pos, service_jobs, repairs |
| 41 | printing-copy-shop | service | Service name | Paper size, colour/B&W, copies, finishing, material, job specifications | service | pos, service_jobs |
| 42 | photography-studio | service | Package name | Session duration, photographer, event date, deliverables, advance payment | service | pos, service_jobs |
| 43 | equipment-rental | rental | Equipment name | Rental period, deposit, availability, serial number, condition, return charges | rental, service | pos, rental |
| 44 | cleaning-services | service | Service name | Property type, area/size, team, duration, schedule, travel charges | service | pos, service_jobs |
| 45 | agricultural-farming-supplies | agriculture | Product name | Product type, crop compatibility, batch, expiry, manufacturer, unit conversion | standard, raw_material | pos, inventory |

## Notes
- Barcode/warranty/wholesale/unit-conversion fields are rendered only when the profile feature flag is true.
- Recipe section is rendered only when `features.recipes` is true or the selected product type is `prepared_food`.
- Bundle section is rendered only when the profile default product type is `bundle` or the selected product type is `bundle`.
- Advanced section is collapsed by default (`<details>`), keeping the basic view clean.
- All advanced fields remain editable for existing products (old values preserved).
