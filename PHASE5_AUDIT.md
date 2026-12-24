# SPPOS Phase 5 Audit

## 1. Executive Summary

SPPOS is a Laravel 12 multi-tenant POS application with broad coverage of tenant operations, inventory, restaurant workflows, subscriptions, platform administration, and reporting. The current codebase passes the automated test suite and frontend build.

This audit is read-only. No application files, database records, migrations, or configuration values were changed during the audit. The only new file created for this phase is `PHASE5_AUDIT.md`.

Key findings:

- Automated tests pass: 252 tests, 3,528 assertions.
- Frontend build passes.
- PHP lint passes for all files under `app/`.
- Tenant isolation is implemented through a global business scope and server-side tenant context.
- Only 4 industry modules are defined for 45 business types.
- 27 of 45 business types have no module-specific workflow beyond generic POS templates.
- Several financial paths still use floating-point arithmetic.
- Some stock-changing paths bypass the shared stock ledger.
- PayHere subscription payment amount handling has a tax mismatch.
- No scheduled tasks are defined, including automated backups.
- Kitchen display uses polling rather than broadcasting.

Overall assessment: the application is suitable as a structured foundation, but it is not yet ready for broad production use across all 45 industries without further implementation and verification.

## 2. Current Architecture

### 2.1 Application Shape

- Framework: Laravel 12.
- PHP: 8.2+.
- Database: MySQL in local development; SQLite in automated tests.
- Frontend: Blade, JavaScript, CSS, Vite.
- Route file: `routes/web.php` (519 lines).

### 2.2 Counts

| Item | Count |
|---|---:|
| Models | 81 |
| Controllers | 59 |
| Services | 35 |
| Migrations | 46 |
| Feature/Unit tests | 41 files |
| Business types | 45 |
| Business categories | 6 |
| POS templates | 15 |
| Configured modules | 4 |
| Permissions | queried at runtime |
| Roles | 20 |

### 2.3 Core Architectural Components

- Tenant resolution: `app/Http/Middleware/IdentifyTenant.php`.
- Tenant state: `app/Tenancy/TenantContext.php`.
- Tenant scope: `app/Models/Concerns/BelongsToBusiness.php`.
- Subscription gate: `app/Http/Middleware/EnsureActiveSubscription.php`.
- Feature gate: `app/Http/Middleware/EnsureFeature.php`.
- Interface gate: `app/Http/Middleware/EnsureAdminInterface.php`.
- Module access: `app/Services/ModuleAccessService.php`.
- Stock changes: `app/Services/StockService.php`.

### 2.4 Architecture Evaluation

1. Multiple businesses: supported through `business_id`, memberships, and tenant context.
2. Tenant isolation: supported by global scope and context, but many controllers use `withoutGlobalScope('business')` and then filter by `business_id`. This pattern must be verified on every path.
3. Branch access: supported by `BranchUserAccess` and `TenantContext::canAccessBranch()`, but usage is inconsistent across controllers.
4. Shared services: broadly reused, especially stock, checkout, cart, and tenant access.
5. Duplicate implementations: POS and restaurant flows share checkout concepts but use separate calculation paths. Some float-based logic remains beside bcmath-based logic.
6. Business logic in controllers: present in several controllers, including reports, restaurant operations, and product management.
7. Transactions: used in checkout, restaurant billing, stock service, and warehouse flows.
8. Idempotency: POS checkout and restaurant finalization use idempotency keys or sale checks.
9. Background processing: queue and scheduler infrastructure exist, but no scheduled tasks are defined. Email and notifications are mostly synchronous.
10. Scalability: possible, but unpaginated listings, dashboard queries, and polling need review before large-scale use.

### 2.5 Technical Debt

- Mixed float and bcmath financial calculations.
- Direct stock quantity updates in some workflows.
- Polling-based KDS.
- Manual-only backups.
- Incomplete industry modules.
- Legacy compatibility fallbacks for permissions and routes.

## 3. Multi-Tenant Security

### 3.1 Confirmed Controls

- Tenant context is resolved from the session, not request input.
- `BelongsToBusiness` applies a global `business_id` filter.
- New records receive `business_id` from context.
- `business_id` cannot be changed after creation.
- Platform admin routes are separated under `/admin`.

