# The ERP is ahead of the shop

**Type:** `status_drift` · **Severity:** Low · **Approval:** none, automatic

## What it means

The ERP shipped or billed an order and the shop has not noticed yet.

## Steps

1. The system refreshes the status from the ERP.
2. The worker compares again. The incident closes only if the difference is gone. Otherwise it opens again with the new evidence.

## Never

- Move the shop order by hand.
