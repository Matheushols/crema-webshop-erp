# ADR-002: an ERP simulator based on SAP S/4HANA

**Decision.** Follow the structure of the public SAP OData V2 APIs instead of inventing a format.

**Why.** It is familiar to the market, and its conventions are a realistic challenge.

**Alternatives.** Running an open source ERP such as Odoo Community or ERPNext would be a real system, but heavier, and harder to make fail on demand. Static mocks cannot hold state across a document flow.

**Consequence.** The similarity is limited and documented. It is not proof of compatibility.
