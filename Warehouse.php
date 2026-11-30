<?php
declare(strict_types=1);

final readonly class Command
{
    public function __construct(
        public string $sku, public string $kind,
        public ?string $source, public ?string $target, public int $quantity
    ) {}
}

final class Failure extends RuntimeException
{
    public function __construct(public readonly int $status, string $message)
    {
        parent::__construct($message);
    }
}

interface Transaction
{
    public function find(string $actor, string $key): ?Command;
    public function validate(string $sku, array $locations): void;
    public function balance(string $sku, string $location): int;
    public function setBalance(string $sku, string $location, int $quantity): void;
    public function record(string $actor, string $key, Command $command): void;
}

interface Store
{
    /** Run a movement operation in one write transaction. */
    public function transact(Closure $work): bool;
}

final class Warehouse
{
    private const MAX = 1_000_000_000;

    public function __construct(private readonly Store $store) {}

    private function changes(Command $c): array
    {
        if ($c->quantity < 1 || $c->quantity > self::MAX) {
            throw new Failure(422, 'Количество вне допустимого диапазона.');
        }
        $deltas = match ($c->kind) {
            'receipt' => $c->source === null && $c->target !== null
                ? [[$c->target, $c->quantity]] : [],
            'issue' => $c->source !== null && $c->target === null
                ? [[$c->source, -$c->quantity]] : [],
            'transfer' => $c->source !== null && $c->target !== null && $c->source !== $c->target
                ? [[$c->source, -$c->quantity], [$c->target, $c->quantity]] : [],
            default => [],
        };
        if (!$deltas) {
            throw new Failure(422, 'Проверьте тип движения и адреса.');
        }
        return $deltas;
    }

    public function post(string $actor, string $key, Command $command): bool
    {
        $deltas = $this->changes($command);
        return $this->store->transact(function (Transaction $tx) use ($actor, $key, $command, $deltas) {
            $existing = $tx->find($actor, $key);
            if ($existing !== null) {
                if (get_object_vars($existing) !== get_object_vars($command)) {
                    throw new Failure(409, 'Ключ операции уже использован для других данных.');
                }
                return false;
            }
            $tx->validate($command->sku, array_column($deltas, 0));
            foreach ($deltas as [$location, $delta]) {
                $after = $tx->balance($command->sku, $location) + $delta;
                if ($after < 0 || $after > self::MAX) {
                    throw new Failure(409, 'Остаток выходит за допустимый диапазон.');
                }
                $tx->setBalance($command->sku, $location, $after);
            }
            $tx->record($actor, $key, $command);
            return true;
        });
    }
}
