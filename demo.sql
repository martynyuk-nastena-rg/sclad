INSERT INTO products (sku, name)
VALUES ('P-01', 'Подшипник 6204')
ON CONFLICT(sku) DO NOTHING;

INSERT INTO locations (code, name)
VALUES ('A-01', 'Ячейка A-01'), ('B-01', 'Ячейка B-01')
ON CONFLICT(code) DO NOTHING;
