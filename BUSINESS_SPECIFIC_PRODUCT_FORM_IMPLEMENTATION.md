# Business-Specific Product Form Implementation

## Approach
- Single shared form template `resources/views/tenant/products/form.blade.php` driven by `IndustryProfileService` and `config/industry_profiles.php`.
- No 45 separate implementations; profile features and a terminology label map drive differences.
- Basic Information section shows only name (business-specific label), category, selling price, image, description.
- All other fields moved into a collapsible "Advanced Options – View more" section (`<details>`), open only when validation errors exist.
- Feature flags hide irrelevant advanced fields server-side (not CSS): barcode, warranty, wholesale, unit conversions, recipe, bundles.
- Terminology labels change by business type slug (e.g. "Food / item name", "Package name", "Service name", "Equipment name", "Part name").
- Old products remain editable; all existing fields, validation and storage are preserved.

## Files changed
- `resources/views/tenant/products/form.blade.php` — restructured basic/advanced, feature-gated fields, labels.
- `config/industry_profiles.php` — unchanged (existing 45 slug→profile mapping used).
- `app/Services/IndustryProfileService.php` — unchanged (provides features and labels).

## Validation
- `name` and `selling_price` required; all other fields nullable.
- `min_selling_price` <= `selling_price`; `wholesale_price` <= `selling_price`.
- Hidden fields are not rendered, so they cannot become accidentally required.
- Server-side validation in `ProductController::validated()` unchanged.

## Backward compatibility
- Existing products keep all advanced values; edit form shows them in Advanced section.
- No database migrations or column changes.
- No route/API changes.
