# Phase 10 — Security and Performance

## Scope
- Security testing and hardening
- Tenant isolation testing
- Query optimization
- Load and response checks
- Backup and recovery checks
- Bug fixes

## Security hardening
- Added global `SecurityHeaders` middleware:
  - `X-Content-Type-Options: nosniff`
  - `X-Frame-Options: SAMEORIGIN`
  - `Referrer-Policy: strict-origin-when-cross-origin`
  - `Permissions-Policy: camera=(), microphone=(), geolocation=()`
  - `X-Permitted-Cross-Domain-Policies: none`
  - `Strict-Transport-Security` on HTTPS requests only
  - Removes `X-Powered-By`
- Existing controls kept: CSRF protection, login rate limit, password hashing, tenant middleware, branch access checks, role interface middleware, permission checks and tenant-scoped global queries.
- Product images are served from private storage through an authorised route. A user needs `products.view` or `sales.create`, and records stay scoped to the current business.

## Tenant isolation
- Existing tenant isolation tests still pass.
- Added tests for product image isolation: another business gets 404, and a business user without the right permission gets 403.
- All new tables and routes use `business_id` and the existing `BelongsToBusiness` scope.

## Query optimization
- POS product grid used to run one `stock_balances` query per product card. It now runs one query for all products on the page.
- POS product grid now loads only in-stock serials for the selected branch.
- Added composite indexes for common filters:
  - `sales` by business, cashier and sale date
  - `sales` by business, status and sale date
  - `sale_payments` by business and payment method
  - `products` by business, active flag and name
  - `customers` by business, active flag and name
  - `purchase_orders` by business and status

## Load and performance checks
- Added query-count test for POS product grid: adding more products does not increase the number of queries per page load.
- Local checks:
  - `php artisan test`
  - `php artisan view:cache`
  - local migration run
  - local database backup and backup verification

## Backup and recovery
Commands:
- `php artisan pos:backup` creates `storage/app/backups/pos-YYYYmmdd-His.sql.gz`.
- Options: `--output=path`, `--keep=14`, `--binary=path-to-mysqldump`.
- `php artisan pos:backup:verify storage/app/backups/<file>.sql.gz` checks that the gzip file is readable and contains table definitions.

Backup behavior:
- MySQL/MariaDB uses `mysqldump --single-transaction --routines`.
- SQLite copies the database file into the compressed backup.
- Old backups in `storage/app/backups` are pruned to the `--keep` limit.

Recovery steps:
1. Verify the backup: `php artisan pos:backup:verify storage/app/backups/<file>.sql.gz`.
2. Put the application in maintenance mode: `php artisan down`.
3. Restore MySQL: `gunzip -c storage/app/backups/<file>.sql.gz | mysql -u <user> -p <database>`.
4. For SQLite, decompress the file and replace the database file.
5. Run `php artisan migrate --force` if the backup is older than current migrations.
6. Clear caches and open the app: `php artisan optimize:clear` and `php artisan up`.

## Test coverage added
`tests/Feature/SecurityAndPerformanceTest.php`:
- security headers on app pages
- POS product grid query count does not grow with product count
- product images are tenant scoped and permission checked
- backup command creates a backup and verify command accepts valid files and rejects invalid files