### 3.2 Confirmed or Suspected Risks

| Issue ID | Category | Description | Severity | Affected File/Module | Evidence | Business Impact | Recommended Solution | Dependencies |
|---|---|---|---|---|---|---|---|---|
| P5-SEC-001 | Security | Many controllers use `withoutGlobalScope('business')` and manually filter `business_id`. Each path must be reviewed for missing or incorrect filters. | High | Controllers and services | 143 controller occurrences and 150 service occurrences of `withoutGlobalScope('business')` | Cross-tenant data exposure if a filter is missed | Add a systematic tenant-scope test and review each query | Test suite expansion |
| P5-SEC-002 | Security | Branch access is not consistently checked in controllers that handle branch-scoped records. | High | Controllers | `authorizeBranch`/`canAccessBranch` usage is limited; several controllers do not use it | Staff may access records from another branch | Add branch checks to every branch-scoped read/update/delete path | Branch isolation tests |
| P5-SEC-003 | Security | Direct URL and ID-based access has not been exhaustively tested for every resource type. | High | All tenant controllers | Test coverage focuses on selected isolation scenarios | IDOR risk remains unverified | Add IDOR tests for every resource | Test suite expansion |
| P5-SEC-004 | Security | File uploads are validated by MIME and size, but upload storage and access should be reviewed for path traversal and authorization. | Medium | Product, category, brand, settings controllers | Upload validation uses `mimes` and `max`; files are stored under `local` disk | Unauthorized or unsafe file access | Review storage paths and access checks | Security review |
| P5-SEC-005 | Security | No CSRF issue was found in the reviewed PayHere notification exclusion, which is intentional. | Informational | `routes/web.php` | PayHere notify route disables CSRF intentionally | None if signature verification remains correct | Keep signature and amount checks | None |

### 3.3 Not Performed

Destructive penetration testing was not performed. No records were modified.

## 4. Roles and Permissions

### 4.1 Observed Roles

- Platform admin roles: super admin, finance admin.
- Business roles: owner plus 14 admin-interface roles and 6 POS-interface roles.
- Waiter and kitchen staff roles exist.

### 4.2 Findings

| Issue ID | Category | Description | Severity | Affected File/Module | Evidence | Business Impact | Recommended Solution | Dependencies |
|---|---|---|---|---|---|---|---|---|
| P5-RP-001 | Permissions | Owners receive every permission slug. This is broad and should be confirmed against least-privilege expectations. | Medium | `IdentifyTenant.php` | Owners get `Permission::query()->pluck('slug')` | Excessive owner capability if permissions are not tightly scoped | Review owner permission assignment | Permission catalog review |
| P5-RP-002 | Permissions | Cashier interface restrictions rely on both middleware and controller checks. Navigation hiding is not the main control, but coverage must be verified. | Medium | `EnsureAdminInterface.php`, controllers | Cashier GET requests to admin routes return 403; sales index redirects | Unauthorized admin access if a route misses middleware | Audit route middleware coverage | Route review |
| P5-RP-003 | Permissions | Permission backfill behavior for existing staff should be verified after role changes. | Medium | Permission seeder, employee management | Tests exist, but production migration state was not modified in this audit | Staff may retain stale permissions | Verify backfill in a staging environment | Staging test |
| P5-RP-004 | Permissions | Granular module permissions coexist with legacy `restaurant.view` and `restaurant.manage` fallbacks. | Low | `ModuleAccessService`, restaurant controllers | Legacy fallbacks are present | Confusing permission model | Plan a migration to granular permissions only | Permission migration |

## 5. Business Types and POS Templates

### 5.1 Coverage Summary

- 45 business types exist.
- 6 business categories exist.
- 15 POS templates exist.
- 4 modules are configured: restaurant, grocery, mobile_shop, clothing.
- Module compatibility is stored in `module_compatibilities`, but the table is empty in the audited database. Compatibility therefore falls back to `config/modules.php`.

### 5.2 Template Assignment

All 45 business types have a POS template assigned. However, 27 types share generic templates and have no module-specific workflow.

### 5.3 Classification

