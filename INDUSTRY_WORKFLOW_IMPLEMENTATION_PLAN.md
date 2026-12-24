# SPPOS Industry Workflow Implementation Plan (Phase 1 Audit)

Date: 2026-12-23
Phase: 1 - Architecture and Gap Audit (no code changes)

## 1. Scope and Rules

This plan covers completing all missing and partial industry workflows for the 45 supported
business types and 15 POS templates. It reuses the existing Laravel 12 architecture.
No rebuild. Additive database changes only. No production data changes.

Classification key used throughout:
- Fully implemented: workflow, screens, routes, permissions, reports and tests exist and work.
- Partially implemented: some backend/UI exists but workflow incomplete.
- Foundation only: product/inventory foundation only; industry workflow missing.
- Not implemented: no workflow.

## 2. Existing Architecture Summary

### 2.1 Core shared services (reuse, do not duplicate)

- CheckoutService - POS checkout, totals, payments.
- StockService::change / changeWarehouse / changeVariant - all stock movements must use these.
- RefundService - returns/refunds.
- PlatformPaymentService - PayHere provider, signature, credentials.
- InvoiceNumberService - invoice numbers.
- PricingService - price resolution (customer price list, default list, wholesale, variant).
- RecipeService - recipe costing and ingredient deduction.
- UnitConversionService - unit conversions.
- ModuleManager / ModuleAccessService / ModuleRegistry - module compatibility and access.
- IndustryProfileService - per-type product/inventory profile.
- PosTemplateResolver - template resolution with fallback.
- TenantContext / BranchContext - tenant and branch isolation.
- PlanEntitlements - subscription feature checks.

### 2.2 Existing industry modules (config/modules.php)

Only 4 modules exist today:
- restaurant (restaurant, cafe, fast-food-takeaway, food-truck)
- grocery (grocery, supermarket, mini-market, bakery, ice-cream-juice-shop, pharmacy, cosmetics, pet-shop, agricultural)
- mobile_shop (mobile-phone-shop, computer-electronics, electronics-shop, furniture-home-appliances)
- clothing (clothing-store, footwear-shoes, bags-accessories)

No modules exist yet for service, repair, rental, appointment, bakery production, pharmacy prescription,
wholesale tier pricing, optical, or automotive. These must be added as modules.

### 2.3 Templates (15, all seeded)

restaurant-pos, cafe-pos, fast-food-pos, food-production-pos, catering-pos,
variant-retail-pos, batch-retail-pos, barcode-retail-pos, serial-device-pos,
jewellery-pos, unit-hardware-pos, wholesale-pos, general-pos, service-pos, rental-pos.

### 2.4 Business structure

- BusinessCategory (6) -> BusinessType (45) -> PosTemplate (15).
- Business has business_type_id and pos_template_id.
- ModuleCompatibility overrides per business type.
- BusinessModule rows per business (enabled flags).
- Roles/Permissions per business; owner gets all permissions.
- Interface: admin vs pos (Role::interface).

### 2.5 Existing partial workflows already in code

- Recipes: ProductRecipe, RecipeItem, RecipeController, RecipeService (cost, deduction at sale/kitchen). Missing production batches/wastage.
- Price lists: PriceList/PriceListItem with min/max quantity tiers, customer assignment, effective dates. PricingService uses them. Missing customer groups, credit, quotations.
- Serials: ProductSerial, SerialController.
- Batches: ProductBatch, BatchController.
- Variants: ProductVariant, ProductVariantStock, VariantController.
- Restaurant: full module (tables, kitchen orders, modifiers, billing).
- Mobile shop serial/IMEI/warranty: handled via product attributes and serials.
- Grocery batch/expiry: ProductBatch + batch-retail template.

### 2.6 Database

90 tables. Additive migrations only. Key tables already present for inventory, sales, purchases,
finance, warehouse, transfers, cash registers, kitchen, variants, batches, serials, recipes, price lists.

## 3. Gap Audit - Missing Workflows

