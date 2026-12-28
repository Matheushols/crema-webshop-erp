CREATE TABLE IF NOT EXISTS product (
    product TEXT PRIMARY KEY,
    product_type TEXT NOT NULL CHECK (product_type IN ('ROH', 'FERT')),
    base_unit TEXT NOT NULL,
    net_weight_kg TEXT NOT NULL,
    description TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS business_partner (
    business_partner TEXT PRIMARY KEY,
    name TEXT NOT NULL
);
-- Derived: changes only when a material document is posted (ER01).
CREATE TABLE IF NOT EXISTS stock (
    id INTEGER PRIMARY KEY AUTOINCREMENT, -- order of creation, used by ER05
    material TEXT NOT NULL REFERENCES product (product),
    plant TEXT NOT NULL,
    storage_location TEXT NOT NULL,
    batch TEXT NOT NULL,
    quantity TEXT NOT NULL,
    UNIQUE (material, plant, storage_location, batch)
);
CREATE TABLE IF NOT EXISTS sales_order (
    sales_order TEXT PRIMARY KEY,
    sales_order_type TEXT NOT NULL,
    sales_organization TEXT NOT NULL,
    distribution_channel TEXT NOT NULL,
    organization_division TEXT NOT NULL,
    sold_to_party TEXT NOT NULL REFERENCES business_partner (business_partner),
    purchase_order_by_customer TEXT NOT NULL,
    total_net_amount TEXT NOT NULL,
    transaction_currency TEXT NOT NULL,
    overall_sd_process_status TEXT NOT NULL,
    creation_date TEXT NOT NULL
);
-- Indexed, and NOT unique on purpose: the caller has to prevent duplicates.
CREATE INDEX IF NOT EXISTS sales_order_reference ON sales_order (purchase_order_by_customer);
CREATE TABLE IF NOT EXISTS sales_order_item (
    sales_order TEXT NOT NULL REFERENCES sales_order (sales_order),
    sales_order_item TEXT NOT NULL,
    material TEXT NOT NULL REFERENCES product (product),
    requested_quantity TEXT NOT NULL,
    requested_quantity_unit TEXT NOT NULL,
    net_price_amount TEXT NOT NULL,
    net_amount TEXT NOT NULL,
    rejection_reason TEXT NOT NULL DEFAULT '',
    PRIMARY KEY (sales_order, sales_order_item)
);
CREATE TABLE IF NOT EXISTS delivery (
    delivery_document TEXT PRIMARY KEY,
    sales_order TEXT NOT NULL REFERENCES sales_order (sales_order),
    goods_movement_status TEXT NOT NULL,
    creation_date TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS delivery_sales_order ON delivery (sales_order);
CREATE TABLE IF NOT EXISTS delivery_item (
    delivery_document TEXT NOT NULL REFERENCES delivery (delivery_document),
    delivery_item TEXT NOT NULL,
    sales_order TEXT NOT NULL,
    sales_order_item TEXT NOT NULL,
    material TEXT NOT NULL,
    batch TEXT NOT NULL DEFAULT '',
    quantity TEXT NOT NULL,
    unit TEXT NOT NULL,
    PRIMARY KEY (delivery_document, delivery_item)
);
CREATE TABLE IF NOT EXISTS material_document (
    material_document TEXT NOT NULL,
    material_document_year TEXT NOT NULL,
    goods_movement_code TEXT NOT NULL,
    delivery_document TEXT,
    reversed_document TEXT,
    header_text TEXT NOT NULL DEFAULT '',
    posting_date TEXT NOT NULL,
    PRIMARY KEY (material_document, material_document_year)
);
CREATE TABLE IF NOT EXISTS material_document_item (
    material_document TEXT NOT NULL,
    material_document_year TEXT NOT NULL,
    material_document_item TEXT NOT NULL,
    goods_movement_type TEXT NOT NULL,
    material TEXT NOT NULL,
    plant TEXT NOT NULL,
    storage_location TEXT NOT NULL,
    batch TEXT NOT NULL,
    quantity TEXT NOT NULL,
    unit TEXT NOT NULL,
    PRIMARY KEY (material_document, material_document_year, material_document_item),
    FOREIGN KEY (material_document, material_document_year)
        REFERENCES material_document (material_document, material_document_year)
);
-- ER03: posted documents are final, whoever tries.
CREATE TRIGGER IF NOT EXISTS material_document_final BEFORE UPDATE ON material_document
BEGIN SELECT RAISE(ABORT, 'Material documents are final'); END;
CREATE TRIGGER IF NOT EXISTS material_document_item_final BEFORE UPDATE ON material_document_item
BEGIN SELECT RAISE(ABORT, 'Material documents are final'); END;
CREATE TABLE IF NOT EXISTS billing_document (
    billing_document TEXT PRIMARY KEY,
    delivery_document TEXT NOT NULL REFERENCES delivery (delivery_document),
    total_net_amount TEXT NOT NULL,
    transaction_currency TEXT NOT NULL,
    is_cancelled TEXT NOT NULL DEFAULT '',
    creation_date TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS number_range (
    object TEXT PRIMARY KEY,
    next INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS csrf_session (
    session TEXT PRIMARY KEY,
    token TEXT NOT NULL,
    expires_at INTEGER NOT NULL
);
CREATE TABLE IF NOT EXISTS failure_mode (
    mode TEXT NOT NULL,
    service TEXT NOT NULL DEFAULT '',
    probability INTEGER NOT NULL,
    remaining INTEGER,
    delay_ms INTEGER NOT NULL DEFAULT 0,
    expires_at INTEGER NOT NULL,
    PRIMARY KEY (mode, service)
);
CREATE TABLE IF NOT EXISTS api_log (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    at TEXT NOT NULL,
    method TEXT NOT NULL,
    path TEXT NOT NULL,
    status TEXT NOT NULL,
    duration_ms INTEGER NOT NULL,
    request TEXT NOT NULL,
    response TEXT NOT NULL
);
