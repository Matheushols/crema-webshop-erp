# Crema: a webshop, a simulated ERP and control over AI-assisted development

Crema is a webshop for a fictional coffee roaster, connected to an ERP through an API. It also includes a **Control Desk**: the place where the team versions its AI prompts, tests what those prompts produce, tracks their cost and finds disagreements between the shop and the ERP.

**The ERP is simulated.** It is a separate service with its own code and data, designed based on SAP S/4HANA. What it reproduces, and what it does not, is described in [`erp-simulator/README.md`](erp-simulator/README.md).

**Tech stack:** PHP 8.4, Laravel, Slim, PostgreSQL, SQLite, JavaScript, Pest, PHPStan, Deptrac, Docker Compose. Everything is free, open source and runs locally.

**Repository:** `crema-webshop-erp`

**Status:** implemented and running locally. What the implementation changed or added is listed in [section 21](#21-what-the-implementation-changed). Company, people, prices and costs are fictional.

---

## Demo

![A customer orders coffee, the ERP loses its answer, somebody enters the order twice, and the Control Desk repairs it](docs/demo/demo.gif)

[Download it as a video](docs/demo/demo.mp4?raw=true) (MP4, 3 MB, 85 seconds) for sharper text. One order goes through the shop and the ERP while two things go wrong:

1. **The ERP saves the order and loses its own answer.** The shop asks before it tries again, finds the order and creates no duplicate.
2. **Somebody enters the same order into the ERP again.** The comparison between the two systems finds it, a person approves the repair, and the duplicate is cancelled.

Then the order ships, and the customer sees it completed. The last scene shows a prompt version that passed 9 of 10 cases and was still rejected, because it failed a critical one.

This is the real application, recorded in a browser. Only the waiting times were cut. The company, the ERP, the payments and the AI answers are simulated.

---

## Contents

1. [The problem](#1-the-problem)
2. [Scope](#2-scope)
3. [Requirements](#3-requirements)
4. [Business rules](#4-business-rules)
5. [Architecture](#5-architecture)
6. [Integration with the ERP](#6-integration-with-the-erp)
7. [Control Desk](#7-control-desk)
8. [Quality gate](#8-quality-gate)
9. [Reconciliation and runbooks](#9-reconciliation-and-runbooks)
10. [Quality attributes](#10-quality-attributes)
11. [Architecture decisions](#11-architecture-decisions)
12. [Repository structure](#12-repository-structure)
13. [Life cycles](#13-life-cycles)
14. [Worked example](#14-worked-example)
15. [Security and privacy](#15-security-and-privacy)
16. [Tests](#16-tests)
17. [Running with Docker](#17-running-with-docker)
18. [Conventions](#18-conventions)
19. [Branches and validation](#19-branches-and-validation)
20. [Implementation plan](#20-implementation-plan)
21. [What the implementation changed](#21-what-the-implementation-changed)
22. [References](#22-references)

---

## 1. The problem

A company is replacing rented webshop and ERP software with its own, and an AI assistant writes much of the code. That brings speed, and four problems:

| Problem | What it looks like |
|---|---|
| **Plausible code that is wrong** | The change works in the demo and creates duplicate orders in production |
| **Prompts nobody controls** | Each developer has a different version, and nobody knows which one produced a change |
| **Costs nobody can explain** | The bill grows, but not the amount of accepted work |
| **Two systems that drift apart** | The shop says one thing, the ERP says another, and customers find out first |

Crema answers with an extra point of control that relies on evidence: tests, measurements and comparisons between systems.

---

## 2. Scope

### Included

- **Storefront:** catalogue, cart, checkout, simulated payment, order tracking.
- **ERP integration:** stock and order status in, sales orders out.
- **ERP simulator:** a separate service with its own console.
- **Control Desk:** prompt registry, evaluations, costs, reconciliation, incidents.
- **Quality gate:** automatic checks that every change must pass, whoever or whatever wrote it.

### Not included

| Item | Reason |
|---|---|
| A real payment provider | Payments are simulated with signed webhooks |
| Tax calculation and accounting | Depends on the country. All amounts are net |
| Automatic merging of AI-generated code | A person always approves |
| A production-grade ERP | The ERP side is a simulator |

---

## 3. Requirements

| ID | Requirement | Module |
|---|---|---|
| FR01 | Browse products with price and availability | Catalog |
| FR02 | Place an order and pay | Ordering, Payments |
| FR03 | Send each paid order to the ERP exactly once | ErpIntegration |
| FR04 | Keep selling while the ERP is unavailable | ErpIntegration |
| FR05 | Show the order status, following the ERP | Ordering |
| FR06 | Version prompts and require an evaluation before activation | ControlDesk |
| FR07 | Record tokens, cost, duration and result of every AI run | ControlDesk |
| FR08 | Block changes that break tests or architecture rules | Quality gate |
| FR09 | Compare the shop with the ERP and open incidents | ControlDesk |
| FR10 | Repair incidents by following a runbook, with an audit trail | ControlDesk |

---

## 4. Business rules

### Shop

- **BR01: the ERP owns stock.** The shop keeps a copy and never edits it.
- **BR02: availability.** Available = ERP stock − shop orders paid or reserved that the ERP has not yet issued.
- **BR03: reservation.** Checkout reserves the items for 15 minutes.
- **BR04: price is fixed at checkout.** Later catalogue changes do not affect the order.
- **BR05: one payment, one effect.** The same payment event may arrive many times and is processed once.
- **BR06: one shop order, one ERP order.** The shop's order number travels as the customer reference.

### Control Desk

- **BR07: prompt versions are immutable.** Any edit creates a new version.
- **BR08: no evaluation, no activation.** A version becomes active only after passing its evaluation set.
- **BR09: critical cases are absolute.** One failed critical case blocks the version, whatever the average score or cost.
- **BR10: the cost that matters is cost per accepted result.** Total spend divided by results that passed the gate.
- **BR11: people approve.** Neither AI output nor a repair with financial effect is applied without a named approver.

---

## 5. Architecture

### 5.1 Topology

```mermaid
flowchart LR
    customer([Customer])
    operator([Shop operator])
    erpteam([ERP operator])

    subgraph crema [Crema application]
        web["shop<br/>storefront and Control Desk<br/>Laravel"]
        worker["worker<br/>queue and scheduler"]
        pg[("PostgreSQL<br/>data and job queue")]
    end

    subgraph erpside [ERP side, separate service]
        erp["erp<br/>simulated API based on SAP S/4HANA<br/>Slim"]
        sqlite[("SQLite")]
        console["ERP console"]
    end

    gate["quality gate<br/>on demand, no network"]
    ai["AI provider<br/>recorded, Ollama or Claude"]

    customer --> web
    operator --> web
    web --> pg
    worker --> pg
    worker -->|"HTTP, OData style"| erp
    erp --> sqlite
    erpteam --> console --> sqlite
    worker -.-> ai
    gate -.->|"results, imported by a host script"| web
```

The storefront never calls the ERP while a customer waits. Only the worker does, so a slow ERP cannot slow the shop down.

### 5.2 Modules

The application is a **modular monolith**: one deployment, with boundaries checked on every build.

| Module | Responsibility | May depend on |
|---|---|---|
| `Catalog` | Products, prices, availability | — |
| `Ordering` | Cart, checkout, orders, reservations | `Catalog` |
| `Payments` | Payment webhooks | `Ordering` |
| `ErpIntegration` | Outbox, ERP client, stock copy | `Catalog`, `Ordering` |
| `ControlDesk` | Prompts, evaluations, costs, reconciliation, incidents | `Ordering`, `ErpIntegration` |

Modules use only each other's `Contracts` namespace.

### 5.3 Domain model

```mermaid
classDiagram
    direction LR

    class Order {
        +string number
        +Money total
        +OrderStatus status
        +markPaid(PaymentId)
        +markSentToErp(string erpOrder)
    }
    class OrderLine {
        +Sku sku
        +int quantity
        +Money unitPrice
    }
    class PaymentEvent {
        +string providerEventId
        +string orderNumber
        +Money amount
    }
    class OutboxMessage {
        +string orderNumber
        +int attempts
        +OutboxStatus status
    }
    class Prompt {
        +string key
        +PromptKind kind
    }
    class PromptVersion {
        +int version
        +string body
        +PromptStatus status
    }
    class EvaluationCase {
        +string name
        +bool critical
    }
    class EvaluationRun {
        +int passed
        +int total
        +bool criticalFailure
        +decimal cost
    }
    class Discrepancy {
        +DiscrepancyType type
        +string orderNumber
        +string sku
    }
    class Incident {
        +Severity severity
        +IncidentStatus status
        +string approvedBy
    }

    Order "1" *-- "1..*" OrderLine
    PaymentEvent ..> Order : pays
    Order "1" --> "0..1" OutboxMessage
    Prompt "1" *-- "1..*" PromptVersion
    Prompt "1" --> "1..*" EvaluationCase
    PromptVersion "1" --> "*" EvaluationRun
    Discrepancy "1" --> "1" Incident
    Discrepancy ..> Order
```

### 5.4 Database

```mermaid
erDiagram
    PRODUCTS ||--o{ ORDER_LINES : sold_as
    PRODUCTS ||--o| ERP_STOCK : mirrored_by
    ORDERS ||--|{ ORDER_LINES : contains
    ORDERS ||--o{ PAYMENT_EVENTS : receives
    ORDERS ||--o| ERP_OUTBOX : exports
    PROMPTS ||--|{ PROMPT_VERSIONS : has
    PROMPTS ||--|{ EVALUATION_CASES : tested_by
    PROMPT_VERSIONS ||--o{ AI_RUNS : used_in
    RECONCILIATION_RUNS ||--o{ DISCREPANCIES : finds
    DISCREPANCIES ||--|| INCIDENTS : opens

    PRODUCTS {
        varchar sku PK
        varchar name
        numeric price
    }
    ERP_STOCK {
        varchar sku PK,FK
        int quantity
        timestamptz synced_at
    }
    ORDERS {
        varchar number PK
        varchar status
        numeric items_total
        numeric shipping_total
        timestamptz reserved_until
        varchar erp_sales_order
    }
    ORDER_LINES {
        varchar order_number PK,FK
        varchar sku PK,FK
        int quantity
        numeric unit_price
    }
    PAYMENT_EVENTS {
        varchar provider_event_id PK
        varchar order_number FK
        numeric amount
        timestamptz received_at
    }
    ERP_OUTBOX {
        varchar order_number PK,FK
        varchar status
        int attempts
        text last_error
        timestamptz next_attempt_at
    }
    PROMPTS {
        varchar key PK
        varchar kind
        int active_version
    }
    PROMPT_VERSIONS {
        varchar prompt_key PK,FK
        int version PK
        text body
        varchar status
        varchar author
    }
    EVALUATION_CASES {
        varchar prompt_key PK,FK
        varchar name PK
        boolean critical
    }
    AI_RUNS {
        uuid id PK
        varchar prompt_key FK
        int version FK
        varchar case_name
        varchar model
        int input_tokens
        int output_tokens
        numeric cost
        int duration_ms
        varchar result
    }
    RECONCILIATION_RUNS {
        uuid id PK
        timestamptz started_at
        int orders_checked
    }
    DISCREPANCIES {
        uuid id PK
        uuid run_id FK
        varchar type
        varchar reference
        jsonb evidence
    }
    INCIDENTS {
        uuid id PK
        uuid discrepancy_id FK
        varchar severity
        varchar status
        varchar approved_by
        text resolution
    }
```

Two primary keys do much of the protection: `PAYMENT_EVENTS.provider_event_id` enforces BR05 and `ERP_OUTBOX.order_number` prevents a second export of the same order from being queued (BR06).

---

## 6. Integration with the ERP

### 6.1 From payment to ERP order

```mermaid
sequenceDiagram
    autonumber
    participant P as Payment provider
    participant S as shop
    participant DB as PostgreSQL
    participant W as worker
    participant E as erp

    P->>S: payment.succeeded (signed)
    S->>DB: one transaction: payment event, order paid, outbox row
    S-->>P: 200
    P->>S: same event again
    S->>DB: event already exists, nothing changes
    S-->>P: 200
    W->>DB: take outbox row (locked)
    W->>E: search PurchaseOrderByCustomer = CR-2027-000412
    E-->>W: no results
    W->>E: POST A_SalesOrder
    E--xW: connection lost after saving
    Note over W: result unknown: retry later
    W->>E: search again
    E-->>W: sales order 50412
    W->>DB: order SENT_TO_ERP, 50412
```

### 6.2 Why search before creating

After a timeout, the shop cannot know whether the ERP saved the order. Retrying blindly risks a duplicate, and giving up risks a lost sale. Searching by customer reference resolves the doubt.

This is not perfect protection: the ERP does not enforce uniqueness, so someone could still key in the same order by hand. That is why [reconciliation](#9-reconciliation-and-runbooks) exists.

### 6.3 Webhook handler

```php
final readonly class RecordPayment
{
    public function __construct(private ConnectionInterface $db) {}

    /** Safe to call any number of times with the same event (BR05). */
    public function handle(PaymentSucceeded $event): PaymentOutcome
    {
        return $this->db->transaction(function () use ($event): PaymentOutcome {
            $inserted = $this->db->table('payment_events')->insertOrIgnore([
                'provider_event_id' => $event->id,
                'order_number' => $event->orderNumber,
                'amount' => $event->amount,
                'received_at' => $event->receivedAt,
            ]);

            if ($inserted === 0) {
                return PaymentOutcome::AlreadyProcessed;
            }

            $order = Order::query()->lockForUpdate()->findOrFail($event->orderNumber);
            $order->markPaid($event);
            $order->save();

            // The primary key is the order number: a second export cannot be queued (BR06).
            $this->db->table('erp_outbox')->insertOrIgnore([
                'order_number' => $order->number,
                'status' => OutboxStatus::Pending->value,
                'attempts' => 0,
                'next_attempt_at' => $event->receivedAt,
            ]);

            return PaymentOutcome::Recorded;
        });
    }
}
```

`markPaid` refuses an event whose amount differs from the order total, which rolls back the whole transaction.

### 6.4 Sending the order

```php
final readonly class SendOrderToErp
{
    public function __construct(private ErpGateway $erp) {}

    public function handle(OrderForErp $order): ErpOrderNumber
    {
        // A previous attempt may have succeeded without us receiving the answer.
        $existing = $this->erp->findOrdersByReference($order->number);

        return match (count($existing)) {
            0 => $this->erp->createSalesOrder($order),
            1 => $existing[0],
            default => throw new DuplicateErpOrders($order->number, $existing),
        };
    }
}
```

### 6.5 Failure policy

| Situation | Action |
|---|---|
| Timeout, dropped connection, `503` | Retry after 1, 5, 15 and 60 minutes, then hourly |
| `403` with `x-csrf-token: Required` | Renew the token and retry once immediately |
| `400` business error | Stop and open an incident: repeating will not help |
| More than one order with the reference | Stop and open a critical incident |
| ERP unavailable for over 30 minutes | Keep selling, limited to the last known stock, and show a warning in the Control Desk |

---

## 7. Control Desk

### 7.1 Prompt registry

There are two kinds of prompt:

| Kind | Example | How its output is evaluated |
|---|---|---|
| `build` | "Implement a change in the Payments module" | The resulting patch goes through the quality gate in a disposable copy of the repository |
| `runtime` | "Write a product description from these facts" | Automatic checks: length, required facts, no invented origin or certification |

Each version records its author, the reason for the change, the model and the evaluation results. Prompts live as files in the repository and are imported into the registry, so they are reviewed like code.

### 7.2 What a good build prompt contains

```markdown
# Task
{{ task }}

# Context
- Module: {{ module }}. Read its Contracts folder first.
- Business rules that apply: {{ rules }}

# Constraints
- Webhooks and jobs may run more than once. Repeating them must not change the result.
- Never call the ERP from a web request. Use the outbox.
- Do not change files outside {{ module }} and its tests.

# Done when
- A test proves the behaviour, including the repeated call.
- `composer gate` passes.
- You list anything you were unsure about.
```

The constraints come from real failures. Every incident caused by generated code should add a constraint, an evaluation case, or both.

### 7.3 Providers

| Provider | Cost | Use |
|---|---|---|
| `recorded` (default) | None | Replays stored responses. Makes tests and demos repeatable |
| `ollama` (optional profile) | None | A local open model |
| `anthropic` (optional) | Paid, with your own key | The Claude API |

By default, evaluations of `build` prompts replay recorded patches together with their recorded gate results. A live evaluation is started from the host with `scripts/evaluate-live.sh`: it asks the provider for a patch, runs it through the gate container and imports the result. The application itself never gets permission to start containers.

Model names and token prices are configuration, because both change. The registry stores the price used in each run, so old reports stay correct.

### 7.4 Cost

Reports group cost by prompt, version, model and result. The main metric is BR10, cost per accepted result, because a cheap run that has to be repeated is not cheap.

A monthly budget triggers a warning at 80% and stops evaluation runs at 100%. Storefront features then fall back to stored text, so the shop itself is not affected.

---

## 8. Quality gate

`composer gate` runs the same checks on a laptop, in CI and in prompt evaluations:

| Step | Tool | Catches |
|---|---|---|
| Style | Pint | Noise in reviews |
| Types | PHPStan with Larastan | Wrong calls, missing cases |
| Boundaries | Deptrac | A module reaching into another |
| Behaviour | Pest | Broken business rules |
| ERP contract | Pest against the simulator | Requests the ERP would refuse |
| Invariants | Pest with repeated and reordered events | Duplicates, negative availability |

Dependencies are checked in a separate CI job, because `composer audit` needs the network. That job also refuses licences that are not on the allowed list.

An invariant test describes what must always hold, whatever the implementation:

```php
it('exports an order once, however many times the payment event arrives', function (int $deliveries) {
    $order = placeOrder(lines: ['ESP-HOUSE-250' => 2, 'FIL-ETHIO-1000' => 1]);

    foreach (range(1, $deliveries) as $ignored) {
        deliverPaymentWebhook($order, eventId: 'evt_1');
        runWorker();
    }

    expect(erpOrdersFor($order))->toHaveCount(1);
})->with([1, 2, 5]);
```

Boundaries are declared, not remembered:

```yaml
# Boundaries are declared, not remembered. Modules use only each other's Contracts.
deptrac:
  paths: [./app, ./modules]
  analyser:
    types: [class, class_superglobal, use, function_call]
  layers:
    - { name: Support, collectors: [{ type: directory, value: app/(Support|Auth)/.* }] }
    - { name: App, collectors: [{ type: directory, value: app/(?!Support|Auth).* }] }
    - { name: CatalogContracts, collectors: [{ type: directory, value: modules/Catalog/Contracts/.* }] }
    - { name: Catalog, collectors: [{ type: directory, value: modules/Catalog/(?!Contracts/).* }] }
    - { name: OrderingContracts, collectors: [{ type: directory, value: modules/Ordering/Contracts/.* }] }
    - { name: Ordering, collectors: [{ type: directory, value: modules/Ordering/(?!Contracts/).* }] }
    - { name: PaymentsContracts, collectors: [{ type: directory, value: modules/Payments/Contracts/.* }] }
    - { name: Payments, collectors: [{ type: directory, value: modules/Payments/(?!Contracts/).* }] }
    - { name: ErpIntegrationContracts, collectors: [{ type: directory, value: modules/ErpIntegration/Contracts/.* }] }
    - { name: ErpIntegration, collectors: [{ type: directory, value: modules/ErpIntegration/(?!Contracts/).* }] }
    - { name: ControlDeskContracts, collectors: [{ type: directory, value: modules/ControlDesk/Contracts/.* }] }
    - { name: ControlDesk, collectors: [{ type: directory, value: modules/ControlDesk/(?!Contracts/).* }] }
  ruleset:
    Support: []
    App: [Support, CatalogContracts, OrderingContracts, PaymentsContracts, ErpIntegrationContracts, ControlDeskContracts]
    CatalogContracts: [Support]
    Catalog: [Support, CatalogContracts]
    OrderingContracts: [Support]
    Ordering: [Support, OrderingContracts, CatalogContracts]
    PaymentsContracts: [Support]
    Payments: [Support, PaymentsContracts, OrderingContracts]
    ErpIntegrationContracts: [Support, OrderingContracts]
    ErpIntegration: [Support, ErpIntegrationContracts, CatalogContracts, OrderingContracts]
    ControlDeskContracts: [Support]
    ControlDesk: [Support, ControlDeskContracts, OrderingContracts, ErpIntegrationContracts]
```

Generated code is untrusted until it passes. The gate runs in a container with no network, no secrets and no access to the running shop. Changes to the gate itself, its tests or its configuration always need a human review, so that code cannot pass by weakening its own checks.

---

## 9. Reconciliation and runbooks

Every 15 minutes, the worker compares recent orders and stock with the ERP. The comparison uses the ERP API only, never its database.

| Type | Condition | Severity | Runbook |
|---|---|---|---|
| `missing_in_erp` | Paid more than 30 minutes ago, no ERP order | High | Queue it again. Safe to automate, because sending searches first |
| `duplicate_in_erp` | More than one active ERP order with the same reference | Critical | A person chooses which to keep. The others have their items rejected |
| `refused_by_erp` | The ERP answered `400` to an order | High | Correct the cause, then queue it again |
| `late_payment` | Paid after the reservation expired | High | Refund at the provider and record the reference |
| `second_payment` | Another payment event for a paid order | High | Refund at the provider and record the reference |
| `amount_mismatch` | Item totals differ | High | Investigate. Never adjusted automatically |
| `status_drift` | The ERP is ahead of the shop | Low | Refresh the status. Automatic |
| `stock_drift` | The shop's copy differs from the ERP after a refresh | Medium | Look for a movement that did not come from the shop |

Orders touched in the last 5 minutes are skipped, because they may still be in progress.

An incident stores the evidence as it was found, the approver, the action and the result of a new comparison. It closes only when that comparison comes back clean.

---

## 10. Quality attributes

| Attribute | Scenario | Measure |
|---|---|---|
| **Integrity** | The payment provider repeats an event and the ERP drops a response | Exactly one ERP order |
| **Availability** | The ERP is down for 2 hours | Checkout keeps working. All orders are sent within 10 minutes of its return |
| **Performance** | A customer opens a product page | 95% under 200 ms, with no ERP call |
| **Detectability** | An order is duplicated by hand in the ERP | Incident open within 20 minutes |
| **Modifiability** | The simulator is replaced by another ERP | Changes only in `ErpIntegration` |
| **Cost control** | A prompt version becomes more expensive | Visible before activation |
| **Footprint** | The default environment is idle | Under 600 MB of memory |

Measured on 27 December 2026, on one Windows 11 computer with Docker Desktop:

| Attribute | Result |
|---|---|
| Footprint | 222 MiB at the highest of six samples in a minute (`scripts/measure-idle-memory.sh`) |
| Performance | Product page: 95% under 45 ms over 60 requests to `127.0.0.1:8080`, one at a time |
| Integrity, availability, detectability | Covered by T01, T03, T04 and T14 |

On Windows, `localhost` added about 240 ms to every request in the same test. `127.0.0.1` did not.

---

## 11. Architecture decisions

### ADR-001: modular monolith for the shop, separate service for the ERP

**Decision.** The shop and Control Desk are one Laravel application with enforced modules. The ERP is a separate service with its own codebase and database.

**Why.** The team is small, so splitting the shop would add operations without benefit. The ERP represents a system owned by someone else, and only a real network boundary exposes the problems worth solving: latency, lost responses and formats we do not control.

**Consequence.** Any shortcut between the two, such as a shared table, would invalidate the project.

### ADR-002: an ERP simulator based on SAP S/4HANA

**Decision.** Follow the structure of the public SAP OData V2 APIs instead of inventing a format.

**Why.** It is familiar to the market, and its conventions are a realistic challenge.

**Alternatives.** Running an open source ERP such as Odoo Community or ERPNext would be a real system, but heavier, and harder to make fail on demand. Static mocks cannot hold state across a document flow.

**Consequence.** The similarity is limited and documented. It is not proof of compatibility.

### ADR-003: PostgreSQL as the job queue

**Decision.** Use Laravel's database queue and an outbox table.

**Why.** The volume is low, and the outbox row must be saved in the same transaction as the payment. A broker would be one more service to run.

**Revisit when** jobs reach hundreds per second.

### ADR-004: recorded AI responses by default

**Decision.** The project runs without an AI account. Real providers are optional.

**Why.** Reviewers can reproduce the results at no cost, and tests do not depend on a model that changes.

**Consequence.** Recorded results prove that the control process works. They say nothing about how good a current model is.

### ADR-005: critical cases block regardless of score

**Decision.** Averages never compensate for a critical failure (BR09).

**Why.** Nine correct answers do not make up for a duplicate order.

### ADR-006: modules react to each other through contracts

**Decision.** A module uses only the `Contracts` namespace of another module. When something happens that a later module cares about, the earlier one raises an event from its own contracts: `OrderPaid` makes ErpIntegration write the outbox row, and `ExportStopped` and `UnexpectedPayment` make the Control Desk open an incident.

**Why.** Payments must not know that an ERP exists. If it wrote the outbox itself, it would depend on ErpIntegration, which already depends on Ordering.

**Consequence.** The listeners run synchronously, inside the transaction of the payment. If one fails, the payment is not saved and the provider sends the event again. They must stay short and must never call another system.

---

## 12. Repository structure

```
crema-webshop-erp/
├── README.md
├── docker-compose.yml
├── .env.example
├── shop/                          Laravel application
│   ├── modules/
│   │   ├── Catalog/
│   │   ├── Ordering/
│   │   ├── Payments/
│   │   ├── ErpIntegration/        ErpGateway, OData client, outbox, stock sync
│   │   └── ControlDesk/           prompts, evaluations, costs, reconciliation, incidents
│   ├── prompts/                   one folder per prompt, one file per version
│   ├── evaluations/               cases and recorded responses
│   ├── tests/                     Unit, Feature, Contract, Invariants, Concurrency
│   ├── deptrac.yaml
│   ├── phpstan.neon
│   └── Dockerfile
├── erp-simulator/                 separate service, with its own README
├── scripts/                       live evaluation, PostgreSQL tests, memory, licences
└── docs/
    ├── adr/
    └── runbooks/
```

---

## 13. Life cycles

### Order

```mermaid
stateDiagram-v2
    [*] --> RESERVED: checkout
    RESERVED --> EXPIRED: 15 minutes without payment
    RESERVED --> PAID: payment event
    PAID --> SENT_TO_ERP: ERP order confirmed
    SENT_TO_ERP --> SHIPPED: goods issue posted
    SHIPPED --> COMPLETED: billing document created
    EXPIRED --> [*]
    COMPLETED --> [*]
```

A payment that arrives after expiry is recorded and opens an incident, because money was received for a released reservation.

### Prompt version

```mermaid
stateDiagram-v2
    [*] --> DRAFT
    DRAFT --> EVALUATING: run cases
    EVALUATING --> APPROVED: score reached, no critical failure
    EVALUATING --> REJECTED: score too low or critical failure
    APPROVED --> ACTIVE: a person activates it
    ACTIVE --> RETIRED: another version is activated
    RETIRED --> ACTIVE: rollback
    REJECTED --> [*]
```

### Incident

```mermaid
stateDiagram-v2
    [*] --> OPEN
    OPEN --> REPAIRING: runbook approved
    REPAIRING --> RESOLVED: new comparison is clean
    REPAIRING --> OPEN: difference remains
    RESOLVED --> [*]
```

---

## 14. Worked example

### 14.1 Tuesday, 9 March 2027: roasting

The ERP operator roasts 60 kg of green coffee in the simulator's console.

| Step | Calculation | Result |
|---|---|---|
| Green coffee used (`261`) | | 60 kg |
| After 15% weight loss | 60 × 0.85 | 51 kg |
| Bags of 250 g (`101`) | 51 ÷ 0.25 | **204 bags**, batch `B270309A` |

By Thursday morning, 37 bags have been shipped. The ERP shows 167.

### 14.2 An improved prompt that is worse

The team wants to spend less on the prompt that generates payment changes. Version 4 is shorter, and drops the line about webhooks running more than once. Ten evaluation cases are run on each version, with hypothetical prices of $3 per million input tokens and $15 per million output tokens.

| | v3 (active) | v4 | v5 |
|---|---|---|---|
| Input / output tokens per run | 42,000 / 6,000 | 18,000 / 5,000 | 19,500 / 5,000 |
| Cost per run | $0.2160 | $0.1290 | $0.1335 |
| Cases passed | 6 of 10 | 9 of 10 | 10 of 10 |
| **Cost per accepted result** | **$0.3600** | $0.1433 | **$0.1335** |
| Critical case "repeated payment event" | Passed | **Failed** | Passed |
| Decision | Being replaced | **Rejected** | Activated |

By cost and score, v4 looks like a clear improvement over v3. It is rejected because its code creates two ERP orders when the payment event arrives twice.

Version 5 keeps the shorter context and restores the missing constraint. It costs 63% less per accepted result than v3.

### 14.3 Thursday, 11 March, 10:02: an order and a lost response

A customer buys two bags of House Espresso and one of Ethiopia Filter.

| Item | Amount |
|---|---|
| 2 × House Espresso 250 g at €9.50 | €19.00 |
| 1 × Ethiopia Filter 1 kg | €24.00 |
| Items, as sent to the ERP | **€43.00** |
| Shipping | €4.95 |
| **Paid** | **€47.95** |

The payment provider sends the event twice: one is recorded, the other ignored. The simulator is in `lost_response` mode, so it saves sales order `50412` and drops the connection. One minute later the worker searches by `CR-2027-000412`, finds `50412` and moves on. **There is one order.**

### 14.4 11:20: the duplicate no code could prevent

An ERP operator, unsure whether the order had arrived, keys it in again. The simulator accepts it as `50413`, as it was designed to.

| Time | Event |
|---|---|
| 11:30 | Reconciliation finds two active orders for `CR-2027-000412` and opens a critical incident |
| 11:34 | The shop operator reads the evidence and approves the runbook: keep `50412`, reject the items of `50413` |
| 11:35 | A new comparison is clean. The incident closes |

Without this check, both orders would ship. The ERP would show 163 bags instead of 165, and the company would give away €43.00 in goods at sale price, plus shipping.

### 14.5 What each layer contributed

| Layer | What it stopped |
|---|---|
| Prompt evaluation | The faulty code, before it was written into the product |
| Idempotent design | The repeated event and the lost response |
| Reconciliation | The human error that neither could prevent |

---

## 15. Security and privacy

| Risk | Treatment |
|---|---|
| Forged payment events | Signature and timestamp checked before anything is read |
| A customer reading someone else's order | Orders are always looked up by owner |
| Personal data in the ERP | Only the order number is sent. Name and address stay in the shop |
| Personal data sent to an AI provider | Prompts accept only declared variables. Customer fields are not among them |
| Instructions hidden in data, such as a product review | Data is delimited as data. The model has no tools and its output is validated |
| Generated code running with privileges | The gate has no network and no secrets |
| Leaked credentials | `.env` is ignored by Git. Logs mask authorisation headers and keys |
| Excessive access | Separate roles: catalogue, operations, prompt author, prompt approver |

An author cannot approve their own prompt version.

---

## 16. Tests

| # | Scenario | Expected |
|---|---|---|
| T01 | Same payment event five times | One payment, one export |
| T02 | Two workers take the same outbox row | One sends, the other skips |
| T03 | ERP drops the response after saving | One ERP order after the retry |
| T04 | ERP down for 2 hours | Checkout works, orders sent on return |
| T05 | CSRF token expired | Renewed, one retry |
| T06 | ERP refuses the order with `400` | Incident, no more retries |
| T07 | Two customers buy the last bag at once | One succeeds |
| T08 | Payment amount differs from the order | Refused, nothing saved |
| T09 | Payment after the reservation expired | Recorded, incident opened |
| T10 | Prompt version with 9 of 10, critical failure | Rejected |
| T11 | Activation without an evaluation | Refused |
| T12 | Author approves their own version | Refused |
| T13 | Cost of the v3, v4 and v5 example | $0.3600, $0.1433, $0.1335 |
| T14 | Duplicate order created in the ERP console | Critical incident on the next run |
| T15 | Repair of a duplicate | Items rejected, comparison clean, audit complete |
| T16 | Module imports another module's internals | The gate fails |
| T17 | Patch that edits the gate's own configuration | Flagged for human review |
| T18 | Budget reached | Evaluations stop, the shop keeps working |
| T19 | Idle memory of the default profile | Under 600 MB |

The simulator has its own tests, listed in its README. Contract tests (T03 to T06) run against the simulator over HTTP, never against a mock.

---

## 17. Running with Docker

### 17.1 Containers

| Container | Role | Published on | Memory limit |
|---|---|---|---|
| `shop` | Storefront and Control Desk | `127.0.0.1:8080` | 192 MB |
| `worker` | Queue and scheduler | — | 160 MB |
| `postgres` | Shop data and queue | — | 128 MB |
| `erp` | Simulated ERP: API and console | `127.0.0.1:8090`, `127.0.0.1:8091` | 96 MB |
| `gate` (profile `gate`) | Quality gate, on demand | — | 1 GB |
| `ollama` (profile `ai`) | Local model, optional | — | 6 GB |

### 17.2 `docker-compose.yml`

```yaml
name: crema

x-shop: &shop
  build: { context: ./shop, target: app }
  image: crema-shop
  restart: unless-stopped
  depends_on:
    postgres: { condition: service_healthy }
    migrate: { condition: service_completed_successfully }
  environment: &shop-env
    APP_ENV: local
    APP_KEY: ${APP_KEY}
    APP_URL: http://localhost:8080
    DB_CONNECTION: pgsql
    DB_HOST: postgres
    DB_DATABASE: crema
    DB_USERNAME: ${DB_USERNAME}
    DB_PASSWORD: ${DB_PASSWORD}
    QUEUE_CONNECTION: database
    CACHE_STORE: database
    SESSION_DRIVER: database
    ERP_BASE_URL: http://erp:8080/sap/opu/odata/sap
    ERP_API_USER: ${ERP_API_USER}
    ERP_API_PASSWORD: ${ERP_API_PASSWORD}
    ERP_TIMEOUT_SECONDS: "5"
    PAYMENT_WEBHOOK_SECRET: ${PAYMENT_WEBHOOK_SECRET}
    CONTROL_DESK_PASSWORD: ${CONTROL_DESK_PASSWORD}
    AI_PROVIDER: ${AI_PROVIDER}
    AI_MODEL: ${AI_MODEL}
    AI_MONTHLY_BUDGET: ${AI_MONTHLY_BUDGET:-20.00}
    AI_PRICE_INPUT: ${AI_PRICE_INPUT:-}
    AI_PRICE_OUTPUT: ${AI_PRICE_OUTPUT:-}
    ANTHROPIC_API_KEY: ${ANTHROPIC_API_KEY}

services:
  postgres:
    image: postgres:17-alpine
    command: ["postgres", "-c", "shared_buffers=32MB", "-c", "max_connections=30"]
    environment:
      POSTGRES_DB: crema
      POSTGRES_USER: ${DB_USERNAME}
      POSTGRES_PASSWORD: ${DB_PASSWORD}
    volumes:
      - postgres-data:/var/lib/postgresql/data
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -U ${DB_USERNAME} -d crema"]
      interval: 5s
      timeout: 3s
      retries: 20
    deploy:
      resources:
        limits: { memory: 128m }
    networks: [shop]

  migrate:
    <<: *shop
    command: ["php", "artisan", "migrate", "--seed", "--force"]
    restart: "no"
    healthcheck:
      disable: true
    depends_on:
      postgres: { condition: service_healthy }
    networks: [shop]

  shop:
    <<: *shop
    ports:
      - "127.0.0.1:8080:8080"
    healthcheck:
      test: ["CMD", "curl", "-fsS", "http://localhost:8080/up"]
      interval: 10s
      timeout: 3s
      retries: 12
    deploy:
      resources:
        limits: { memory: 192m }
    networks: [shop]

  worker:
    <<: *shop
    command: ["/app/docker/worker.sh"]
    healthcheck:
      disable: true
    deploy:
      resources:
        limits: { memory: 160m }
    networks: [shop, integration]

  erp:
    build: { context: ./erp-simulator, target: app }
    image: crema-erp
    environment:
      ERP_API_USER: ${ERP_API_USER}
      ERP_API_PASSWORD: ${ERP_API_PASSWORD}
      ERP_CONSOLE_USER: ${ERP_CONSOLE_USER}
      ERP_CONSOLE_PASSWORD: ${ERP_CONSOLE_PASSWORD}
      ERP_DATABASE: /data/erp.sqlite
    volumes:
      - erp-data:/data
    ports:
      - "127.0.0.1:8090:8080"
      - "127.0.0.1:8091:8081"
    healthcheck:
      test: ["CMD", "curl", "-fsS", "http://localhost:8080/health"]
      interval: 10s
      timeout: 3s
      retries: 12
    restart: unless-stopped
    deploy:
      resources:
        limits: { memory: 96m }
    networks: [integration]

  gate:
    build:
      context: ./shop
      target: gate
      additional_contexts:
        simulator: ./erp-simulator
    image: crema-gate
    profiles: [gate]
    network_mode: none
    read_only: true
    tmpfs: [/tmp]
    volumes:
      - ./shop:/source:ro
    deploy:
      resources:
        limits: { memory: 1g }

  ollama:
    image: ollama/ollama:${OLLAMA_VERSION}
    profiles: [ai]
    volumes:
      - ollama-models:/root/.ollama
    deploy:
      resources:
        limits: { memory: 6g }
    networks: [integration]

volumes:
  postgres-data:
  erp-data:
  ollama-models:

networks:
  shop:
  integration:
```

- The `shop` container is not on the `integration` network. It **cannot** reach the ERP, which enforces the rule that only the worker calls it.
- The ERP cannot reach PostgreSQL.
- `gate` has no network. Its image already contains the dependencies and the ERP simulator. It copies the source to `/tmp`, runs the tests with SQLite in memory, and starts the simulator inside the same container for the contract tests. Tests that need PostgreSQL locking (T02 and T07) run in CI, in a separate job, or locally with `sh scripts/test-postgres.sh`.

### 17.3 `shop/Dockerfile`

```dockerfile
FROM dunglas/frankenphp:1-php8.4 AS base
RUN install-php-extensions pdo_pgsql pdo_sqlite bcmath intl pcntl opcache zip
WORKDIR /app
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./

FROM base AS app
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts \
    && php artisan package:discover \
    && php artisan view:cache \
    && mkdir -p /data /config \
    && chown -R www-data:www-data storage bootstrap/cache /data /config
ENV GOMEMLIMIT=96MiB
USER www-data
EXPOSE 8080
CMD ["frankenphp", "run", "--config", "/app/docker/Caddyfile", "--adapter", "caddyfile"]

FROM base AS gate
RUN apt-get update && apt-get install -y --no-install-recommends git && rm -rf /var/lib/apt/lists/*
RUN composer install --no-scripts --no-autoloader --prefer-dist
# The contract tests need the ERP simulator, and the gate has no network to reach it.
COPY --from=simulator . /simulator
RUN rm -rf /simulator/vendor && composer install --working-dir=/simulator --no-dev --prefer-dist
COPY docker/gate.sh /usr/local/bin/gate
RUN chmod +x /usr/local/bin/gate
USER www-data
ENTRYPOINT ["/usr/local/bin/gate"]
```

### 17.4 `.env.example`

```dotenv
# Generate with: docker compose run --rm --no-deps shop php artisan key:generate --show
APP_KEY=
DB_USERNAME=crema
DB_PASSWORD=change-me
PAYMENT_WEBHOOK_SECRET=change-me

ERP_API_USER=SHOP_API
ERP_API_PASSWORD=change-me
ERP_CONSOLE_USER=erp-admin
ERP_CONSOLE_PASSWORD=change-me

# Password of the four fictional Control Desk users: catalogue@, operations@, author@ and approver@crema.test
CONTROL_DESK_PASSWORD=change-me

# recorded (free, default), ollama (free, local) or anthropic (paid, your own key)
AI_PROVIDER=recorded
AI_MODEL=
ANTHROPIC_API_KEY=
# Dollars per month. Evaluations stop when it is used up
AI_MONTHLY_BUDGET=20.00
# Dollars per million tokens of AI_MODEL. Check the current prices of your provider
AI_PRICE_INPUT=
AI_PRICE_OUTPUT=
# Pin a version before using the "ai" profile
OLLAMA_VERSION=latest
```

### 17.5 Try it

```bash
cp .env.example .env            # set the passwords and APP_KEY
docker compose up -d --build --wait shop worker erp

# 1. roast coffee in the ERP
docker compose exec erp php bin/erp roast GRN-BRA-01 ESP-HOUSE-250 --kg=60 --loss=15

# 2. make the ERP lose its next answer
docker compose exec erp php bin/erp failure:set lost_response --service=API_SALES_ORDER_SRV --count=1

# 3. place an order and deliver the payment event twice
docker compose exec shop php artisan demo:order --pay --repeat-event=2

# 4. duplicate the order by hand, as an ERP operator would, then compare
docker compose exec erp php bin/erp order:rekey CR-2027-000412
docker compose exec worker php artisan reconcile:run

# 5. evaluate prompt v4 with the recorded responses: it must be rejected
docker compose exec worker php artisan prompts:evaluate payments-change --prompt-version=4

# 6. run the quality gate
docker compose run --rm --build gate
```

| Address | What |
|---|---|
| `http://localhost:8080` | Storefront |
| `http://localhost:8080/control` | Control Desk. Users `catalogue@`, `operations@`, `author@` and `approver@crema.test`, all with `CONTROL_DESK_PASSWORD` |
| `http://localhost:8091` | ERP console |
| `http://localhost:8090/docs/` | Swagger UI of the ERP API. Authorize with `ERP_API_USER` and `ERP_API_PASSWORD` |

---

## 18. Conventions

| Topic | Rule |
|---|---|
| **Language** | Everything in the repository is in English: documentation, screens, code, comments, commits and pull requests |
| **Licences** | Only free and open source tools. A paid provider may exist as an option, never as a requirement |
| **Local first** | The project runs on one computer, without a cloud account |
| **Low footprint** | Every container has a memory limit. Heavy services stay in optional profiles |
| **Docker** | The default environment starts with one `docker compose` command |
| **ERP** | It stays a separate service. The shop uses only its HTTP API, and its simulated nature is always visible |
| **Secrets** | Never committed. `.env.example` holds placeholders only |
| **Decisions** | A choice that is hard to reverse is recorded as an ADR in `docs/adr/` |
| **Documentation** | A change in behaviour updates the README in the same branch |

---

## 19. Branches and validation

### 19.1 The rule

**`main` contains only what works.** Every new task starts in its own branch and stays there, in validation, until it is proven. Unfinished or unproven work never reaches `main`.

```mermaid
flowchart LR
    main1["main<br/>works"] -->|"new task"| branch["task branch<br/>in progress"]
    branch --> val["in validation<br/>draft pull request"]
    val -->|"problem found"| branch
    val -->|"checks pass and<br/>a person approves"| main2["main<br/>still works"]
    val -->|"idea did not work"| closed["closed, not merged<br/>reason recorded"]
```

### 19.2 Branch names

One task, one branch, always created from an up-to-date `main`.

| Prefix | For | Example |
|---|---|---|
| `feat/` | New behaviour | `feat/erp-sales-orders` |
| `fix/` | Correction | `fix/duplicate-payment-event` |
| `docs/` | Documentation only | `docs/runbook-stock-drift` |
| `chore/` | Tooling, dependencies, CI | `chore/quality-gate` |
| `experiment/` | Trying an idea that may be discarded | `experiment/local-model-evaluation` |

A branch does not mix tasks. If a second problem appears along the way, it gets its own branch.

### 19.3 Workflow

```bash
# start
git switch main && git pull
git switch -c feat/erp-sales-orders

# publish early, as a draft: this is the validation stage
git push -u origin feat/erp-sales-orders
gh pr create --draft --fill

# bring in what reached main in the meantime
git fetch origin && git merge origin/main
```

### 19.4 What allows a branch into `main`

1. The quality gate and the CI jobs pass on the branch, after the latest `main` was merged into it.
2. New behaviour has tests, including repetition and failure cases where they apply.
3. The project starts from scratch with Docker, and the changed flow was tried by hand.
4. Documentation matches the behaviour.
5. The repository owner approves. An AI assistant may open and update the pull request, but does not merge it.

Merges are squashed, so each task becomes one commit that can be reverted alone. The branch is deleted afterwards.

### 19.5 When something goes wrong

| Situation | Action |
|---|---|
| Validation fails | Keep working in the same branch. `main` is not affected |
| The idea does not work | Close the pull request without merging and write down why |
| A problem is found after the merge | Revert the commit in `main` first, then investigate in a `fix/` branch |
| Two branches change the same thing | The first one validated goes in. The other merges `main` and is validated again |

`main` is protected on GitHub: no direct pushes, and the checks are required. The only exception is the first commit, which contains this documentation.

---

## 20. Implementation plan

Each step is one task and one branch. A step starts only when the ones it depends on are in `main`.

| Step | Branch | Delivery | Merged when |
|---|---|---|---|
| 1 | `chore/quality-gate` | Skeleton of both services, Docker, CI and gate | T16, T17 pass |
| 2 | `feat/erp-sales-orders` | ERP: products, stock, sales orders, CSRF, response format | E01 to E03, E08, E11 pass |
| 3 | `feat/erp-goods-movements` | ERP: roasting, deliveries, goods issue, billing | E04 to E07, E10 pass |
| 4 | `feat/erp-console` | ERP: console and failure modes | E09, E12 pass |
| 5 | `feat/shop-checkout` | Shop: catalogue, cart, reservations | T07 passes |
| 6 | `feat/payments-and-erp-export` | Payments, outbox, ERP client | T01 to T06, T08, T09 pass |
| 7 | `feat/reconciliation` | Comparison, incidents, runbooks | T14, T15 pass |
| 8 | `feat/prompt-registry` | Prompts, evaluations, costs | T10 to T13, T18 pass |
| 9 | `feat/worked-example` | Demonstration from start to finish | Section 14 reproduced, T19 measured |

The gate comes first, so that every later branch is validated the same way. The simulator comes before the shop, so that the shop is built against a counterpart that already fails like a real one.

---

## 21. What the implementation changed

| Subject | Difference | Why |
|---|---|---|
| Payment and outbox | Payments raises `OrderPaid`, and ErpIntegration writes the outbox row in the same transaction | See ADR-006. The handler in section 6.3 shows the idea, not the exact code |
| Module boundaries | Modules may use only the `Contracts` of the modules they depend on | Stricter than allowing the whole module |
| `reconcile:run` | Started by hand, it also includes orders touched in the last 5 minutes. `--skip-recent` leaves them out, as the scheduled run does | Otherwise step 4 of section 17.5 would find nothing |
| After an outage | When the ERP answers again after 5 minutes or more, waiting orders are sent at once | With a wait of up to 60 minutes, the 10-minute target would be missed |
| Incidents | Three more types: `refused_by_erp`, `late_payment`, `second_payment` | They need the same evidence, approval and audit trail |
| Database | More tables than section 5.4: order number counter, ERP health, evaluation runs, incident audit trail | |
| Docker images | `zip` was added to the PHP extensions, and Git to the gate image | Composer needs the first, applying a patch needs the second |
| Delivery address | Separate fields, checked per country (Belgium, France, Germany, Luxembourg, Netherlands). Orders from before keep their free text | A parcel does not arrive at an incomplete address. The check covers the format, not whether the address exists |
| Storefront design | Split tiles, a product page with its own band, a cart bar and original SVG illustrations | The first version was too plain. The layout follows the habits of large coffee brands. No logo, photo or text of theirs is used |
| First order | The seeder starts the counter at 411 and the year at 2027 | To reproduce section 14 |
| Recorded responses | Written by hand for section 14 | They are examples, not the output of a model |
| Live providers | `ollama` and `anthropic` are implemented but were never run against a real model | No paid call was made. Try one version before relying on them |
| Live build evaluations | The model sees only the prompt, with no access to the repository | Its patches often will not apply. Repository context is the next step |
| Section 19 | The first version was written in one go, then divided into commits by subject, without the branches of section 20 | From here on, one task and one branch |

---

## 22. References

- NEWMAN, Sam. *Building Microservices*, 2nd ed. O'Reilly, 2021.
- EVANS, Eric. *Domain-Driven Design*. Addison-Wesley, 2003.
- RICHARDSON, Chris. *Microservices Patterns*. Manning, 2018 (transactional outbox, idempotent consumers).
- FORD, N.; PARSONS, R.; KUA, P. *Building Evolutionary Architectures*, 2nd ed. O'Reilly, 2022 (fitness functions).
- BASS, L.; CLEMENTS, P.; KAZMAN, R. *Software Architecture in Practice*, 4th ed. Addison-Wesley, 2021.
- Laravel: https://laravel.com/docs
- Slim: https://www.slimframework.com/docs/
- Pest: https://pestphp.com/docs
- PHPStan: https://phpstan.org/user-guide/getting-started
- Deptrac: https://github.com/deptrac/deptrac
- Claude prompt engineering: https://docs.claude.com/en/docs/build-with-claude/prompt-engineering/overview
- OWASP Top 10 for LLM applications: https://genai.owasp.org/
- SAP Business Accelerator Hub: https://api.sap.com/