Source: PHASE5E_INDUSTRY_COVERAGE_MATRIX.md. 4 fully functional, 16 partially functional,
22 foundation only, 3 not implemented (actual list shows 4 "Not implemented" rows).

### 3.1 Not implemented (4 business types)

1. Professional Service Business (service-business) - service/job workflow.
2. Cleaning Services (cleaning-services) - cleaning job workflow.
3. Computer & Mobile Repair (computer-mobile-repair) - repair workflow.
4. Equipment Rental (equipment-rental) - rental workflow.

Plus appointment management for Salon & Beauty and Spa & Wellness (mapped to service-pos
but appointment workflow missing).

### 3.2 Partially implemented with pending workflow

5. Bakery & Cake Shop (bakery) - production and wastage pending (recipe foundation exists).
6. Pharmacy (pharmacy) - prescription handling pending (batch/expiry exists).
7. Wholesale Business (wholesale-business) - tier pricing partial (price lists exist); credit/quotation pending.
8. Optical Shop (optical-shop) - service workflow pending (mapped to service-pos).
9. Automobile Service & Garage (automobile-service-garage) - repair/job workflow pending.

Also pending inside foundation-only types: Optical service, Salon/Spa appointment,
Automobile repair, Bakery production.

### 3.3 Foundation only (22 types)

These rely on generic POS + product/inventory. No industry-specific workflow required beyond
what generic POS provides, except those listed above. They are acceptable as "foundation only"
unless a workflow is explicitly requested. The spec marks only the 10 listed gaps as required.

## 4. Required New Modules

Add to config/modules.php and config/permissions.php, plus module compatibility defaults:

- service (Service & Job Management) - for professional service, cleaning, optical, salon, spa,
  laundry, printing, photography, automobile service, computer/mobile repair.
- repair (Repair Management) - for computer/mobile repair and automobile service/garage.
- rental (Rental Asset Management) - for equipment rental.
- appointment (Appointment Management) - for salon, spa, and other appointment businesses.
- bakery_production (Bakery Production) - for bakery, ice-cream-juice-shop (extends recipe foundation).
- pharmacy (Pharmacy Prescription) - for pharmacy (extends batch/expiry).
- wholesale_tier (Wholesale Tier Pricing) - for wholesale, distribution, import/export, warehouse.
- optical (Optical Service) - for optical shop.

Each module follows the existing ModuleAccessService checks:
business type compatibility + enabled + subscription entitlement + permission + branch.

## 5. Database Changes Required (additive only)

### 5.1 Module A - Service & Job Management

New tables:
- services (id, business_id, branch_id nullable, code, name, category, description, duration_minutes, base_price, tax_rate, is_active, timestamps)
- service_jobs (id, business_id, branch_id, customer_id, service_id, job_number, description, address, scheduled_at, priority, assigned_employee_id, estimated_cost, status, notes, timestamps)
- service_job_items (id, business_id, service_job_id, type [labour/material/charge], description, quantity, unit_price, tax, total, product_id nullable for materials, timestamps)
- service_job_status_history (id, business_id, service_job_id, from_status, to_status, changed_by, notes, created_at)
- service_job_payments (id, business_id, service_job_id, amount, method, reference, created_at)
- service_job_attachments (id, business_id, service_job_id, path, type, created_at)

For cleaning: add cleaning-specific fields (job_type, site/property details, area, team_id, recurring_rule, checklist JSON, before/after attachment types) either as columns on service_jobs or a service_job_cleaning_details table. Recommend a separate service_job_cleaning_details table to keep service_jobs generic.

### 5.2 Module B - Computer & Mobile Repair

New tables:
- repair_devices (id, business_id, customer_id, device_type, brand, model, serial_imei, condition, accessories, complaint, received_at, expected_completion_at, timestamps)
- repair_jobs (id, business_id, branch_id, repair_device_id, job_number, status, diagnosis, estimate_total, customer_approval_status, assigned_technician_id, warranty_months, warranty_start, warranty_end, timestamps)
- repair_job_items (id, business_id, repair_job_id, type [labour/part], description, product_id nullable, quantity, unit_price, total)
- repair_job_status_history (id, business_id, repair_job_id, from_status, to_status, changed_by, notes, created_at)
- repair_payments (id, business_id, repair_job_id, amount, method, reference, created_at)
- repair_attachments (id, business_id, repair_job_id, path, type, created_at)
- repair_warranty_claims (id, business_id, repair_job_id, claim_date, description, status, timestamps)

