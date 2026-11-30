<?php
declare(strict_types=1);
require __DIR__ . '/SqlStore.php';

$store = new SqlStore(getenv('WAREHOUSE_DB') ?: __DIR__ . '/warehouse.db');
$store->initialize(in_array('--demo', $argv, true));
echo "SQLite initialized.\n";
