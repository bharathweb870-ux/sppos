# Phase 5D Inventory Report

## Changes

- Added StockService::changeVariant() to centralize variant stock changes and write StockMovement ledger entries.
- Checkout variant stock now uses StockService::changeVariant (no direct ProductVariantStock update).

## Changes (updated)

- Refund and purchase receiving now route variant stock through StockService::changeVariant (ledger-backed).

## Remaining

- Warehouse/branch consistency end-to-end verification.
- Batch/serial edge cases.
- Concurrency tests.