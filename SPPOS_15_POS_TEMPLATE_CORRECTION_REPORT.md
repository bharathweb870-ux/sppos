# SPPOS – 15 POS Template Correction Report

Date: 2026-12-24

## Status

Templates still render the same view/JS. One template field is now consumed: receipt_format (used in receipt rendering). Other fields (default_modules, default_attributes, default_units, layout_key, inventory_mode) behavior unchanged.

| Template | receipt_format used | Other changes |
|---|---|---|
| All 15 | Yes (new) | None |

## Not implemented

- Functional workflow hooks per template (service job creation, rental booking, etc.).
- Provisioning consumption of default_modules/default_attributes/default_units.

Tracked as H-12 / M-05.