### 5.3 Module C - Equipment Rental

New tables:
- rental_assets (id, business_id, branch_id, asset_code, name, category, serial_number, description, hourly_rate, daily_rate, weekly_rate, monthly_rate, deposit_amount, status, condition, maintenance_status, timestamps)
- rental_bookings (id, business_id, branch_id, rental_asset_id, customer_id, start_at, expected_return_at, actual_return_at, quantity, status, notes, timestamps)
- rental_charges (id, business_id, rental_booking_id, type [rental/late_fee/damage/additional], amount, description, timestamps)
- rental_payments (id, business_id, rental_booking_id, amount, method, reference, created_at)
- rental_deposits (id, business_id, rental_booking_id, amount, status [held/refunded/deducted], refunded_amount, deducted_amount, timestamps)
- rental_inspections (id, business_id, rental_booking_id, inspected_by, condition, missing_accessories, damage_details, photos JSON, cleaning_charge, repair_charge, customer_acknowledged, timestamps)
- rental_agreements (id, business_id, rental_booking_id, agreement_number, path, created_at)

Overlap prevention requires a unique constraint or application-level check plus row locking on rental_bookings for the same asset and overlapping date range.

### 5.4 Module D - Appointment Management

New tables:
- appointment_staff (id, business_id, branch_id, employee_id, skills JSON, is_active, timestamps) - or reuse employees with appointment capability.
- staff_schedules (id, business_id, staff_id, day_of_week, start_time, end_time, break_start, break_end, timestamps)
- staff_unavailability (id, business_id, staff_id, start_at, end_at, reason, timestamps)
- appointments (id, business_id, branch_id, customer_id, service_id, staff_id, appointment_number, date, start_time, end_time, duration_minutes, price, deposit, status, notes, timestamps)
- appointment_status_history (id, business_id, appointment_id, from_status, to_status, changed_by, notes, created_at)
- appointment_payments (id, business_id, appointment_id, amount, method, reference, created_at)

Double-booking prevention requires row locking on appointments for the same staff and overlapping time range.

### 5.5 Module E - Bakery Production

Extend existing recipe foundation:
- Add production_batches table (id, business_id, branch_id, batch_number, product_id, recipe_id, planned_quantity, actual_quantity, assigned_employee_id, production_date, expiry_date, status [draft/planned/in_progress/completed/cancelled], notes, timestamps)
- Add production_batch_ingredients (id, business_id, production_batch_id, ingredient_product_id, planned_quantity, actual_quantity, unit_id, timestamps)
- Add wastage_records (id, business_id, branch_id, product_id, quantity, reason, recorded_by, recorded_at, timestamps)
- Add production_status_history (id, business_id, production_batch_id, from_status, to_status, changed_by, notes, created_at)

Stock handling: on completion, deduct ingredients via StockService and add finished goods via StockService. Prevent duplicate deduction with a status guard + DB transaction.

### 5.6 Module F - Pharmacy Prescription

New tables:
- prescriptions (id, business_id, customer_id, prescription_number, prescriber_name, prescriber_license, prescription_date, valid_until, attachment_path, verification_status, verified_by, verified_at, notes, timestamps)
- prescription_items (id, business_id, prescription_id, product_id, dosage, frequency, duration, quantity_prescribed, quantity_dispensed, refills_allowed, refills_used, timestamps)
- prescription_dispense_records (id, business_id, prescription_item_id, sale_id, sale_item_id, batch_id, quantity, dispensed_by, dispensed_at, timestamps)
- prescription_audit_log (id, business_id, prescription_id, action, performed_by, details JSON, created_at)

Checkout integration: link prescription to sale and sale items; validate dispensed quantity <= prescribed; batch/expiry traceability via existing SaleItemBatchAllocation.

