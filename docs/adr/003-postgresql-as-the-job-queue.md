# ADR-003: PostgreSQL as the job queue

**Decision.** Use Laravel's database queue and an outbox table.

**Why.** The volume is low, and the outbox row must be saved in the same transaction as the payment. A broker would be one more service to run.

**Revisit when** jobs reach hundreds per second.
