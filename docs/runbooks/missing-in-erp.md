# Paid order is missing in the ERP

**Type:** `missing_in_erp` · **Severity:** High · **Approval:** none, automatic

## What it means

An order was paid more than 30 minutes ago and the ERP has no order with its number.

## Steps

1. The system queues the order again. Sending searches first, so it cannot create a duplicate.
2. If the incident stays open, look at the ERP status on the Control Desk overview. An unavailable ERP explains it.
3. When the ERP answers again, approve the repair to try once more.
4. The worker compares again. The incident closes only if the difference is gone. Otherwise it opens again with the new evidence.

## Never

- Type the order into the ERP by hand. That is how duplicates start.
