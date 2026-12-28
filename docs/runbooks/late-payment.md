# Payment arrived after the reservation expired

**Type:** `late_payment` · **Severity:** High · **Approval:** a person with the Operations role

## What it means

The customer paid, but the 15 minutes were over and the bags may have been sold to somebody else. The order stays `EXPIRED`.

## Steps

1. Find the payment at the provider with the event id in the evidence.
2. Refund the full amount.
3. Write to the customer, who can order again.
4. Write the refund reference in the note, and approve. The incident closes: there is nothing to compare in the ERP.

## Never

- Revive the expired order. Its stock is no longer reserved.
