# SPPOS Phase 3 Implementation Plan

Date: 2026-12-23

## 1. Inspection summary

Existing foundations reused:
- Shared product catalog: `products`, `categories` (with parent, image, sort order), product images.
- Product variants: `product_variants` (size, colour, JSON attributes, SKU/barcode, price adjustment, selling/cost price, reorder level, active flag, soft delete, merge mapping, active unique key) and `product_variant_stocks`.
- Inventory: `stock_balances`, `stock_movements`, `StockService`, branch stock transfers (`stock_transfers`, `stock_transfers_items`, `StockTransferService`).
- Batches: `product_batches` + FEFO deduction in `CheckoutService` and purchase-order batch creation, expiry alerts in `NotificationService`.
- Serials: `product_serials` + POS scan/sale marking + refund restoration.
- Purchasing: suppliers, purchase orders, partial receiving, batch creation.
- Sales: shared `CartService` + `CheckoutService` with idempotency, discounts, returns, FEFO, variants, serials.
- Tenancy: `BelongsToBusiness`, `TenantContext`, `UsesTenantAccess`, `ModuleAccessService`.
- Phase 2 foundation: categories, 45 business types, 15 POS templates, module compatibility.

Local database baseline before Phase 3:
- 1 business (`Demo Mart`), 1 product, 0 categories, 0 variants, 0 batches, 0 serials, 2 stock movements, 1 stock balance.

## 2. Sub-phase plan

### 3A - Product management, categories, brands, attributes
- Add `brands` (business scoped), `product_attribute_definitions` (global or business), `product_attribute_values`, `product_bundles`.
- Extend `products` with brand, business type, product type, wholesale price, minimum selling price, discount eligibility, stock tracking, max stock, tax exemption, supplier.
- Brand CRUD with safe dependency checks.
- Category parent/child cycle protection and child delete protection.
- Product type support: standard, variable, service, bundle/composite, manufactured, raw_material, ingredient, rental.
- Product form: industry profile hints and conditional sections.

### 3B - Variants, pricing, units and conversions
- Add `units` (global definitions with category, base unit flag, conversion factor, decimal support), `product_units` (product-specific conversion to base unit), `price_lists`, `price_list_items`, customers `price_list_id`, products unit columns.
- Add `UnitConversionService`: validates unit category/relationship and converts with bcmath.
- Extend variant management for generic attributes and duplicate combination validation.
- Add `PricingService`: customer price list -> default price list -> quantity tiers -> product/variant price. Minimum price and discount eligibility checks.
- Integrate pricing into `CartService` and minimum price/discount eligibility into `CheckoutService`.

### 3C - Inventory ledger, warehouses, transfers, adjustments
- Add `warehouses`, `warehouse_locations`, `warehouse_stocks`, `warehouse_transfers`, `warehouse_transfer_items`.
- Extend `stock_movements` with warehouse/location/after-balance/batch/serial; `stock_balances` reserved quantity; `business_settings` negative stock and transfer approval policy.
- Extend `StockService` with balance-after, reserved/available quantities, configurable negative stock, warehouse stock changes.
- Add `WarehouseTransferService` full workflow: draft -> submit -> approve -> dispatch -> receive (with discrepancy) -> complete; no destination stock before receipt; cross-tenant blocked.
- Extend stock adjustment with movement types (opening, damaged, adjustment, return) and warehouse adjustment.

### 3D - Batches, expiry, serials, IMEI and warranty
- Extend `product_batches` with manufacturing date, received quantity, purchase reference, supplier, warehouse, initial quantity.
- Extend `product_serials` with variant, IMEI, supplier/purchase reference, cost/selling price, warranty start/end, notes; add statuses reserved/under_repair/transferred.
- Add `products.warranty_months`.
- Batch expiry alerts, filters and reports; FEFO/FIFO setting; expired batch block with explicit override setting.
- Serial/IMEI uniqueness validation, status handling, warranty assignment on sale, return restoration preserved.
- Purchase-order receiving populates batch and serial metadata.

### 3E - Recipes, ingredients, wholesale pricing, industry configuration
- Add `product_recipes`, `recipe_items`.
- Add `RecipeService`: unit conversion, recipe cost, shortage validation, deduction at sale with configurable timing and idempotency guard.
- Recipe CRUD and UI.
- Wholesale price list CRUD with quantity-based tiers, effective dates, active status.
- Add `config/industry_profiles.php` mapping all 45 business type slugs to data-driven capabilities. Add `IndustryProfileService`.
- Expand module compatibility for related new business types and add Platform Admin scope for shared attributes, global units and industry configuration/module compatibility.

### 3F - Import/export, admin screens, security and final testing
- CSV product export, import template download, import preview with validation report, confirm import with duplicate SKU/barcode handling and no silent skips.
- Register all new routes behind admin interface, feature and permission checks; all queries tenant/branch scoped; audit stock movements.
- Add new permissions and role template entries.
- Automated tests for product, units, inventory, batch/serial, industry workflows, security, import/export, Platform Admin.
- Run PHP lint, migration verification, full test suite, frontend build, browser verification with screenshots.

## 3. Data preservation

- No existing table or working feature is removed.
- Existing product IDs, images, barcodes, SKU, prices, category links, stock balances, movements, batch/serial records and sales are preserved.
- New columns are nullable or defaulted and backfilled.
- Existing branch stock transfers and POS flows keep their behavior.
- Local existing data is not reset.
