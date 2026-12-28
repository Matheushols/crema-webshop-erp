# Order exists more than once in the ERP

**Type:** `duplicate_in_erp` · **Severity:** Critical · **Approval:** a person with the Operations role

## What it means

Two or more active ERP orders have the same shop order number. Without a repair, the customer receives the goods twice.

## Steps

1. Open the incident and compare the ERP orders in the evidence.
2. In the ERP console, check whether one of them already has a delivery. If so, keep that one.
3. Otherwise keep the lowest number: the shop created it first.
4. Choose the order to keep and approve. The items of the others are rejected with reason `61`.
5. The worker compares again. The incident closes only if the difference is gone. Otherwise it opens again with the new evidence.

## Never

- Reject both orders.
- Approve while a delivery of the order to reject is in progress. Reverse that delivery first.
