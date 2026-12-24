# SPPOS Phase 1 Audit

Date: 2026-12-23
Scope: Existing multi-tenant SaaS POS before the multi-industry expansion.
Status: Audit only. No application code was changed in Phase 1.

## 1. Current System Summary

- Framework: Laravel 12, PHP 8.2.
- Database: MySQL with tenant-scoped tables and composite foreign keys.
- Frontend: Blade, Tailwind CSS, Vite. Existing branding and layout are preserved.
- Shared checkout engine: `App\Services\CheckoutService`.
- Shared stock engine: `App\Services\StockService`.
- Tenant context: `App\Tenancy\TenantContext`.
- Middleware: `tenant`, `subscription`, `feature`, interface separation, platform admin.
- Route list currently has 218 lines.
- Last full automated test result before Phase 1: 220 tests passed, 2524 assertions.
- Frontend build last passed.

## 2. Existing Business Types

The database currently has 14 business types.

| ID | Current name | Current slug | Proposed category | Proposed master type |
|---:|---|---|---|---|
| 1 | Grocery Store | grocery-store | Grocery & Specialized Retail | Grocery Shop |
| 2 | Supermarket | supermarket | Grocery & Specialized Retail | Supermarket |
| 3 | Mobile Phone Shop | mobile-phone-shop | Electronics & Hardware | Mobile Phone Shop |
| 4 | Computer & Electronics | computer-electronics | Electronics & Hardware | Computer & Laptop Shop |
| 5 | Clothing Store | clothing-store | Retail & Fashion | Clothing & Fashion |
| 6 | Restaurant | restaurant | Food & Beverage | Restaurant |
| 7 | Cafe | cafe | Food & Beverage | Cafe & Coffee Shop |
| 8 | Bakery | bakery | Food & Beverage | Bakery & Cake Shop |
| 9 | Hardware Store | hardware-store | Electronics & Hardware | Hardware & Building Materials |
| 10 | Pharmacy | pharmacy | Grocery & Specialized Retail | Pharmacy |
| 11 | Wholesale Business | wholesale-business | Wholesale & Distribution | Wholesale Business |
| 12 | Retail Store | retail-store | Retail & Fashion | General Retail |
| 13 | General Trading | general-trading | Wholesale & Distribution | General Trading |
| 14 | Service Business | service-business | Service Businesses | Professional Service Business |

Legacy IDs and slugs must be preserved. Existing records point to these rows. New labels can be applied without changing IDs or slugs, or legacy aliases can be kept.

## 3. Missing Business Types

The requested master list has 45 types. The current database has 14. The following 31 types are missing.

### Food & Beverage
- Fast Food & Takeaway
- Ice Cream & Juice Shop
- Catering Business
- Food Truck

### Retail & Fashion
- Footwear & Shoes
- Bags & Accessories
- Cosmetics & Beauty Products
- Gift & Novelty Shop
- Toy Shop
- Bookshop & Stationery

### Grocery & Specialized Retail
- Mini Market
- Pet Shop
- Agricultural & Farming Supplies
- Jewellery & Gold Shop
- Optical Shop

### Electronics & Hardware
- Electronics Shop
- Furniture & Home Appliances
- Automobile Spare Parts
- Electrical Supplies

### Wholesale & Distribution
- Distribution & Supply
- Import & Export Trading
- Warehouse & Stock Distribution

### Service Businesses
- Salon & Beauty
- Spa & Wellness
- Automobile Service & Garage
- Laundry & Dry Cleaning
- Computer & Mobile Repair
- Printing & Copy Shop
- Photography & Studio
- Equipment Rental
- Cleaning Services

## 4. Current Architecture Findings

### 4.1 Business categories
- No `business_categories` table exists.
- `business_types` has only: `id`, `name`, `slug`, `description`, `is_active`, timestamps.
- No category relation, POS template assignment, default module list, default product attributes, or default units.

### 4.2 POS templates
- No POS template table, model, registry, resolver, or configuration exists.
- There is one shared POS screen: `resources/views/tenant/pos/index.blade.php`.
- Industry behavior is added through modules and conditional fields inside the shared POS and checkout.
- Implemented module-specific POS behavior:
  - Restaurant: table and order type on payment, kitchen order creation, KOT print page.
  - Grocery: batches and FEFO deduction.
  - Mobile shop: serial/IMEI selection and sale marking.
  - Clothing: variants and variant stock consumption.

### 4.3 Industry modules
- Module definitions are static in `config/modules.php`.
- Only four modules exist: `restaurant`, `grocery`, `mobile_shop`, `clothing`.
- Module compatibility is a static `business_types` slug list per module.
- Module enablement is stored in `business_modules`.
- Module checks are mostly manual in controllers through `ModuleManager::isEnabled()`.
- There is no generic module middleware or single four-part gate that checks business type, module enabled, subscription entitlement, and user permission together.

