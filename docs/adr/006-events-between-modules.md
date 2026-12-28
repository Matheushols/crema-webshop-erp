# ADR-006: modules react to each other through contracts

**Decision.** A module uses only the `Contracts` namespace of another module. When something happens that a later module cares about, the earlier one raises an event from its own contracts: `OrderPaid` makes ErpIntegration write the outbox row, and `ExportStopped` and `UnexpectedPayment` make the Control Desk open an incident.

**Why.** Payments must not know that an ERP exists. If it wrote the outbox itself, it would depend on ErpIntegration, which already depends on Ordering.

**Consequence.** The listeners run synchronously, inside the transaction of the payment. If one fails, the payment is not saved and the provider sends the event again. They must stay short and must never call another system.
