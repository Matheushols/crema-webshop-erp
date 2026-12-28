# Crema ERP Simulator

> **This is a simulated API. There is no real ERP behind it.**
> It is a standalone service that plays the role of the ERP at the other end of the Crema webshop. It stores its own data, enforces basic ERP rules, and lets you control everything it contains from a console.
>
> **It was designed based on SAP S/4HANA.** The service names, entity names, fields, document flow and movement types follow the public SAP OData APIs, so that anyone who has integrated with SAP will recognise them. The sections below state exactly [where it resembles SAP](#where-it-resembles-sap) and [where it differs](#where-it-differs-from-sap).
>
> This project is not affiliated with, endorsed by or certified by SAP SE. It contains no SAP code. SAP and S/4HANA are trademarks of SAP SE, named here only to describe the design reference.

**Status:** implemented. E01 to E12 pass.

---

## Contents

1. [Why it exists](#why-it-exists)
2. [Boundaries](#boundaries)
3. [Where it resembles SAP](#where-it-resembles-sap)
4. [Where it differs from SAP](#where-it-differs-from-sap)
5. [The company behind the data](#the-company-behind-the-data)
6. [Data model](#data-model)
7. [Business rules](#business-rules)
8. [API reference](#api-reference)
9. [The console: controlling what is in the ERP](#the-console-controlling-what-is-in-the-erp)
10. [Failure modes](#failure-modes)
11. [Code structure](#code-structure)
12. [Running it alone](#running-it-alone)
13. [Tests](#tests)
- [Details added during implementation](#details-added-during-implementation)
14. [Replacing it with a real SAP system](#replacing-it-with-a-real-sap-system)
15. [References](#references)

---

## Why it exists

A webshop team rarely gets a free ERP sandbox that can be broken on purpose. This service gives the Crema webshop a realistic counterpart that:

- runs on a laptop, with no licence and no account;
- answers in the format an SAP integration would use, including its awkward parts (CSRF tokens, string decimals, wrapped responses);
- can be filled, inspected and changed by hand, as if you were the ERP team;
- can **fail on demand**, which is where integrations are really tested.

---

## Boundaries

| Rule | How it is enforced |
|---|---|
| The simulator shares nothing with the webshop | Its own codebase, container, dependencies and SQLite database file |
| The webshop reaches it only through the HTTP API | No shared volume, no shared database, no shared PHP classes |
| The webshop never uses the console | The console listens on a separate port with separate credentials |
| Nobody mistakes it for a real system | Every response carries `X-Simulated-System: crema-erp-simulator`, and every console page shows a "SIMULATED ERP" banner |

---

## Where it resembles SAP

### Services and entities

| Business object | SAP OData V2 service | Entity set | In the simulator |
|---|---|---|---|
| Product | `API_PRODUCT_SRV` | `A_Product` | Read |
| Business partner | `API_BUSINESS_PARTNER` | `A_BusinessPartner` | Read |
| Stock by batch | `API_MATERIAL_STOCK_SRV` | `A_MatlStkInAcctMod` | Read |
| Sales order | `API_SALES_ORDER_SRV` | `A_SalesOrder`, `A_SalesOrderItem` | Read, create, reject items |
| Outbound delivery | `API_OUTBOUND_DELIVERY_SRV` | `A_OutbDeliveryHeader`, `A_OutbDeliveryItem` | Read, create, `PostGoodsIssue` |
| Billing document | `API_BILLING_DOCUMENT_SRV` | `A_BillingDocument` | Read |
| Goods movement | `API_MATERIAL_DOCUMENT_SRV` | `A_MaterialDocumentHeader`, `A_MaterialDocumentItem` | Read, create |

### Protocol

| SAP behaviour | Reproduced as |
|---|---|
| Path `/sap/opu/odata/sap/<SERVICE>/<ENTITY>` | Same path layout |
| Basic authentication with a communication user | Same |
| CSRF protection: `GET` with `x-csrf-token: Fetch`, then send the token and the session cookie on writes | Same. A write without a valid token gets `403` with `x-csrf-token: Required` |
| JSON wrapped in `d`, and collections in `d.results` | Same |
| Decimals sent as strings (`"9.50"`) | Same |
| Dates as `/Date(1804550400000)/` | Same |
| Deep insert: an order and its items in one `POST` | Same, through `to_Item` |
| Errors as `error.code` and `error.message.value` | Same shape |
| Query options `$filter`, `$select`, `$expand`, `$top`, `$skip`, `$inlinecount` | A documented subset |

### Organisation and master data

| SAP concept | Example here |
|---|---|
| Sales organisation, distribution channel, division | `CR01`, `10`, `00` |
| Plant and storage location (4 characters) | `RO01`, with `GR01` (green coffee) and `FG01` (finished goods) |
| Material types | `ROH` (raw material), `FERT` (finished product) |
| Batch management (up to 10 characters) | `B270309A` |
| Order type and item category | `OR` (standard order), `TAN` (standard item) |

### Goods movement types

| Type | Meaning | Reversal |
|---|---|---|
| `101` | Goods receipt, for a purchase order or a production order | `102` |
| `261` | Goods issue to a production order | `262` |
| `561` | Initial entry of stock | `562` |
| `601` | Goods issue for an outbound delivery | `602` |
| `701` / `702` | Inventory difference: gain / loss | — |

The reversal follows the SAP convention: movement type plus one.

### Order-to-cash flow

The document chain is the classic SAP Sales and Distribution one:

```mermaid
flowchart LR
    so["Sales order<br/>A_SalesOrder"] --> dl["Outbound delivery<br/>A_OutbDeliveryHeader"]
    dl --> gi["Goods issue<br/>material document, 601"]
    gi --> bd["Billing document<br/>A_BillingDocument"]
```

---

## Where it differs from SAP

These differences are deliberate. Read them before drawing conclusions about how a real SAP system behaves.

| Topic | Real SAP | Simulator |
|---|---|---|
| Scope | Thousands of entities and configurable processes | Seven services, fixed configuration |
| `$metadata`, `$batch`, ETags | Supported | Not implemented. `$batch` returns `501` |
| Fields | Dozens per entity | Only the fields listed in the [API reference](#api-reference) |
| Pricing | Condition technique | Uses the price sent in `NetPriceAmount`, a **simulator-only field** |
| Tax | Tax determination | Out of scope: all amounts are net |
| Credit, availability check (ATP), scheduling | Configurable | A simple check of unrestricted stock at goods issue |
| Finance | Journal entries for each posting | None |
| Billing | Created by billing processes and other APIs | Created automatically after goods issue |
| Authorisations | Roles and communication scenarios | One API user and one console user |
| Production orders | Full manufacturing module | A console action posts the `261` and `101` movements |
| Duplicate customer references | Not rejected by default; a check can be configured | Not rejected. **The caller has to prevent duplicates** |

---

## The company behind the data

A fictional coffee roaster. The seed data contains:

| Material | Type | Unit | Description |
|---|---|---|---|
| `GRN-BRA-01` | `ROH` | `KG` | Green coffee, Brazil |
| `GRN-ETH-01` | `ROH` | `KG` | Green coffee, Ethiopia |
| `ESP-HOUSE-250` | `FERT` | `EA` | House Espresso, 250 g bag |
| `FIL-ETHIO-1000` | `FERT` | `EA` | Ethiopia Filter, 1 kg bag |

Online sales are posted to a single business partner, `10100001` ("Webshop consumers"). The simulator therefore never stores a consumer's name or address: it receives only the shop's order number.

---

## Data model

```mermaid
erDiagram
    PRODUCT ||--o{ STOCK : has
    PRODUCT ||--o{ SALES_ORDER_ITEM : ordered_as
    BUSINESS_PARTNER ||--o{ SALES_ORDER : places
    SALES_ORDER ||--|{ SALES_ORDER_ITEM : contains
    SALES_ORDER ||--o{ DELIVERY : ships_as
    DELIVERY ||--|{ DELIVERY_ITEM : contains
    DELIVERY ||--o| BILLING_DOCUMENT : billed_by
    MATERIAL_DOCUMENT ||--|{ MATERIAL_DOCUMENT_ITEM : contains
    DELIVERY ||--o{ MATERIAL_DOCUMENT : issues

    PRODUCT {
        text product PK
        text product_type
        text base_unit
        text description
    }
    BUSINESS_PARTNER {
        text business_partner PK
        text name
    }
    STOCK {
        text material PK,FK
        text plant PK
        text storage_location PK
        text batch PK
        text quantity
    }
    SALES_ORDER {
        text sales_order PK
        text sales_order_type
        text sold_to_party FK
        text purchase_order_by_customer
        text total_net_amount
        text transaction_currency
        text overall_sd_process_status
        text creation_date
    }
    SALES_ORDER_ITEM {
        text sales_order PK,FK
        text sales_order_item PK
        text material FK
        text requested_quantity
        text net_price_amount
        text rejection_reason
    }
    DELIVERY {
        text delivery_document PK
        text sales_order FK
        text goods_movement_status
    }
    DELIVERY_ITEM {
        text delivery_document PK,FK
        text delivery_item PK
        text material
        text batch
        text quantity
    }
    MATERIAL_DOCUMENT {
        text material_document PK
        text material_document_year PK
        text goods_movement_code
        text delivery_document FK
        text posting_date
    }
    MATERIAL_DOCUMENT_ITEM {
        text material_document PK,FK
        text material_document_item PK
        text goods_movement_type
        text material
        text batch
        text quantity
    }
    BILLING_DOCUMENT {
        text billing_document PK
        text delivery_document FK
        text total_net_amount
    }
```

- Quantities and amounts are stored as decimal text and calculated with BCMath, never with floats.
- `STOCK` is derived: it changes only when a material document is posted, in the same transaction.
- `purchase_order_by_customer` is indexed but **not unique**, on purpose.

Document numbers come from ranges similar to the SAP defaults: deliveries start at `80000000`, billing documents at `90000000` and material documents at `4900000000`.

---

## Business rules

- **ER01: stock changes only through movements.** There is no "set stock" operation. Corrections are posted as `701` or `702`.
- **ER02: no negative stock.** A movement that would make a batch negative is refused.
- **ER03: posted documents are final.** Material documents are never edited or deleted. They are reversed by a new document.
- **ER04: roasting loses weight.** A roast posts `261` for the green coffee and `101` for the finished bags. The default loss is 15%.
- **ER05: oldest batch first.** A delivery picks batches in order of creation.
- **ER06: rejected items are not delivered.** An item with `SalesDocumentRjcnReason` stays in the order but leaves the flow.
- **ER07: overall status.** `A` is not yet processed, `B` partially processed, `C` completely processed.

---

## API reference

Base URL: `http://erp:8080/sap/opu/odata/sap`

To try it in the browser, open Swagger UI at `http://localhost:8090/docs/`. Press **Authorize** with the API user. The page fetches the CSRF token before each write. Its description, `/docs/openapi.json`, lists the entities and fields from the same catalogue that serves them.

### Fetch a CSRF token

```http
GET /sap/opu/odata/sap/API_SALES_ORDER_SRV/A_SalesOrder?$top=1 HTTP/1.1
Authorization: Basic <credentials>
x-csrf-token: Fetch
```

The response brings `x-csrf-token` and a session cookie. Both are required on writes. Tokens expire after 30 minutes.

### Create a sales order

```http
POST /sap/opu/odata/sap/API_SALES_ORDER_SRV/A_SalesOrder HTTP/1.1
Content-Type: application/json
x-csrf-token: <token>
```

```json
{
  "SalesOrderType": "OR",
  "SalesOrganization": "CR01",
  "DistributionChannel": "10",
  "OrganizationDivision": "00",
  "SoldToParty": "10100001",
  "PurchaseOrderByCustomer": "CR-2027-000412",
  "TransactionCurrency": "EUR",
  "to_Item": [
    { "Material": "ESP-HOUSE-250", "RequestedQuantity": "2", "RequestedQuantityUnit": "EA", "NetPriceAmount": "9.50" },
    { "Material": "FIL-ETHIO-1000", "RequestedQuantity": "1", "RequestedQuantityUnit": "EA", "NetPriceAmount": "24.00" }
  ]
}
```

Response `201 Created`:

```json
{
  "d": {
    "SalesOrder": "50412",
    "SalesOrderType": "OR",
    "SoldToParty": "10100001",
    "PurchaseOrderByCustomer": "CR-2027-000412",
    "TotalNetAmount": "43.00",
    "TransactionCurrency": "EUR",
    "OverallSDProcessStatus": "A"
  }
}
```

Item numbers are assigned in steps of ten (`10`, `20`), as in SAP.

### Other operations

| Operation | Request |
|---|---|
| Find an order by the shop's number | `GET API_SALES_ORDER_SRV/A_SalesOrder?$filter=PurchaseOrderByCustomer eq 'CR-2027-000412'&$expand=to_Item` |
| Reject an order item | `PATCH API_SALES_ORDER_SRV/A_SalesOrderItem(SalesOrder='50412',SalesOrderItem='10')` with `SalesDocumentRjcnReason` |
| Read stock of a material | `GET API_MATERIAL_STOCK_SRV/A_MatlStkInAcctMod?$filter=Material eq 'ESP-HOUSE-250' and Plant eq 'RO01'` |
| Create a delivery | `POST API_OUTBOUND_DELIVERY_SRV/A_OutbDeliveryHeader` with the reference order in the items |
| Post the goods issue | `POST API_OUTBOUND_DELIVERY_SRV/PostGoodsIssue?DeliveryDocument='80000000'` |
| Post a goods movement | `POST API_MATERIAL_DOCUMENT_SRV/A_MaterialDocumentHeader` |
| List billing documents | `GET API_BILLING_DOCUMENT_SRV/A_BillingDocument` |

Stock is returned per batch, in `MatlWrhsStkQtyInMatlBaseUnit`. `InventoryStockType` is always `01` (unrestricted use).

`$filter` accepts `eq`, `ge`, `le` and `and` on the documented fields. Anything else returns `400` instead of being ignored, so that the caller never receives a wider result than it asked for.

### Errors

```json
{
  "error": {
    "code": "CREMA/012",
    "message": { "lang": "en", "value": "Batch B270309A has 1 EA in stock. 2 EA requested." }
  }
}
```

| HTTP | Code | Situation |
|---|---|---|
| `400` | `CREMA/001` | Malformed payload or unsupported query option |
| `401` | `CREMA/002` | Wrong credentials |
| `403` | `CREMA/003` | Missing or expired CSRF token |
| `404` | `CREMA/004` | Unknown entity |
| `400` | `CREMA/010` | Unknown material or business partner |
| `400` | `CREMA/012` | Not enough stock |
| `503` | `CREMA/090` | Failure mode active |

The codes use a `CREMA/` prefix so that they are never confused with genuine SAP message classes.

---

## The console: controlling what is in the ERP

`http://localhost:8091`, with its own user and password.

| Screen | What you can do |
|---|---|
| **Dashboard** | Totals, last API calls, active failure mode |
| **Materials and stock** | Create materials, see stock by batch, post corrections (`701`, `702`) |
| **Roasting** | Turn green coffee into finished bags, with the loss percentage |
| **Sales orders** | Follow each order, deliver it, reject items, key in an order by hand, or **re-key an existing order** to create a realistic duplicate |
| **Documents** | Deliveries, material documents and billing documents, linked to each other |
| **API log** | Every request and response, with credentials masked |
| **Failure modes** | Choose what goes wrong, how often and for how long |
| **Reset** | Go back to the seed data |

Console actions post the same documents as the API and follow the same rules. The only exception is **Reset**, which exists because this is a simulator.

---

## Failure modes

| Mode | Effect | What it tests in the caller |
|---|---|---|
| `slow` | Adds latency to each response | Timeouts |
| `unavailable` | Returns `503` | Retries and queueing |
| `lost_response` | **Saves the document, then drops the connection** | Idempotency: a blind retry creates a duplicate |
| `csrf_expired` | Invalidates tokens early | Token renewal |
| `stock_locked` | Refuses goods movements for a while | Handling of temporary business errors |

Each mode has a probability, a target service and an expiry time, so a forgotten setting switches itself off.

```bash
docker compose exec erp php bin/erp failure:set lost_response --service=API_SALES_ORDER_SRV --count=1
```

---

## Code structure

PHP 8.4 with Slim, a small framework that suits a service of this size, and SQLite, which needs no extra container.

```
erp-simulator/
├── README.md
├── composer.json
├── Dockerfile
├── bin/erp                       CLI: seed, reset, roast, failure modes
├── public/
│   ├── api.php                   OData-style API (port 8080)
│   └── console.php               console (port 8081 in the container)
├── src/
│   ├── Domain/                   Stock, SalesOrder, Delivery, GoodsMovement, rules ER01 to ER07
│   ├── Application/              CreateSalesOrder, PostGoodsIssue, RoastBatch, RejectItem
│   ├── OData/                    FilterParser, ResponseEnvelope, DateFormat, CsrfGuard, ErrorResponse
│   ├── Console/                  pages and actions (Twig)
│   ├── FailureModes/             middleware that injects failures
│   └── Persistence/              SQLite repositories, migrations, number ranges
├── seed/                         materials, partners, opening stock
└── tests/
```

`Domain` knows nothing about OData or HTTP. The SAP look lives entirely in `OData` and in the route names.

---

## Running it alone

```bash
cp .env.example .env
docker build -t crema-erp-simulator .
docker run --rm --env-file .env -p 127.0.0.1:8090:8080 -p 127.0.0.1:8091:8081 -v erp-data:/data crema-erp-simulator
```

```bash
curl -s -u "$ERP_API_USER:$ERP_API_PASSWORD" \
  "http://localhost:8090/sap/opu/odata/sap/API_MATERIAL_STOCK_SRV/A_MatlStkInAcctMod?\$filter=Material%20eq%20'ESP-HOUSE-250'"
```

To run it together with the webshop, use the `docker-compose.yml` at the root of the repository.

---

## Tests

| # | Scenario | Expected |
|---|---|---|
| E01 | Write without a CSRF token | `403`, header `x-csrf-token: Required` |
| E02 | Deep insert with two items | One order, items `10` and `20`, total `43.00` |
| E03 | Two orders with the same `PurchaseOrderByCustomer` | Both created (as documented) |
| E04 | Roast 60 kg with 15% loss into 250 g bags | `261` of 60 kg, `101` of 204 bags |
| E05 | Goods issue larger than the stock | `400` `CREMA/012`, nothing posted |
| E06 | Goods issue across two batches | Oldest batch used first |
| E07 | Reversal of `601` | New document `602`, stock restored |
| E08 | Unsupported `$filter` operator | `400`, never an unfiltered list |
| E09 | `lost_response` on order creation | Order saved, connection dropped |
| E10 | Rejected item | Not included in the delivery |
| E11 | Any response | Header `X-Simulated-System` present |
| E12 | API user on the console, console user on the API | Refused |

---

## Details added during implementation

| Subject | Detail |
|---|---|
| Error codes | `CREMA/011`: the document's status does not allow the operation. `CREMA/099`: internal error |
| Reversal | Goods movements are reversed with a `Cancel` function import. A billing document of a reversed delivery is cancelled too |
| Billing | `ReferenceSDDocument` on the billing document exists only in the simulator |
| Batch split | When a delivery item uses several batches, the extra items are numbered from `900001` |
| Fields | Only the fields that Crema uses exist. An unknown field in `$filter` is refused, never ignored |
| Command line | `order:ship <order>` creates the delivery, posts goods issue and bills, in one step |
| First number | The first sales order of a new database is `50412` |

---

## Replacing it with a real SAP system

The webshop talks to the ERP through one interface, `ErpGateway`. Moving to a real system would require at least:

1. A communication user and the communication scenarios for each service.
2. Real codes for sales organisation, plant, order type and partner.
3. Prices handled through pricing conditions instead of the simulator-only `NetPriceAmount`.
4. A review of every field against the metadata of the target system.
5. The webshop's contract tests executed against an SAP test tenant.

The simulator lowers the risk of the integration. It does not prove that the integration works with SAP.

---

## References

- SAP Business Accelerator Hub, API catalogue: https://api.sap.com/
- Sales Order (A2X, OData V2): https://api.sap.com/api/API_SALES_ORDER_SRV/overview
- Outbound Delivery (A2X, OData V2): https://api.sap.com/api/API_OUTBOUND_DELIVERY_SRV_0002/overview
- SAP note 3697643, movement types and reversals: https://userapps.support.sap.com/sap/support/knowledge/en/3697643
- SAP note 3562938, sample payload for material documents: https://userapps.support.sap.com/sap/support/knowledge/en/3562938
- OData V2 protocol: https://www.odata.org/documentation/odata-version-2-0/
