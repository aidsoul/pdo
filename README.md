<a href="https://github.com/aidsoul/pdo/releases/latest" title="GitHub release">
    <img src="https://img.shields.io/github/v/release/aidsoul/pdo" alt="Latest release">
</a>

## PDO Query Builder

Lightweight, type-safe PDO SQL query builder for PHP 8.0+ with driver-aware identifier quoting, strict operator/direction validation, prepared statements, batch inserts, transactions, and lazy connections.

## Installation

```bash
composer require aidsoul/pdo
```

## Example Usage

```php
<?php

require_once __DIR__ . '/vendor/autoload.php';

use Aidsoul\Pdo\Conditions\WhereGroup;
use Aidsoul\Pdo\Db;

$db = new Db('mysql:host=localhost;dbname=test;charset=utf8mb4', 'root', '');
// Or wrap an existing PDO instance:
// $db = Db::fromPdo($pdo);

// SELECT with JOIN, grouped WHERE, ORDER BY, LIMIT/OFFSET
$rows = $db->select(['post.id_post', 'vkgroup.name AS group_name'])
    ->distinct()
    ->from('post')
    ->leftJoin('vkgroup')->on('group_id', 'id_group')
    ->where('post.active', '=', true)
    ->and(function (WhereGroup $group): void {
        $group->whereIn('post.group_id', [1, 2, 3])
              ->orWhereNull('post.deleted_at');
    })
    ->orderBy(['post.id_post' => 'ASC', 'vkgroup.name' => 'DESC'])
    ->limit(50)
    ->offset(0)
    ->execute()
    ->fetchAll();

// Streaming large result sets without loading all rows into memory
$query = $db->select()->from('post')->execute();
foreach ($query->cursor() as $row) {
    // process $row lazily
}

// GROUP BY / HAVING with explicit raw expressions
$stats = $db->select(['group_id', Db::raw('COUNT(*) AS total')])
    ->from('post')
    ->groupBy('group_id')
    ->having(Db::raw('COUNT(*)'), '>', 5)
    ->execute()
    ->fetchAll();

// Single-row INSERT
$insertId = $db->insert(['id_post', 'group_id'])
    ->into('post')
    ->values([66, 28])
    ->execute()
    ->lastInsertId();

// Batch INSERT (single prepared query for multiple rows)
$insertedCount = $db->insert(['id_post', 'group_id'])
    ->into('post')
    ->values([
        [67, 28],
        [68, 29],
        [69, 30],
    ])
    ->execute()
    ->rowCount();

// UPDATE (call order between set() and where() does not affect parameter order)
$updatedCount = $db->update('vkgroup')
    ->set(['name' => 'test', 'updated_at' => Db::raw('CURRENT_TIMESTAMP')])
    ->where('id_group', '=', 111)
    ->and('name', '=', 'before the test')
    ->execute()
    ->rowCount();

// DELETE
$deletedCount = $db->delete()
    ->from('post')
    ->where('group_id', '=', 113)
    ->and('id_post', '=', 147)
    ->execute()
    ->rowCount();

// Transactions with automatic commit / rollback
$db->transaction(function (Db $tx): void {
    $tx->insert(['name'])->into('vkgroup')->values(['News'])->execute();
    $tx->update('vkgroup')->set(['name' => 'Tech News'])->where('id_group', '=', 1)->execute();
});

// Inspect generated SQL and parameters before executing
$select = $db->select()->from('post')->where('id_post', '=', 42);
$sql = $select->toSql();
$params = $select->getParams();
```

## Testing & Static Analysis

```bash
composer install
composer test
composer analyse
```