| Classification | Count | Notes |
|---|---:|---|
| Fully functional | 4 | Restaurant, grocery, mobile/computer, clothing have module definitions |
| Partially functional | 11 | Types sharing templates with limited workflow depth |
| Foundation only | 27 | No module-specific workflow beyond generic POS |
| Not implemented | 3 | Rental, repair/service job, and appointment workflows are not present as modules |
| Not applicable | 0 | None identified |

### 5.4 Findings

| Issue ID | Category | Description | Severity | Affected File/Module | Evidence | Business Impact | Recommended Solution | Dependencies |
|---|---|---|---|---|---|---|---|---|
| P5-BT-001 | Business types | Only 4 modules are configured for 45 business types. | High | `config/modules.php`, `ModuleManager` | `config('modules.modules')` returns 4 keys | Most industries cannot use industry-specific workflows | Define module coverage for all required industries | Product/industry roadmap |
| P5-BT-002 | Business types | Service, rental, and repair businesses have templates but no dedicated workflow controllers. | High | `resources/views`, controllers | No repair, rental, or booking controllers found | Service and rental businesses cannot complete core workflows | Implement service/rental/repair modules | Module design |
| P5-BT-003 | Business types | Module compatibility overrides are empty in the database, so platform admin overrides are not in use. | Low | `module_compatibilities` | Query returned 0 rows | Platform configuration is not exercised | Seed or document compatibility overrides | Admin workflow |
| P5-BT-004 | Business types | Template count is 15 for 45 types, so many industries share generic templates. | Medium | `pos_templates`, business types | Template assignment groups show shared templates | Generic experience for many industries | Add industry-specific templates where needed | UX review |

## 6. Subscription System

### 6.1 Lifecycle Coverage

The application includes trial, pending payment, activation, upgrade, and callback handling. Full production lifecycle behavior was not exercised in this audit.

### 6.2 Findings

| Issue ID | Category | Description | Severity | Affected File/Module | Evidence | Business Impact | Recommended Solution | Dependencies |
|---|---|---|---|---|---|---|---|---|
| P5-SUB-001 | Subscription | PayHere callback amount comparison uses the payment amount without tax, while checkout total includes tax. | High | `SubscriptionController.php`, `PayHereController.php` | `totalAmount()` adds tax; `PayHereController` compares `payment->amount` to `payhere_amount` | Valid payments may be rejected or inconsistent amounts accepted | Align payment amount, checkout amount, and notification amount | Payment testing |
| P5-SUB-002 | Subscription | Subscription activation can be triggered by browser callback in addition to server notification. | Medium | `SubscriptionController::callback()` | Callback activates subscription if payment is paid | Activation may occur before gateway confirmation in edge cases | Make server notification the sole activation trigger | Workflow change |
| P5-SUB-003 | Subscription | Renewal, grace period, failed payment, cancellation, and reactivation paths need end-to-end verification. | Medium | Subscription services | Code paths exist but no destructive lifecycle test was run | Billing errors may appear in production | Add lifecycle tests in staging | Test suite |
| P5-SUB-004 | Subscription | Downgrade behavior for existing data and limits needs verification. | Medium | Plan entitlements | Entitlement checks exist | Users may lose access unexpectedly or retain excess access | Add downgrade acceptance tests | Test suite |

## 7. Payment and Financial Integrity

### 7.1 Findings

| Issue ID | Category | Description | Severity | Affected File/Module | Evidence | Business Impact | Recommended Solution | Dependencies |
|---|---|---|---|---|---|---|---|---|
| P5-FIN-001 | Financial | POS checkout uses floating-point arithmetic for payments, totals, credit, and change. | High | `CheckoutService::checkout()` | `$cashTendered = 0.0`, `round()`, float comparisons | Rounding discrepancies in sales and credit | Convert checkout payment logic to bcmath | Financial tests |
| P5-FIN-002 | Financial | Customer outstanding balance and credit limit use float arithmetic. | Medium | `CheckoutService::checkout()` | `(float) $customer->credit_limit`, `(float) $customer->outstanding_balance` | Incorrect credit decisions | Use bcmath or DB decimal casting | Financial tests |
| P5-FIN-003 | Financial | Refund and purchase receiving use float rounding. | Medium | `RefundService.php`, `PurchaseOrderService.php` | `round((float) ..., 3)` | Refund or stock value discrepancies | Convert to bcmath | Financial tests |
| P5-FIN-004 | Financial | Database monetary columns use DECIMAL. | Informational | Migrations | Monetary columns are `decimal(...)` | Good foundation for exact arithmetic | Keep decimal columns and expand bcmath usage | None |
| P5-FIN-005 | Financial | POS checkout has idempotency protection. | Informational | `CheckoutService::checkout()` | Idempotency key lookup and unique constraint handling | Reduces duplicate sales | Preserve idempotency | None |
| P5-FIN-006 | Financial | Variant stock updates during POS checkout bypass StockService and do not write stock movements. | High | `CheckoutService::checkout()` | Direct `ProductVariantStock` quantity update | Inventory ledger inconsistency | Route variant stock through StockService | Inventory audit |

