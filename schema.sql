CREATE TABLE IF NOT EXISTS products (
    sku TEXT PRIMARY KEY,
    name TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS locations (
    code TEXT PRIMARY KEY,
    name TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS balances (
    sku TEXT NOT NULL REFERENCES products(sku),
    location TEXT NOT NULL REFERENCES locations(code),
    quantity INTEGER NOT NULL CHECK(quantity BETWEEN 0 AND 1000000000),
    PRIMARY KEY(sku, location)
);
CREATE TABLE IF NOT EXISTS movements (
    id INTEGER PRIMARY KEY,
    actor TEXT NOT NULL,
    request_key TEXT NOT NULL,
    sku TEXT NOT NULL REFERENCES products(sku),
    kind TEXT NOT NULL,
    source TEXT REFERENCES locations(code),
    target TEXT REFERENCES locations(code),
    quantity INTEGER NOT NULL CHECK(quantity BETWEEN 1 AND 1000000000),
    created_at TEXT NOT NULL DEFAULT (
        strftime('%Y-%m-%dT%H:%M:%fZ', 'now')
    ),
    UNIQUE(actor, request_key),
    CHECK (
        (kind = 'receipt' AND source IS NULL AND target IS NOT NULL)
        OR (kind = 'issue' AND source IS NOT NULL AND target IS NULL)
        OR (kind = 'transfer' AND source IS NOT NULL
            AND target IS NOT NULL AND source <> target)
    )
);
CREATE INDEX IF NOT EXISTS movement_by_sku ON movements(sku, id);
