# SPPOS Phase 5E Industry Coverage Matrix

Classification: Fully functional, Partially functional, Foundation only, Not implemented.

| # | Business Type | Slug | Module | Classification | Workflow Status |
|---|---|---|---|---|---|
| 1 | Grocery Shop | grocery-store | grocery | Fully functional | Batch/expiry/FEFO supported |
| 2 | Supermarket | supermarket | grocery | Partially functional | Shares grocery module |
| 3 | Mobile Phone Shop | mobile-phone-shop | mobile_shop | Fully functional | Serial/IMEI/warranty supported |
| 4 | Computer & Laptop Shop | computer-electronics | mobile_shop | Partially functional | Shares mobile shop module |
| 5 | Clothing & Fashion | clothing-store | clothing | Fully functional | Variant stock supported |
| 6 | Restaurant | restaurant | restaurant | Fully functional | Tables/KOT/KDS/billing supported |
| 7 | Cafe & Coffee Shop | cafe | restaurant | Partially functional | Shares restaurant module |
| 8 | Bakery & Cake Shop | bakery | grocery | Partially functional | Recipes; production/wastage pending |
| 9 | Hardware & Building Materials | hardware-store | none | Foundation only | Generic POS + units |
| 10 | Pharmacy | pharmacy | grocery | Partially functional | Batch/expiry; no prescription workflow |
| 11 | Wholesale Business | wholesale-business | none | Foundation only | Price lists; tier pricing pending |
| 12 | General Retail | retail-store | none | Foundation only | Generic POS |
| 13 | General Trading | general-trading | none | Foundation only | Generic POS |
| 14 | Professional Service Business | service-business | service | Partially functional | Service & job management module implemented (Phase 2) |
| 15 | Fast Food & Takeaway | fast-food-takeaway | restaurant | Partially functional | Shares restaurant module |
| 16 | Ice Cream & Juice Shop | ice-cream-juice-shop | grocery | Partially functional | Shares grocery module |
| 17 | Catering Business | catering-business | none | Foundation only | Generic POS |
| 18 | Food Truck | food-truck | restaurant | Partially functional | Shares restaurant module |
| 19 | Footwear & Shoes | footwear-shoes | clothing | Partially functional | Shares clothing module |
| 20 | Bags & Accessories | bags-accessories | clothing | Partially functional | Shares clothing module |
| 21 | Cosmetics & Beauty Products | cosmetics-beauty-products | grocery | Partially functional | Shares grocery module |
| 22 | Gift & Novelty Shop | gift-novelty-shop | none | Foundation only | Generic POS |
| 23 | Toy Shop | toy-shop | none | Foundation only | Generic POS |
| 24 | Bookshop & Stationery | bookshop-stationery | none | Foundation only | Generic POS |
| 25 | Mini Market | mini-market | none | Foundation only | Generic POS (grocery candidate) |
| 26 | Pet Shop | pet-shop | grocery | Partially functional | Shares grocery module |
| 27 | Agricultural & Farming Supplies | agricultural-farming-supplies | grocery | Partially functional | Shares grocery module |
| 28 | Jewellery & Gold Shop | jewellery-gold-shop | none | Foundation only | Generic POS |
| 29 | Optical Shop | optical-shop | none | Foundation only | Service workflow pending |
| 30 | Electronics Shop | electronics-shop | mobile_shop | Partially functional | Shares mobile shop module |
| 31 | Furniture & Home Appliances | furniture-home-appliances | mobile_shop | Partially functional | Shares mobile shop module |
| 32 | Automobile Spare Parts | automobile-spare-parts | none | Foundation only | Generic POS |
| 33 | Electrical Supplies | electrical-supplies | none | Foundation only | Generic POS |
| 34 | Distribution & Supply | distribution-supply | none | Foundation only | Generic POS |
| 35 | Import & Export Trading | import-export-trading | none | Foundation only | Generic POS |
| 36 | Warehouse & Stock Distribution | warehouse-stock-distribution | none | Foundation only | Generic POS |
| 37 | Salon & Beauty | salon-beauty | appointment | Partially functional | Appointment management module implemented (Phase 4) |
| 38 | Spa & Wellness | spa-wellness | appointment | Partially functional | Appointment management module implemented (Phase 4) |
| 39 | Automobile Service & Garage | automobile-service-garage | repair | Partially functional | Repair & automotive module (Phase 3) |
| 40 | Laundry & Dry Cleaning | laundry-dry-cleaning | none | Foundation only | Generic POS |
| 41 | Computer & Mobile Repair | computer-mobile-repair | repair | Partially functional | Repair module with device registration (Phase 3) |
| 42 | Printing & Copy Shop | printing-copy-shop | none | Foundation only | Generic POS |
| 43 | Photography & Studio | photography-studio | appointment | Partially functional | Appointment management module implemented (Phase 4) |
| 44 | Equipment Rental | equipment-rental | rental | Partially functional | Rental management module implemented (Phase 4) |
| 45 | Cleaning Services | cleaning-services | service | Partially functional | Service & job management with cleaning details (Phase 2) |

## Summary

- Fully functional: 4
- Partially functional: 18
- Foundation only: 22
- Not implemented: 2
- Total: 45

## Required Work for Not Implemented

- Service management: service catalogue, booking/walk-in, job creation, technician assignment, status, charges, invoice, history.
- Repair management: device/item registration, complaint, inspection, estimate, parts, progress, completion, warranty.
- Rental management: availability, booking dates, deposit, late fees, damage charges, return inspection, settlement.
- Appointment management: staff availability, calendar, rescheduling, cancellation, reminders.

These require new modules built on shared services; not yet implemented. Marked as scope for a future phase.