### 4.4 Registration and onboarding
- Registration is one form: business name, type, owner, email, mobile, country, address, currency, timezone, password.
- Missing fields: legal name, business category, registration number, tax/VAT number, WhatsApp, website, city, postal code, logo, language, date format, currency format, receipt format, inventory mode.
- No multi-step registration draft.
- No idempotency key for repeated registration submits.
- Registration creates a business, setting, default branch, roles, owner membership, and compatible modules.
- Registration does not create a default cash register, default categories, product attributes, receipt configuration, or POS template configuration.
- An after-login setup wizard exists in `OnboardingController` for profile, tax, branch, employee, category, product, and completion. It is not the requested six-step registration flow.

### 4.5 Products
Existing shared product fields:
- name, SKU, barcode, category, description, unit, image, cost price, selling price, tax rate, low-stock threshold, active flag.

Existing variant fields:
- size, color, generic JSON attributes, selling price, cost price, stock quantity, reorder level, active flag, SKU, barcode, price adjustment.

Missing shared product features:
- brand, wholesale price, supplier link, stock-tracking flag, maximum stock, multiple barcodes, bundles, service products, recipes, custom product attributes, multiple pricing levels, bulk edit, import/export, barcode label printing.
- Existing service or non-stock product behavior is not implemented.

### 4.6 Inventory
Implemented:
- Branch stock balances.
- Stock movement ledger.
- Stock adjustments.
- Branch stock transfers.
- Variant stock by branch.
- Product batches with FEFO deduction for grocery.
- Serial/IMEI records with in-stock and sold status.

Missing:
- Warehouses and bin locations.
- Unit conversion and dimension-safe measurement rules.
- Ingredient and recipe inventory.
- Composite/bundle stock.
- Rental asset availability.
- Stock counting workflow.
- Explicit damaged and wastage workflows.
- Full opening stock import.
- Configurable negative-stock policy.

### 4.7 Purchasing and suppliers
Implemented:
- Suppliers.
- Purchase orders.
- Partial receiving.
- Supplier payments.
- Purchase-related reports.

Missing:
- Purchase returns.
- Purchase invoices.
- Purchase discounts and taxes.
- Additional purchase costs and landed cost.
- Multi-currency purchase records and exchange-rate snapshots.
- Purchase import.
- Supplier credit terms.

### 4.8 Sales and checkout
Implemented:
- Shared checkout engine with database transactions and row locks.
- Product, variant, batch, and serial support.
- Cash, card, bank transfer, and digital payment methods.
- Split payments and partial credit sales with customer credit limit.
- Idempotency key on sales.
- Discounts and taxes at line level.
- Returns and refunds with restock support.
- Held sales and resume.
- Cash register session requirement for cash payments.
- Receipt reprint route.

Missing or incomplete:
- Service charges, delivery charges, and order-level charges.
- Advance payments.
- Restaurant pre-payment KOT and kitchen order revisions.
- Table transfer, merge tables, split bills, modifiers, add-ons, and kitchen display.
- Service job cards, rental agreements, delivery notes, and quotations.
- Configurable receipt templates for 58mm, 80mm, and A4.
- Real PDF generation. The current "Download PDF" button calls browser print.
- Return policy text on receipts.
- Some financial calculations still use PHP floats in legacy checkout, cart, refund, register, and report code.

### 4.9 Customers
Implemented:
- Name, mobile, email, address, customer group, credit limit, outstanding balance, active flag.
- Customer payments and outstanding balances.

Missing:
- Customer code, tax number, explicit customer type, payment terms, price lists, loyalty points, notes, purchase history view as a complete customer account workflow.

### 4.10 Cash registers
Implemented:
- Register open, opening balance, cash movements, close, expected balance, counted balance, difference.
- Cash sale movement recording.

Missing or needs verification:
- Full shift report and auditable close report.
- Permission rule checks for closing another user's register need explicit test coverage.

### 4.11 Dashboards, reports, and navigation
- Dashboard is generic: branches, subscription, low stock, legacy refund warning.
- No industry-specific dashboard metrics.
- Reports cover sales, inventory, purchases, finance, taxes, payments, top products, daily sales, outstanding customers, and CSV export.
- Missing industry reports for kitchen, waiters, wastage, ingredients, variants by size/color, warranty, repairs, rentals, jobs, and service bookings.
- Navigation is dynamic by permissions, features, and modules, but only for the four existing modules.
- No roles for kitchen staff, waiter, or technician.

### 4.12 Platform admin
Existing platform admin manages businesses, plans, subscriptions, payments, settings, and platform admins.
Missing management screens for:
- Business categories.
- Business types.
- POS templates.
- Industry module registry and compatibility.
- Product attributes.
- Units and conversions.
- Receipt templates.
- Default workflows and feature entitlements.

