<?php
declare(strict_types=1);

require_once __DIR__ . '/Warehouse.php';

final class SqlStore implements Store, Transaction
{
    private readonly PDO $db;

    public function __construct(string $file)
    {
        $this->db = new PDO('sqlite:' . $file, options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->db->exec('PRAGMA foreign_keys=ON');
        $this->db->exec('PRAGMA busy_timeout=3000');
    }

    public function initialize(bool $withDemo = false): void
    {
        $this->db->exec('PRAGMA journal_mode=WAL');
        $schema = file_get_contents(__DIR__ . '/schema.sql');
        if ($schema === false) {
            throw new RuntimeException('Не удалось прочитать схему базы данных.');
        }
        $demo = $withDemo ? file_get_contents(__DIR__ . '/demo.sql') : null;
        if ($demo === false) {
            throw new RuntimeException('Не удалось прочитать учебные данные.');
        }
        $this->transact(function (Transaction $tx) use ($schema, $demo) {
            $this->db->exec($schema);
            if ($demo !== null) {
                $this->db->exec($demo);
            }
            return true;
        });
    }

    public function transact(Closure $work): bool
    {
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $result = $work($this);
            $this->db->exec('COMMIT');
            return $result;
        } catch (Throwable $error) {
            try {
                $this->db->exec('ROLLBACK');
            } catch (PDOException $rollback) {
                error_log($rollback->getMessage());
            }
            throw $error;
        }
    }

    private function query(string $sql, array $values = []): PDOStatement
    {
        $stmt = $this->db->prepare($sql);
        foreach ($values as $index => $value) {
            $type = match (true) {
                $value === null => PDO::PARAM_NULL,
                is_int($value) => PDO::PARAM_INT,
                default => PDO::PARAM_STR,
            };
            $stmt->bindValue($index + 1, $value, $type);
        }
        $stmt->execute();
        return $stmt;
    }

    public function createRef(string $group, string $code, string $name): void
    {
        $sql = $group === 'products'
            ? 'INSERT INTO products(sku, name) VALUES (?, ?)'
            : 'INSERT INTO locations(code, name) VALUES (?, ?)';
        $this->query($sql, [$code, $name]);
    }

    public function refs(string $group): array
    {
        return $this->query($group === 'products'
            ? 'SELECT sku AS code, name FROM products ORDER BY sku LIMIT 100'
            : 'SELECT code, name FROM locations ORDER BY code LIMIT 100')->fetchAll();
    }

    public function balances(string $sku): array
    {
        return ($sku === ''
            ? $this->query('SELECT * FROM balances ORDER BY sku, location LIMIT 100')
            : $this->query('SELECT * FROM balances WHERE sku=? ORDER BY location LIMIT 100', [$sku])
        )->fetchAll();
    }

    public function movements(string $sku, int $after): array
    {
        return ($sku === ''
            ? $this->query('SELECT * FROM movements WHERE id>? ORDER BY id LIMIT 26', [$after])
            : $this->query('SELECT * FROM movements WHERE sku=? AND id>? ORDER BY id LIMIT 26', [$sku, $after])
        )->fetchAll();
    }

    public function find(string $actor, string $key): ?Command
    {
        $row = $this->query(
            'SELECT * FROM movements WHERE actor=? AND request_key=?', [$actor, $key]
        )->fetch();
        return $row === false ? null : new Command(
            $row['sku'], $row['kind'], $row['source'], $row['target'], (int) $row['quantity']
        );
    }

    public function validate(string $sku, array $locations): void
    {
        if ($this->query('SELECT 1 FROM products WHERE sku=?', [$sku])->fetchColumn() === false) {
            throw new Failure(404, 'Товар не найден.');
        }
        foreach ($locations as $location) {
            if ($this->query('SELECT 1 FROM locations WHERE code=?', [$location])->fetchColumn() === false) {
                throw new Failure(404, 'Ячейка не найдена.');
            }
        }
    }

    public function balance(string $sku, string $location): int
    {
        return (int) $this->query(
            'SELECT quantity FROM balances WHERE sku=? AND location=?', [$sku, $location]
        )->fetchColumn();
    }

    public function setBalance(string $sku, string $location, int $quantity): void
    {
        $this->query(
            'INSERT INTO balances(sku, location, quantity) VALUES (?,?,?)
             ON CONFLICT(sku, location) DO UPDATE SET quantity=excluded.quantity',
            [$sku, $location, $quantity]
        );
    }

    public function record(string $actor, string $key, Command $c): void
    {
        $this->query(
            'INSERT INTO movements(actor, request_key, sku, kind, source, target, quantity)
             VALUES (?,?,?,?,?,?,?)',
            [$actor, $key, $c->sku, $c->kind, $c->source, $c->target, $c->quantity]
        );
    }
}
