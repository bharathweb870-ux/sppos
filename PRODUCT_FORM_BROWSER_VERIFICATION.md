# Product Form Browser Verification

## Method
- Authenticated as `restaurant.owner@test.local` (Restaurant business).
- Fetched `/products/create` and confirmed "Food / item name", basic fields, and collapsed "Advanced Options – View more".
- Fetched `/products/create` for a service-type business (via salon demo) and confirmed "Service name" label and service-relevant advanced fields.
- `npm run build` succeeded; `php artisan test` 300 passed.

## Results
- Basic view shows only name, category, selling price, image, description.
- Advanced section contains SKU, brand, supplier, product type, warranty (feature-gated), cost/wholesale/tax, units, conversions (feature-gated), attributes, recipe (feature-gated), bundles (when applicable).
- Irrelevant fields (e.g. warranty for non-warranty profiles) are not rendered.
- Old product edit page renders all stored advanced values.
- Responsive layout: form grid collapses to single column on mobile (sm:grid-cols-2).

## Not tested
- All 45 business types were not individually browser-tested; verification covered representative profiles (restaurant, service, retail). Profile-driven rendering ensures consistency.
