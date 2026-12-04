<?php

declare(strict_types=1);

namespace Aidsoul\Pdo\Tests;

use Aidsoul\Pdo\Conditions\WhereGroup;
use Aidsoul\Pdo\Db;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class IntegrationSqliteTest extends TestCase
{
    private Db $db;

    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('pdo_sqlite extension is required for integration tests.');
        }

        $this->db = new Db('sqlite::memory:');
        $pdo = $this->db->getPdo();

        $pdo->exec('CREATE TABLE groups (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');
        $pdo->exec(
            'CREATE TABLE posts (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                group_id INTEGER NOT NULL,
                title TEXT NOT NULL,
                views INTEGER NOT NULL DEFAULT 0,
                deleted_at TEXT NULL
            )'
        );
    }

    public function testFullCrudBatchInsertJoinCursorAndAggregates(): void
    {
        $groupId = (int) $this->db->insert(['name'])
            ->into('groups')
            ->values(['Engineering'])
            ->execute()
            ->lastInsertId();

        self::assertSame(1, $groupId);

        $inserted = $this->db->insert(['group_id', 'title', 'views', 'deleted_at'])
            ->into('posts')
            ->values([
                [$groupId, 'First Post', 10, null],
                [$groupId, 'Second Post', 25, null],
                [$groupId, 'Archived Post', 5, '2026-01-01'],
            ])
            ->execute()
            ->rowCount();

        self::assertSame(3, $inserted);

        // Update with where() called BEFORE set() and identical values
        $updated = $this->db->update('posts')
            ->where('title', '=', 'First Post')
            ->set(['views' => 100, 'group_id' => $groupId])
            ->execute()
            ->rowCount();

        self::assertSame(1, $updated);

        // Select with JOIN, nested WHERE, ORDER BY, LIMIT/OFFSET
        $rows = $this->db->select(['posts.title', 'posts.views', 'groups.name AS group_name'])
            ->from('posts')
            ->join('groups')->on('group_id', 'id')
            ->whereNull('posts.deleted_at')
            ->and(function (WhereGroup $group): void {
                $group->where('posts.views', '>=', 25)
                    ->or('posts.title', '=', 'First Post');
            })
            ->orderBy(['posts.views' => 'DESC', 'posts.title' => 'ASC'])
            ->limit(10)
            ->offset(0)
            ->execute()
            ->fetchAll();

        self::assertCount(2, $rows);
        self::assertSame('First Post', $rows[0]['title']);
        self::assertSame('Engineering', $rows[0]['group_name']);
        self::assertSame(100, (int) $rows[0]['views']);

        // Streaming cursor
        $streamed = [];
        $select = $this->db->select(['title'])->from('posts')->orderBy('id', 'ASC')->execute();
        foreach ($select->cursor() as $row) {
            $streamed[] = $row['title'];
        }
        self::assertSame(['First Post', 'Second Post', 'Archived Post'], $streamed);

        // GROUP BY + HAVING + fetchColumn
        $totalActive = $this->db->select([Db::raw('COUNT(*)')])
            ->from('posts')
            ->whereNull('deleted_at')
            ->groupBy('group_id')
            ->having(Db::raw('COUNT(*)'), '>', 1)
            ->execute()
            ->fetchColumn();

        self::assertSame(2, (int) $totalActive);

        // DELETE + rowCount
        $deleted = $this->db->delete()
            ->from('posts')
            ->whereNotNull('deleted_at')
            ->execute()
            ->rowCount();

        self::assertSame(1, $deleted);
    }

    public function testTransactionCommitsAndRollsBackOnError(): void
    {
        $this->db->transaction(function (Db $tx): void {
            $tx->insert(['name'])->into('groups')->values(['Committed'])->execute();
        });

        try {
            $this->db->transaction(function (Db $tx): void {
                $tx->insert(['name'])->into('groups')->values(['RolledBack'])->execute();
                throw new RuntimeException('Simulated failure');
            });
            self::fail('Expected RuntimeException to be rethrown.');
        } catch (RuntimeException $e) {
            self::assertSame('Simulated failure', $e->getMessage());
        }

        $names = $this->db->select(['name'])->from('groups')->execute()->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame(['Committed'], $names);
    }

    public function testPreservesNativePdoExceptionOnDatabaseError(): void
    {
        $this->expectException(PDOException::class);

        $this->db->select()->from('non_existent_table')->execute();
    }
}
