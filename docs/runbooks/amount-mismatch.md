# Amounts differ

**Type:** `amount_mismatch` · **Severity:** High · **Approval:** a person with the Operations role

## What it means

The ERP has one order, but its active items do not add up to what the customer paid for the items. Shipping is not part of the comparison. A total of `0.00` means that somebody rejected every item.

## Steps

1. Compare the totals in the evidence with the items in the ERP console.
2. Find who changed the ERP order, and why.
3. If the ERP is wrong, correct it there. If the customer is owed money, refund it at the payment provider.
4. Write in the note what was done, and approve.
5. The worker compares again. The incident closes only if the difference is gone. Otherwise it opens again with the new evidence.

## Never

- Change the amount in the shop. The customer agreed to that price.