## 8. Product and Inventory

### 8.1 Findings

| Issue ID | Category | Description | Severity | Affected File/Module | Evidence | Business Impact | Recommended Solution | Dependencies |
|---|---|---|---|---|---|---|---|---|
| P5-INV-001 | Inventory | Branch stock and warehouse stock consistency needs end-to-end verification across purchase, transfer, dispatch, receive, sale, and refund. | High | Stock and warehouse services | Multiple stock-changing paths exist | Stock can become inconsistent | Add consistency tests and reconciliation reports | Test suite |
| P5-INV-002 | Inventory | Batch and serial allocation is implemented, but expired-stock and partial allocation edge cases need verification. | Medium | `CheckoutService`, batch controllers | FEFO/FIFO logic present | Incorrect stock consumption | Add batch/serial tests | Test suite |
| P5-INV-003 | Inventory | Negative stock behavior depends on settings and needs verification for concurrent sales. | Medium | `StockService` | Negative stock check uses bccomp | Overselling risk | Add concurrency tests | Load testing |
| P5-INV-004 | Inventory | Some direct quantity updates bypass StockService. | High | `CheckoutService`, `VariantController`, `PurchaseOrderService`, `RefundService` | Direct `->quantity =` updates found | Missing ledger entries | Centralize all stock changes in StockService | Inventory refactor |
| P5-INV-005 | Inventory | Stock reservations are implemented but their release and expiry behavior should be verified. | Medium | `StockService::reserve()` | Reservation method exists | Reserved stock may not release correctly | Add reservation lifecycle tests | Test suite |

## 9. Restaurant Operations

### 9.1 Findings

| Issue ID | Category | Description | Severity | Affected File/Module | Evidence | Business Impact | Recommended Solution | Dependencies |
|---|---|---|---|---|---|---|---|---|
| P5-REST-001 | Restaurant | KDS uses polling rather than broadcasting. | Medium | `RestaurantController::kitchenPoll()` | Polling route and view present; no broadcasting found | Higher server load and delayed updates | Evaluate broadcasting or optimize polling | Performance audit |
| P5-REST-002 | Restaurant | Recipe deduction has on-sale and on-kitchen-complete paths with guards. Double deduction must be verified. | Medium | `RecipeService`, `CheckoutService` | `deductForSale`, `deductForKitchenOrder` | Ingredient stock errors | Add recipe timing tests | Test suite |
| P5-REST-003 | Restaurant | Cancelled or duplicated KOT inventory behavior needs verification. | Medium | Restaurant order service, kitchen service | Cancellation paths exist | Incorrect inventory changes | Add KOT cancellation tests | Test suite |
| P5-REST-004 | Restaurant | Split billing and partial payments were browser-tested successfully. | Informational | Restaurant billing | Browser flow completed | Core restaurant billing works | Preserve current behavior | None |

## 10. Industry Workflow Coverage

### 10.1 Findings

