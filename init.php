<?php
declare(strict_types=1);
require __DIR__ . '/SqlStore.php';

(new SqlStore(getenv('WAREHOUSE_DB') ?: __DIR__ . '/warehouse.db'))->initialize();
echo "SQLite initialized.\n";
