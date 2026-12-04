<?php

declare(strict_types=1);

namespace Aidsoul\Pdo\Tests;

use Aidsoul\Pdo\Conditions\WhereGroup;
use Aidsoul\Pdo\Db;
use Aidsoul\Pdo\Exceptions\QueryException;
use PHPUnit\Framework\TestCase;

final class QueryBuilderTest extends TestCase
{
    private Db $db;

    protected function setUp(): void
    {
        // Lazy connection: building SQL does not open a network socket
        $this->db = new Db('mysql:host=127.0.0.1;dbname=test', 'root', '');
    }

    public function testConnectionRemainsLazyWhenBuildingSql(): void
    {
        $sql = $this->db->select()->from('users')->toSql();

        self::assertFalse($this->db->isConnected());
        self::assertSame('SELECT * FROM `users`', $sql);
    }

    public function testRightJoinGeneratesRightJoinNotLeftJoin(): void
    {
        $sql = $this->db->select()
            ->from('posts')
            ->rightJoin('groups')->on('group_id', 'id')
            ->toSql();

        self::assertSame(
            'SELECT * FROM `posts` RIGHT JOIN `groups` ON `posts`.`group_id` = `groups`.`id`',
            $sql
        );
    }

    public function testMultiTableJoinPreservesExplicitLeftTable(): void
    {
        $sql = $this->db->select()
            ->from('a')
            ->join('b')->on('id', 'a_id')
            ->leftJoin('c')->on('b.id', 'c.b_id')
            ->toSql();

        self::assertSame(
            'SELECT * FROM `a` JOIN `b` ON `a`.`id` = `b`.`a_id` LEFT JOIN `c` ON `b`.`id` = `c`.`b_id`',
            $sql
        );
    }

    public function testOrderByHandlesIdenticalDirectionsAndMultipleCalls(): void
    {
        $sql = $this->db->select()
            ->from('posts')
            ->orderBy(['id' => 'ASC', 'title' => 'ASC'])
            ->orderBy('created_at', 'DESC')
            ->toSql();

        self::assertSame(
            'SELECT * FROM `posts` ORDER BY `id` ASC, `title` ASC, `created_at` DESC',
            $sql
        );
    }

    public function testLimitAlwaysRendersBeforeOffsetRegardlessOfCallOrder(): void
    {
        $sql = $this->db->select()
            ->from('posts')
            ->offset(20)
            ->limit(10)
            ->toSql();

        self::assertSame('SELECT * FROM `posts` LIMIT 10 OFFSET 20', $sql);
    }

    public function testSelectWithEmptyColumnsDefaultsToWildcard(): void
    {
        $sql = $this->db->select([])->from('posts')->toSql();

        self::assertSame('SELECT * FROM `posts`', $sql);
    }

    public function testWhereSupportsDuplicateWhereCallsNullInAndNestedGroups(): void
    {
        $query = $this->db->select()
            ->from('users')
            ->where('status', '=', 'active')
            ->where('deleted_at', '=', null)
            ->whereIn('role', ['admin', 'editor'])
            ->and(function (WhereGroup $group): void {
                $group->where('age', '>=', 18)
                    ->or('verified', '=', true);
            });

        self::assertSame(
            'SELECT * FROM `users` WHERE `status` = ? AND `deleted_at` IS NULL AND `role` IN (?, ?) AND (`age` >= ? OR `verified` = ?)',
            $query->toSql()
        );
        self::assertSame(['active', 'admin', 'editor', 18, true], $query->getParams());
    }

    public function testWhereColumnNamedLikePhpFunctionIsNotTreatedAsCallable(): void
    {
        $query = $this->db->select()
            ->from('events')
            ->where('time', '>', 1000);

        self::assertSame('SELECT * FROM `events` WHERE `time` > ?', $query->toSql());
        self::assertSame([1000], $query->getParams());
    }

    public function testEmptyWhereInProducesSafeFalsePredicate(): void
    {
        $query = $this->db->select()
            ->from('users')
            ->whereIn('id', []);

        self::assertSame('SELECT * FROM `users` WHERE 1 = 0', $query->toSql());
        self::assertSame([], $query->getParams());
    }

    public function testDistinctGroupByAndHavingWithRawExpression(): void
    {
        $query = $this->db->select(['group_id', Db::raw('COUNT(*) AS total')])
            ->distinct()
            ->from('posts')
            ->groupBy('group_id')
            ->having(Db::raw('COUNT(*)'), '>', 5);

        self::assertSame(
            'SELECT DISTINCT `group_id`, COUNT(*) AS total FROM `posts` GROUP BY `group_id` HAVING COUNT(*) > ?',
            $query->toSql()
        );
        self::assertSame([5], $query->getParams());
    }

    public function testUpdateSetHandlesEqualValuesAndWhereBeforeSet(): void
    {
        $query = $this->db->update('items')
            ->where('id', '=', 99)
            ->set(['a' => 1, 'b' => 1, 'views' => Db::raw('views + 1')]);

        self::assertSame(
            'UPDATE `items` SET `a` = ?, `b` = ?, `views` = views + 1 WHERE `id` = ?',
            $query->toSql()
        );
        self::assertSame([1, 1, 99], $query->getParams());
    }

    public function testInsertSupportsSingleRowBatchRowsAndAssociativeArrays(): void
    {
        $batch = $this->db->insert(['id_post', 'group_id'])
            ->into('post')
            ->values([
                [66, 28],
                [67, 29],
            ]);

        self::assertSame(
            'INSERT INTO `post` (`id_post`, `group_id`) VALUES (?, ?), (?, ?)',
            $batch->toSql()
        );
        self::assertSame([66, 28, 67, 29], $batch->getParams());

        $assoc = $this->db->insert()
            ->into('post')
            ->values(['id_post' => 70, 'group_id' => 31]);

        self::assertSame(
            'INSERT INTO `post` (`id_post`, `group_id`) VALUES (?, ?)',
            $assoc->toSql()
        );
        self::assertSame([70, 31], $assoc->getParams());
    }

    public function testDeleteGeneratesCleanSqlWithoutTrailingSpaces(): void
    {
        $query = $this->db->delete()->from('post');

        self::assertSame('DELETE FROM `post`', $query->toSql());
        self::assertSame([], $query->getParams());
    }

    public function testInsertRejectsEmptyValues(): void
    {
        $this->expectException(QueryException::class);

        $this->db->insert(['id'])->into('post')->values([]);
    }

    public function testSelectRejectsFetchBeforeExecute(): void
    {
        $this->expectException(QueryException::class);

        $this->db->select()->from('posts')->fetch();
    }

    public function testSelectRejectsIncompleteJoin(): void
    {
        $this->expectException(QueryException::class);

        $this->db->select()->from('posts')->leftJoin('groups')->toSql();
    }
}