| Issue ID | Category | Description | Severity | Affected File/Module | Evidence | Business Impact | Recommended Solution | Dependencies |
|---|---|---|---|---|---|---|---|---|
| P5-IND-001 | Industry workflows | Mobile and computer shops have serial number support, but repair and warranty service workflows are not implemented. | High | Product serials, templates | No repair or booking controllers found | Service revenue workflows missing | Implement repair/job module | Module design |
| P5-IND-002 | Industry workflows | Grocery workflows include batches and expiry, but weight-based and scale integration is not evident. | Medium | Grocery module | No scale integration found | Incomplete grocery operations | Add weight-based product support | Product module |
| P5-IND-003 | Industry workflows | Clothing and footwear have variant stock, but advanced size/color management is limited. | Medium | Variant controllers | Variant stock updates exist | Incomplete retail workflows | Expand variant management | Inventory module |
| P5-IND-004 | Industry workflows | Bakery has recipes, but production, wastage, and expiry workflows are not evident. | Medium | Recipe service | Recipe deduction exists only | Production planning missing | Add production/wastage module | Industry module |
| P5-IND-005 | Industry workflows | Hardware unit conversion exists, but measurement and bulk quantity workflows need verification. | Medium | Unit controllers | Unit conversion present | Incomplete hardware operations | Add measurement workflows | Product module |
| P5-IND-006 | Industry workflows | Wholesale price lists exist, but tier pricing and customer-specific pricing need verification. | Medium | Price list controllers | Price lists present | Incomplete wholesale operations | Add tier pricing | Sales module |
| P5-IND-007 | Industry workflows | Service, rental, and cleaning businesses have generic templates but no dedicated workflows. | High | Templates and controllers | No service/rental controllers found | Core business workflows unavailable | Implement service and rental modules | Module design |

## 11. Platform Admin

### 11.1 Findings

| Issue ID | Category | Description | Severity | Affected File/Module | Evidence | Business Impact | Recommended Solution | Dependencies |
|---|---|---|---|---|---|---|---|---|
| P5-PLAT-001 | Platform admin | Platform admin can view tenant business counts and details. Access boundaries should be documented and verified. | Medium | `AdminBusinessController` | Business show reads tenant counts with `withoutGlobalScope` | Potential tenant data exposure | Review platform admin data access | Security review |
| P5-PLAT-002 | Platform admin | Platform settings are persisted and used by mail, SMS, and payment services. | Informational | `PlatformSetting`, services | Settings read through `PlatformSetting::get()` | Central configuration works | Document settings and encryption | Documentation |
| P5-PLAT-003 | Platform admin | Platform admin MFA exists. | Informational | `AdminLoginController` | MFA routes and verification present | Good security control | Keep MFA enabled in production | None |

## 12. Email and Notifications

### 12.1 Findings

| Issue ID | Category | Description | Severity | Affected File/Module | Evidence | Business Impact | Recommended Solution | Dependencies |
|---|---|---|---|---|---|---|---|---|
| P5-MAIL-001 | Email | Email and SMS sending is synchronous. | Medium | `PlatformMailService`, `PlatformSmsService` | HTTP calls are made during request | Slow POS and registration flows | Move email/SMS to queues | Queue infrastructure |
| P5-MAIL-002 | Email | Credential storage uses encryption with plaintext fallback. | Medium | Platform services | `decrypt()` with catch fallback | Misconfigured values may be stored or read as plaintext | Enforce encrypted storage only | Settings validation |
| P5-MAIL-003 | Email | Registration, password reset, and subscription notifications need end-to-end verification with a configured provider. | Medium | Auth and subscription controllers | Mail provider integration present | Users may not receive critical emails | Test with a real provider in staging | Staging environment |
| P5-MAIL-004 | Email | Low-stock and expiry alerts are not evidently scheduled. | Medium | Notifications | No scheduled tasks defined | Alerts may not be sent automatically | Add scheduler and queue workers | Deployment plan |

## 13. Performance and Scalability

### 13.1 Findings

| Issue ID | Category | Description | Severity | Affected File/Module | Evidence | Business Impact | Recommended Solution | Dependencies |
|---|---|---|---|---|---|---|---|---|
| P5-PERF-001 | Performance | No scheduled tasks are defined. | Medium | Console kernel | `php artisan schedule:list` returns no tasks | Backups and alerts are manual | Define scheduler tasks | Deployment plan |
| P5-PERF-002 | Performance | KDS polling may create avoidable load. | Medium | Restaurant views/controllers | Polling route present | Higher load with many kitchens | Optimize polling interval or use broadcasting | Performance test |
| P5-PERF-003 | Performance | Some listings and reports may be unpaginated or expensive. | Medium | Reports and controllers | Report queries aggregate large datasets | Slow dashboards at scale | Add pagination and indexes | Database review |
| P5-PERF-004 | Performance | Cache defaults to database and sessions default to database. | Low | Config | `CACHE_STORE=database`, `SESSION_DRIVER=database` | Acceptable for small deployments, but not ideal for scale | Use Redis or another scalable driver | Hosting plan |

