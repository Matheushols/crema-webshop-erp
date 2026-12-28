# Stock differs after a refresh

**Type:** `stock_drift` · **Severity:** Medium · **Approval:** a person with the Operations role

## What it means

The shop copied the stock, compared again and found another number. A sale in the ERP between the two readings can cause it once. Twice is a pattern.

## Steps

1. Compare again from the Control Desk.
2. If the difference remains, look in the ERP console for a movement that did not come from the shop.
3. Correct it in the ERP, where stock belongs. Write in the note what was found, and approve.
4. The worker compares again. The incident closes only if the difference is gone. Otherwise it opens again with the new evidence.

## Never

- Edit the copy in the shop. The next refresh overwrites it.