### 4.13 Printing
- Customer receipt page exists with 80mm print CSS and browser print.
- KOT print page exists with 58mm and 80mm CSS and browser print.
- No A4 invoice template.
- No real PDF generation.
- No configurable receipt format setting.
- KOT and receipt printing have not been validated with a physical printer or browser print preview on all required widths.

## 5. Security and Data Integrity Assessment

Implemented:
- Tenant global scope and tenant context checks.
- Tenant-safe composite foreign keys in many tables.
- Branch access checks.
- Permission checks in controllers through `authorizeAction` and record/branch checks.
- Subscription middleware protects tenant routes.
- Feature middleware checks plan features.
- Server-side validation and CSRF.
- Database transactions and locks for checkout and stock.
- Idempotency for sale checkout.
- Platform admin role separation.

Gaps:
- Module access is not enforced through one reusable four-part policy.
- Incompatible module routes rely on each controller calling `ensure()` or checking `ModuleManager`.
- New modules must remember to add backend checks manually.
- Some historical calculations and reports still use floats.
- Import/export only supports report CSV export; product/customer/supplier imports do not exist.

## 6. Baseline Verification

- Existing business types in database: 14.
- Missing requested types: 31.
- Existing industry modules: 4.
- Existing automated tests: 220 passed, 2524 assertions.
- Frontend build: passed before Phase 1.
- Route count: 218 route-list lines.
- No production data was changed during this audit.

## 7. Phase 2 to Phase 7 Plan

### Phase 2: Category and template foundation
1. Add `business_categories` table with stable slugs and active state.
2. Add category reference and POS template reference to `business_types`.
3. Create `pos_templates` registry with:
   - key, name, layout key, module keys, default attributes, receipt defaults, inventory mode.
4. Add the 31 missing business types with category mapping and legacy aliases.
5. Add Platform Admin CRUD for categories, business types, and POS templates.
6. Resolve POS template during registration and store per-business configuration.

### Phase 3: Shared product, unit, and module architecture
1. Add product attributes and attribute values.
2. Add units, unit dimensions, and conversion rules.
3. Add configurable module compatibility table or registry.
4. Add one backend module access policy:
   - compatible business type
   - module enabled
   - plan entitlement
   - user permission
   - branch access
5. Add product type support: physical, service, bundle, recipe.

### Phase 4: Industry workflows
Priority order based on existing modules and business value:
1. Restaurant and cafe: pre-payment KOT, kitchen display, table transfer/merge, modifiers.
2. Retail and fashion: shoes, bags, cosmetics, general retail, gift, toys, bookshop.
3. Grocery and pharmacy: unit conversions, batches, expiry, prescription flag, pack conversion.
4. Electronics and hardware: serials, warranty, repairs, hardware units and dimensions.
5. Wholesale and distribution: price lists, quantity pricing, credit, warehouse dispatch.
6. Service businesses: service catalog, job cards, appointments, technicians, rental availability.

Each workflow must use the shared checkout and stock engines.

### Phase 5: Dashboards, navigation, permissions, subscriptions
1. Add industry dashboard cards per business type.
2. Add dynamic navigation entries only for compatible and enabled modules.
3. Add kitchen, waiter, and technician roles.
4. Gate modules with the shared backend policy.
5. Keep subscription expiry behavior and renewal access intact.

### Phase 6: Purchasing, inventory, reports, printing, import/export
1. Add warehouse locations and stock counting.
2. Add purchase returns, purchase invoices, landed cost, and multi-currency snapshots.
3. Add industry reports.
4. Add configurable 58mm, 80mm, A4 receipt templates and real PDF generation.
5. Add CSV import/export for products, customers, suppliers, opening stock, and price lists.
6. Replace remaining float financial calculations with decimal-safe arithmetic.

### Phase 7: Verification and documentation
1. Add automated tests for every business type, template mapping, module compatibility, security boundary, and key industry workflow.
2. Run PHP lint, migrations, route checks, full test suite, and frontend build.
3. Browser test critical POS, receipt, KOT, and print flows.
4. Create the eight required documentation files from actual implemented behavior.
5. Update this audit with final results.

## 8. Phase 1 Conclusion

The current SPPOS application has a solid shared multi-tenant foundation: tenant isolation, shared checkout, stock ledger, branches, registers, subscription middleware, permissions, purchasing basics, reporting basics, and four working industry modules.

It does not yet have the requested business category layer, POS template architecture, 45 business types, configurable product attributes and units, warehouse model, full industry workflows, industry dashboards, or platform admin management for those structures.

Phase 2 should start with the category/type/template data model and Platform Admin management. No major workflow should be built until that foundation is in place.