## 14. Hosting and Deployment

### 14.1 Findings

| Issue ID | Category | Description | Severity | Affected File/Module | Evidence | Business Impact | Recommended Solution | Dependencies |
|---|---|---|---|---|---|---|---|---|
| P5-HOST-001 | Deployment | Queue workers are required for reliable background processing but are not documented as running. | Medium | Queue config | Queue default is database | Emails and jobs may not process | Document queue worker setup | Deployment docs |
| P5-HOST-002 | Deployment | Scheduler is required for automated backups and alerts but no tasks exist. | Medium | Console kernel | No scheduled tasks | Manual operations only | Add scheduled tasks and cron | Deployment docs |
| P5-HOST-003 | Deployment | Shared hosting may not support queue workers or scheduler reliably. | Medium | Hosting assessment | Laravel queue/scheduler require background processes | Production features may fail on basic shared hosting | Recommend VPS or managed Laravel hosting | Hosting decision |
| P5-HOST-004 | Deployment | Storage link and file permissions must be verified in production. | Low | Public storage | Images stored on local disk | Broken images if link is missing | Document deployment checklist | Deployment docs |

## 15. Backup and Recovery

### 15.1 Findings

| Issue ID | Category | Description | Severity | Affected File/Module | Evidence | Business Impact | Recommended Solution | Dependencies |
|---|---|---|---|---|---|---|---|---|
| P5-BACK-001 | Backup | Backup command exists but is manual. | Medium | `BackupDatabase.php` | `pos:backup` command present | No automated protection | Schedule backups | Scheduler |
| P5-BACK-002 | Backup | Backup verification command exists. | Informational | `VerifyBackup.php` | `pos:backup:verify` present | Backup validation is available | Include verification in restore procedure | Documentation |
| P5-BACK-003 | Backup | Uploaded files are not included in database backup. | Medium | Storage | Images stored on local disk | File loss during recovery | Add file backup procedure | Backup plan |
| P5-BACK-004 | Backup | No restore procedure or retention policy is documented. | Medium | Documentation | No restore docs found | Slow or failed recovery | Write restore runbook | Documentation |

## 16. Automated Test Results

### 16.1 Commands Executed

- `php artisan test --compact`
- `npm run build`
- PHP lint over all files in `app/`
- `php artisan schedule:list`
- Read-only database queries through Artisan Tinker and temporary PHP scripts
- Read-only code and configuration inspection

### 16.2 Results

- Tests: 252 passed, 3,528 assertions, 0 failed.
- Build: successful, completed in 1.99 seconds.
- PHP lint: no syntax errors in `app/`.
- Schedule: no scheduled tasks defined.

### 16.3 Coverage Gaps

- Tenant and branch isolation are tested but not exhaustively for every controller.
- Subscription lifecycle is not fully covered.
- Industry workflows beyond restaurant, grocery, mobile, and clothing are not covered.
- Performance and concurrency are not tested.
- Email, SMS, and payment gateway end-to-end flows are not fully tested.

## 17. Documentation Gaps

- Missing production deployment checklist.
- Missing queue worker and scheduler instructions.
- Missing backup and restore runbook.
- Missing environment variable reference.
- Missing payment gateway setup guide.
- Missing email provider setup guide.
- Missing administrator and cashier guides.
- Missing industry configuration guide.
- Missing API documentation.

## 18. Confirmed Bugs