### 5.7 Module G - Wholesale Tier Pricing

Extend existing PriceList/PriceListItem and PricingService:
- Add customer_groups table (id, business_id, name, code, description, is_active, timestamps)
- Add customer_group_id to customers (nullable FK)
- Add customer_credit_accounts table (id, business_id, customer_id, credit_limit, payment_terms_days, outstanding_balance, timestamps)
- Add wholesale_quotations table (id, business_id, branch_id, quotation_number, customer_id, status, valid_until, subtotal, discount, tax, total, notes, timestamps)
- Add wholesale_quotation_items (id, business_id, quotation_id, product_id, variant_id, quantity, unit_price, total)
- Add quotation conversions tracking (converted_sale_id nullable)

Pricing must be server-side; never trust browser price. Extend PricingService to check customer_group pricing and effective date ranges.

### 5.8 Module H - Optical Shop Services

Extend service module + optical-specific:
- Add optical_prescriptions (id, business_id, customer_id, prescription_number, prescription_date, expiry_date, right_sphere, right_cylinder, right_axis, right_addition, left_sphere, left_cylinder, left_axis, left_addition, pd, optician_notes, attachment_path, timestamps)
- Add optical_orders (id, business_id, branch_id, customer_id, optical_prescription_id, order_number, frame_product_id, lens_product_id, lens_config JSON, status, fitting_date, collection_date, warranty_months, timestamps)
- Link to service jobs for fitting/collection workflow.

### 5.9 Module I - Automobile Service & Garage

Reuse repair module + vehicle-specific:
- Add vehicles (id, business_id, customer_id, registration_number, make, model, year, vehicle_type, odometer, vin, notes, timestamps)
- Add vehicle_service_history (id, business_id, vehicle_id, repair_job_id, service_date, odometer, notes)
- Reuse repair_jobs with vehicle_id instead of repair_device_id (or a polymorphic job target). Recommend a shared "job" base with type discriminator to avoid duplicate workflows. See section 6.

## 6. Shared Service & Job Foundation (recommended)

To avoid duplicating job lifecycle, charges, payments, status history, and invoicing across
service/repair/rental/appointment/automotive, introduce a shared "Job" foundation:

- jobs table (id, business_id, branch_id, job_type [service/repair/rental/appointment/automotive], job_number, customer_id, status, assigned_to, scheduled_at, estimated_cost, actual_cost, notes, timestamps)
- job_status_history, job_charges, job_payments, job_attachments, job_notes.

Then module-specific tables reference job_id (service_job_details, repair_device_details,
rental_booking_details, appointment_details, vehicle_details). This keeps financial and
status logic in one place. However, this is a larger refactor; the phased plan below
recommends starting with separate module tables (simpler, lower risk) and consolidating
later if needed. Decision point: confirm before Phase 2.

## 7. Shared Services to Reuse

- CheckoutService for final invoice/payment where a sale is created.
- StockService for all stock changes (ingredients, parts, finished goods, assets).
- RefundService for refunds.
- InvoiceNumberService for job/quotation/invoice numbers.
- PricingService for price resolution including new tiers.
- UnitConversionService for quantities.
- TenantContext / BranchContext for isolation.
- ModuleAccessService for module gating.
- PlanEntitlements for subscription gating.

## 8. New Services Required

- ServiceJobService (create, assign, transition, charge, pay, invoice, history)
- RepairService (device receive, diagnose, estimate, approve, parts, complete, deliver, warranty)
- RentalService (asset CRUD, availability, booking, checkout, return, inspection, settlement)
- AppointmentService (staff, schedule, booking, reschedule, cancel, no-show)
- ProductionService (batch create, start, complete, wastage, reversal)
- PrescriptionService (create, verify, dispense, audit)
- WholesaleQuotationService (create, convert, credit)
- OpticalOrderService (prescription, order, fitting, collection)
- VehicleService (register, history)
- AvailabilityService (shared slot/overlap checks for rental and appointment)

## 9. Permissions to Add (config/permissions.php)

