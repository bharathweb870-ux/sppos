# Staging Test Checklist - SPPOS

## 1. Accounts

Create separate accounts:
- Platform Admin
- Business Owner
- Manager
- Cashier
- Staff

## 2. Tenant Isolation

- Create at least two businesses.
- Log in as owner of business A.
- Try to access business B records by URL or ID.
- Confirm access is denied.

## 3. Platform Admin

- Login.
- Dashboard.
- Business management.
- Subscription management.
- Payment management.
- Business type and template management.
- Module management.
- User and permission management.
- System settings.

## 4. Business Owner / Admin

- Registration.
- Login.
- Business setup.
- Branch management.
- Product management.
- Inventory.
- Customers and suppliers.
- Sales.
- Purchases.
- Expenses.
- Reports.
- Subscription and payment pages.

## 5. Cashier / Staff

- Login.
- POS access.
- Product search.
- Cart.
- Discounts and taxes.
- Checkout.
- Receipt printing.
- Payment recording.
- Restricted access to owner/admin pages.

## 6. Admin Sales Access

- An Admin opening Sales should enter Admin interface, not Cashier POS interface.

## 7. PayHere Sandbox

- Select a paid plan.
- Complete sandbox checkout.
- Confirm notify reaches staging URL.
- Confirm subscription becomes active.
- Test cancel and failed payment.

## 8. Inventory

- Normal stock sale and refund.
- Variant stock.
- Batch and expiry.
- Serial number.
- Warehouse transfer.
- Negative stock prevention.

## 9. Financial

- Checkout totals.
- Discounts.
- Taxes.
- Partial payments.
- Outstanding balances.
- Refunds.

## 10. Backup and Restore

- Run backup.
- Verify backup.
- Restore to separate test database.
- Confirm login and POS work.
