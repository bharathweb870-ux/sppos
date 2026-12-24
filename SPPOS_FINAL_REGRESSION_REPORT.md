# SPPOS – Final Regression Report

Date: 2026-12-24

## Automated tests

- php artisan test: 298 passed, 3862 assertions, exit 0 (78.13s).
- php -l on all changed PHP files: no syntax errors.
- npm run build: success (app-DYfiBqgN.css, app-B938uGId.js).

## Changed files

- app/Http/Controllers/BusinessSwitchController.php
- app/Services/CartService.php
- app/Services/CheckoutService.php
- app/Http/Controllers/PosController.php
- app/Http/Controllers/Admin/IndustryConfigController.php
- app/Http/Controllers/SaleController.php
- resources/views/tenant/pos/index.blade.php
- resources/views/tenant/sales/receipt.blade.php

## Not covered by automated tests

- Cross-business cart carry-over (manual verification recommended).
- Browser UI for all 45 types.
- Serial concurrency.
- Receipt print output.
