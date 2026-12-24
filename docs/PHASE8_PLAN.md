# Phase 8 — Industry Modules (Plan)

## Goal
Make the SaaS POS adaptable to different business types (restaurant, grocery, mobile/computer shop, clothing, and other configurable modules) without changing core tenant isolation, billing, or finance logic.

## Scope (from master prompt)
- Restaurant
- Grocery
- Mobile / computer shop
- Clothing
- Other configurable business modules

## Design principles
- Keep core modules (sales, inventory, purchasing, finance) generic.
- Industry behaviour is added through configuration and small module plugins, not forks.
- A business selects one primary industry module at onboarding; modules can be enabled/disabled per subscription plan.
- All module data stays tenant-scoped via BelongsToBusiness and branch restrictions.

## Proposed sub-phases

### 8.1 Module framework
- Add `business_modules` table: business_id, module_key, is_enabled, settings (json), timestamps.
- Add `ModuleRegistry` service listing available modules and their capabilities.
- Add `ModuleManager` to enable/disable per business with plan checks.
- Migration + model + service + tests.

### 8.2 Restaurant module
- Tables: restaurant_tables, kitchen_orders, order_items (course/status), modifiers.
- Features: table management, kitchen display, course firing, modifiers, tips.
- Permissions: restaurant.view, restaurant.manage.
- Tests for table lifecycle and kitchen order flow.

### 8.3 Grocery module
- Features: weight-based selling (kg/g), expiry/batch tracking, barcode-heavy flow, quick price lookup.
- Tables: product_batches (expiry, batch_no, quantity).
- Stock movements already support quantity decimals (15,3); add expiry alerts.
- Tests for batch deduction (FEFO) and expiry reporting.

### 8.4 Mobile / computer shop module
- Features: IMEI/serial number tracking per unit, warranty registration, repair jobs.
- Tables: product_serials (imei, status), warranties, repair_jobs.
- Permissions: repairs.view, repairs.manage.
- Tests for serial sale and warranty lookup.

### 8.5 Clothing module
- Features: size/color variants (already partially via product variants?), variant stock, barcode per variant.
- Tables: product_variants (size, color, sku, barcode, stock).
- Tests for variant stock and sale.

### 8.6 Configurable module settings
- Generic key/value settings per module stored in business_modules.settings.
- Admin UI to toggle modules per business (platform admin) and per-business settings.

## Deliverables per sub-phase
- Migrations, models, services, controllers, views, routes.
- Automated tests (tenant isolation, permissions, happy path).
- Documentation updates (MODULES.md, CHANGELOG.md).

## Risks
- Scope creep: keep each module minimal and behind feature flags.
- Variant/serial tracking changes core product and stock models; introduce carefully with migrations that preserve existing data.

## Next task
Start with 8.1 Module framework, then 8.2 Restaurant (highest demand) or per user priority.
