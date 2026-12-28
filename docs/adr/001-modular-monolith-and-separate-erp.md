# ADR-001: modular monolith for the shop, separate service for the ERP

**Decision.** The shop and Control Desk are one Laravel application with enforced modules. The ERP is a separate service with its own codebase and database.

**Why.** The team is small, so splitting the shop would add operations without benefit. The ERP represents a system owned by someone else, and only a real network boundary exposes the problems worth solving: latency, lost responses and formats we do not control.

**Consequence.** Any shortcut between the two, such as a shared table, would invalidate the project.