New permission modules:
- service: view, manage, jobs.view, jobs.create, jobs.edit, jobs.assign, jobs.transition, jobs.cancel
- repair: view, manage, jobs.view, jobs.create, jobs.diagnose, jobs.approve, jobs.complete, jobs.deliver
- rental: view, manage, assets.view, assets.manage, bookings.view, bookings.create, bookings.cancel, returns.manage
- appointment: view, manage, staff.view, staff.manage, bookings.view, bookings.create, bookings.reschedule, bookings.cancel
- bakery_production: view, manage, batches.view, batches.create, batches.complete, wastage.record
- pharmacy: view, manage, prescriptions.view, prescriptions.create, prescriptions.verify, prescriptions.dispense
- wholesale_tier: view, manage, groups.manage, quotations.view, quotations.create, quotations.convert, credit.manage
- optical: view, manage, prescriptions.view, prescriptions.create, orders.view, orders.create, orders.fit, orders.collect

Owner role auto-receives all (PermissionCatalog syncs to owner).

## 10. Template Changes Required

- service-pos: integrate service catalogue, bookings, job management, repair management (for repair businesses using service-pos), appointments, service invoices. Currently only layout shell.
- rental-pos: integrate asset management, availability, bookings, rentals, returns, settlements.
- food-production-pos: complete bakery production, ingredients, recipes, batches, wastage (recipe foundation exists).
- wholesale-pos: complete wholesale customer pricing, quantity tiers (price lists exist), quotations, credit.
- serial-device-pos: ensure computer/mobile repair can use device/serial registration without confusing repair records with product sales.
- batch-retail-pos: ensure pharmacy prescription handling integrates with medicines, batch tracking, expiry.
- Other 9 templates: inspect and complete existing workflows; do not break working functionality. Verify navigation, dashboard, POS, modules, permissions, reports, print layouts, responsiveness.

## 11. Business Type to Module Mapping

| Business type slug | Template | New modules |
|---|---|---|
| service-business | service-pos | service |
| cleaning-services | service-pos | service (cleaning variant) |
| computer-mobile-repair | service-pos | service, repair |
| equipment-rental | rental-pos | rental |
| salon-beauty | service-pos | service, appointment |
| spa-wellness | service-pos | service, appointment |
| optical-shop | service-pos | service, optical |
| automobile-service-garage | service-pos | service, repair (automotive) |
| bakery | food-production-pos | bakery_production |
| pharmacy | batch-retail-pos | pharmacy |
| wholesale-business | wholesale-pos | wholesale_tier |
| distribution-supply | wholesale-pos | wholesale_tier |
| import-export-trading | wholesale-pos | wholesale_tier |
| warehouse-stock-distribution | wholesale-pos | wholesale_tier |

Other 31 types remain foundation/generic or use existing modules (restaurant, grocery, mobile_shop, clothing).

## 12. Platform Admin Management

- Module compatibility UI already exists (admin.industry-config). Add new module keys to config/modules.php so they appear.
- Allow super admin to enable/disable modules per business type and set subscription entitlements.
- Audit logs for module changes (existing audit infrastructure).

## 13. Security and Data Integrity Requirements

Every new workflow must:
- Scope all queries by business_id (tenant) and branch_id where applicable.
- Enforce backend authorization via TenantContext::hasPermission and ModuleAccessService::authorize.
- Use DB transactions for multi-step operations.
- Use StockService for all stock changes.
- Use BCMath for money.
- Prevent duplicate submissions (idempotency keys or status guards).
- Prevent race conditions with row locking (rental overlap, appointment double booking, stock).
- Restrict prescription/device/vehicle/patient data by role.
- Audit log for sensitive actions.

## 14. Testing Strategy

- Unit tests for services (availability overlap, pricing tiers, production deduction).
- Feature tests for full lifecycle per module (service, repair, rental, appointment, bakery, pharmacy, wholesale, optical, automotive).
- Tenant isolation tests (cross-business access blocked).
- Branch isolation tests (cross-branch access blocked).
- Permission tests (unauthorized role blocked).
- Inventory tests (stock movements, no double deduction).
- Financial tests (totals, deposits, settlements, refunds).
- Concurrency tests (overlap prevention, double booking, stock races).
- Run php artisan test --compact after each phase.
- Run npm run build after view changes.
- PHP lint on changed files.

