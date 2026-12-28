# A second payment for the same order

**Type:** `second_payment` · **Severity:** High · **Approval:** a person with the Operations role

## What it means

A different payment event arrived for an order that was already paid. The same event delivered twice does not open an incident.

## Steps

1. Check at the provider that both payments are real.
2. Refund the second one.
3. Write the refund reference in the note, and approve.

## Never

- Refund the first payment. The order depends on it.
