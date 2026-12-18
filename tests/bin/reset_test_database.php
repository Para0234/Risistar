<?php

/**
 * Drop, recreate, import schema, and seed the integration-test database (2moons_test).
 * Does NOT touch the game database (2moons).
 *
 * Usage: docker exec -w /app risistar-web-1 php tests/bin/reset_test_database.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script can only be run from the command line.\n");
}

define('ROOT_PATH', dirname(__DIR__, 2) . '/');

$database = [];
require ROOT_PATH . 'includes/config.test.php';

$testDb = $database['databasename'];
$prefix = $database['tableprefix'];
$host = $database['host'];
$port = $database['port'];
$user = $database['user'];
$pass = $database['userpw'];

$admin = new PDO(
    "mysql:host={$host};port={$port};charset=utf8mb4",
    $user,
    $pass,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

echo "==> Recreating database {$testDb}...\n";
$admin->exec("DROP DATABASE IF EXISTS `{$testDb}`");
$admin->exec("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

$schemaPath = ROOT_PATH . 'install/install.sql';
if (!is_readable($schemaPath)) {
    fwrite(STDERR, "Cannot read {$schemaPath}\n");
    exit(1);
}

$sql = str_replace('%PREFIX%', $prefix, file_get_contents($schemaPath));
$testDbHandle = new PDO(
    "mysql:host={$host};port={$port};dbname={$testDb};charset=utf8mb4",
    $user,
    $pass,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

require_once ROOT_PATH . 'scripts/split_sql_statements.php';

echo "==> Importing schema...\n";
$statementCount = 0;
foreach (splitSqlStatements($sql) as $query) {
    $testDbHandle->exec($query);
    $statementCount++;
}
echo "    {$statementCount} statements executed.\n";

echo "==> Seeding test users and planets...\n";
define('SEED_TEST_DB_INCLUDED', true);
require ROOT_PATH . 'tests/bin/seed_test_database.php';

echo "==> Done. Integration tests use {$testDb}; browser game still uses 2moons.\n";