## 15. Implementation Phases (execute in order)

Phase 1 (this document): audit and plan. No code. DONE.

Phase 2 - Shared Service & Job Foundation:
Service catalogue, job management, assignments, status history, charges, invoicing, customer history.
Modules: service. Tables: services, service_jobs, service_job_items, service_job_status_history, service_job_payments, service_job_attachments, cleaning details.

Phase 3 - Repair & Automotive:
Device registration, repair workflow, parts, warranty, vehicle registration, automotive job cards.
Modules: repair. Tables: repair_devices, repair_jobs, repair_job_items, repair_job_status_history, repair_payments, repair_attachments, repair_warranty_claims, vehicles, vehicle_service_history.

Phase 4 - Appointment & Rental:
Staff schedules, calendar, booking, rescheduling, notifications, rental assets, availability, deposits, returns, settlements.
Modules: appointment, rental. Tables: appointment_staff, staff_schedules, staff_unavailability, appointments, appointment_status_history, appointment_payments, rental_assets, rental_bookings, rental_charges, rental_payments, rental_deposits, rental_inspections, rental_agreements.

Phase 5 - Bakery & Pharmacy:
Recipes (existing), production, ingredients, wastage, prescription handling, dispensing, batch/expiry integration.
Modules: bakery_production, pharmacy. Tables: production_batches, production_batch_ingredients, wastage_records, production_status_history, prescriptions, prescription_items, prescription_dispense_records, prescription_audit_log.

Phase 6 - Wholesale & Optical:
Tier pricing, customer groups, wholesale quotations, optical prescriptions, lens/frame orders, fitting and collection.
Modules: wholesale_tier, optical. Tables: customer_groups (customer_group_id on customers), customer_credit_accounts, wholesale_quotations, wholesale_quotation_items, optical_prescriptions, optical_orders.

Phase 7 - Template Integration:
Complete all 15 templates, verify mappings for all 45 business types, verify navigation, dashboard, POS, module entitlements.

Phase 8 - Security & Automated Testing:
Unit/feature/tenant/branch/permission/inventory/financial/concurrency/workflow tests.

Phase 9 - Browser Verification:
Actual screens, roles, two businesses, desktop/mobile, printing, end-to-end.

Phase 10 - Final Documentation:
INDUSTRY_WORKFLOW_IMPLEMENTATION_REPORT.md, POS_TEMPLATE_COMPLETION_REPORT.md,
BUSINESS_TYPE_COVERAGE_MATRIX_FINAL.md, INDUSTRY_MODULE_TEST_REPORT.md,
INDUSTRY_SECURITY_VERIFICATION_REPORT.md, INDUSTRY_FINAL_ACCEPTANCE_REPORT.md.

## 16. Estimated Effort

- Phase 2: 3-5 days
- Phase 3: 3-5 days
- Phase 4: 4-6 days
- Phase 5: 3-5 days
- Phase 6: 3-5 days
- Phase 7: 2-4 days
- Phase 8: 3-5 days
- Phase 9: 2-4 days
- Phase 10: 1-2 days

Total: roughly 4-6 weeks of focused work. Stop on critical failure.

## 17. Decision Points Before Phase 2

1. Shared "Job" base table vs separate module tables. Recommendation: separate tables first (lower risk), consolidate later.
2. Whether to add module keys to config/modules.php now or in each phase. Recommendation: add all module keys in Phase 2 so platform admin can configure them; implement backends per phase.
3. Appointment staff: reuse employees table with a flag vs new appointment_staff table. Recommendation: reuse employees with an is_appointment_staff flag.
4. Rental asset as a product vs separate entity. Recommendation: separate rental_assets table linked to product optionally.

## 18. Phase 1 Acceptance

- This document created.
- No application code changed.
- Existing tests unchanged.
- Ready to start Phase 2 on approval.