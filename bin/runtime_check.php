<?php
declare(strict_types=1);

use Inventory\Core\Database;
use Inventory\Core\Auth;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/src/bootstrap.php';

$db = Database::connection();
$requiredTables = ['users', 'categories', 'products', 'stock_movements', 'sales', 'sale_items'];
$missingTables = [];
foreach ($requiredTables as $table) {
    $statement = $db->prepare(
        'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?'
    );
    $statement->execute([$table]);
    if ((int)$statement->fetchColumn() !== 1) {
        $missingTables[] = $table;
    }
}

if ($missingTables) {
    throw new RuntimeException('Missing database tables: ' . implode(', ', $missingTables));
}

$configuredPassword = getenv('INITIAL_ADMIN_PASSWORD');
if (!is_string($configuredPassword) || $configuredPassword === ''
    || !Auth::attempt('demo@quantico.local', $configuredPassword)
    || (Auth::user()['role'] ?? null) !== 'admin') {
    throw new RuntimeException('Configured administrator authentication check failed.');
}
Auth::logout();

$counts = [];
foreach (['users', 'categories', 'products', 'stock_movements'] as $table) {
    $counts[$table] = (int)$db->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
}
if ($counts['users'] < 1 || $counts['categories'] < 4 || $counts['products'] < 8 || $counts['stock_movements'] < 6) {
    throw new RuntimeException('Demo records are incomplete.');
}

fwrite(STDOUT, sprintf(
    "Runtime check passed: MariaDB, %d tables, admin authentication, and demo records verified (users=%d categories=%d products=%d stock_movements=%d).\n",
    count($requiredTables),
    $counts['users'],
    $counts['categories'],
    $counts['products'],
    $counts['stock_movements']
));
