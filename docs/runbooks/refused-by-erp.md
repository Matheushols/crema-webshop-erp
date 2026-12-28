# The ERP refused the order

**Type:** `refused_by_erp` · **Severity:** High · **Approval:** a person with the Operations role

## What it means

The ERP answered `400`. Sending the same order again would be refused again, so the shop stopped.

## Steps

1. Read the code and message in the evidence. `CREMA/010` means that the material does not exist in the ERP.
2. Correct the cause in the ERP, such as a missing product.
3. Write in the note what was corrected, and approve. The order is queued again.
4. The worker compares again. The incident closes only if the difference is gone. Otherwise it opens again with the new evidence.

## Never

- Approve without correcting the cause.