| Issue ID | Category | Description | Severity | Affected File/Module | Evidence | Business Impact | Recommended Solution | Dependencies |
|---|---|---|---|---|---|---|---|---|
| P5-BUG-001 | Payment | PayHere checkout total includes tax, but payment amount and notification comparison do not consistently include tax. | High | `SubscriptionController.php`, `PayHereController.php` | `totalAmount()` adds tax; payment amount is plan price | Subscription payment mismatch | Align all amount calculations | Payment tests |
| P5-BUG-002 | Financial | POS checkout uses float arithmetic for payment totals and credit. | High | `CheckoutService.php` | Float variables and `round()` in checkout | Rounding errors | Convert to bcmath | Financial tests |
| P5-BUG-003 | Inventory | Variant stock updates bypass StockService and ledger. | High | `CheckoutService.php` | Direct `ProductVariantStock` update | Missing stock movements | Use StockService | Inventory tests |
| P5-BUG-004 | Industry | Service, rental, and repair workflows are not implemented despite business types existing. | High | Business types and templates | No dedicated controllers found | Unusable workflows | Implement modules | Product roadmap |
| P5-BUG-005 | Operations | No scheduled tasks are defined. | Medium | Console kernel | `schedule:list` empty | Manual backups and alerts | Add scheduler | Deployment plan |

## 19. Potential Risks Requiring Verification

- Cross-tenant access through controller queries that use `withoutGlobalScope('business')`.
- Branch access on every branch-scoped operation.
- IDOR on direct URL access for all resources.
- Subscription downgrade and limit enforcement.
- Concurrent POS sales and stock deduction.
- Batch and serial allocation edge cases.
- Recipe double deduction.
- Payment gateway sandbox/live configuration mixing.
- Email delivery reliability.
- Performance under 100, 1,000, and 10,000 businesses.

## 20. Recommended Phase 5 Implementation Roadmap

### Phase 5A: Critical Security and Tenant Isolation

- Priority: Critical.
- Complexity: High.
- Affected modules: all controllers and services.
- Dependencies: existing tests.
- Tests required: IDOR and branch isolation tests for every resource.
- Acceptance criteria: no cross-tenant or cross-branch access in automated tests.

### Phase 5B: Subscription and Entitlement Enforcement

- Priority: High.
- Complexity: Medium.
- Affected modules: subscription, plans, entitlements, PayHere.
- Dependencies: payment testing.
- Tests required: full subscription lifecycle.
- Acceptance criteria: activation only after server-side payment confirmation.

### Phase 5C: Financial and Payment Integrity

- Priority: High.
- Complexity: Medium.
- Affected modules: checkout, refunds, purchases, customer credit.
- Dependencies: bcmath conversion.
- Tests required: rounding and financial totals.
- Acceptance criteria: all financial calculations use decimal arithmetic.

### Phase 5D: Inventory and Data Consistency

- Priority: High.
- Complexity: High.
- Affected modules: stock, variants, batches, serials, warehouses.
- Dependencies: central stock service.
- Tests required: consistency and concurrency tests.
- Acceptance criteria: every stock change has a ledger entry.

### Phase 5E: Industry Workflow Completion

- Priority: Medium.
- Complexity: High.
- Affected modules: business types, templates, services, rental, repair.
- Dependencies: module design.
- Tests required: workflow tests per industry.
- Acceptance criteria: each supported business type has a usable default workflow.

### Phase 5F: Platform Admin and Notifications

- Priority: Medium.
- Complexity: Medium.
- Affected modules: platform admin, mail, SMS, alerts.
- Dependencies: queue infrastructure.
- Tests required: notification delivery tests.
- Acceptance criteria: automated alerts and documented admin boundaries.

### Phase 5G: Performance and Scalability

- Priority: Medium.
- Complexity: Medium.
- Affected modules: queries, reports, KDS, caching.
- Dependencies: performance baseline.
- Tests required: query and load review.
- Acceptance criteria: no unbounded listings in critical paths.

### Phase 5H: Production Deployment and Backup

- Priority: High.
- Complexity: Medium.
- Affected modules: deployment, backup, scheduler, queue.
- Dependencies: hosting decision.
- Tests required: backup and restore drill.
- Acceptance criteria: documented and tested recovery procedure.

## Top 10 Risks

1. Cross-tenant data exposure from missed `business_id` filters.
2. Branch access gaps on branch-scoped records.
3. Float-based financial calculations.
4. Variant stock updates without ledger entries.
5. PayHere amount and tax mismatch.
6. Only 4 of 45 industries have module workflows.
7. No scheduled backups or alerts.
8. KDS polling load.
9. Incomplete service, rental, and repair workflows.
10. Missing production documentation and recovery procedures.

## Implementation Priority

Complete Phase 5A first. Tenant isolation and authorization are the highest-risk areas for a multi-tenant SaaS application.