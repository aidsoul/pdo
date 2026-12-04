<?php

declare(strict_types=1);

namespace Aidsoul\Pdo\Tests;

use Aidsoul\Pdo\Exceptions\QueryException;
use Aidsoul\Pdo\SqlQuoter;
use PHPUnit\Framework\TestCase;

final class SqlQuoterTest extends TestCase
{
    public function testQuotesIdentifiersAccordingToDriver(): void
    {
        $mysql = new SqlQuoter('mysql');
        $pgsql = new SqlQuoter('pgsql');
        $sqlite = new SqlQuoter('sqlite');
        $sqlsrv = new SqlQuoter('sqlsrv');

        self::assertSame('`users`.`id`', $mysql->quoteColumn('users.id'));
        self::assertSame('"users"."id"', $pgsql->quoteColumn('users.id'));
        self::assertSame('"users"."id"', $sqlite->quoteColumn('users.id'));
        self::assertSame('[users].[id]', $sqlsrv->quoteColumn('users.id'));
    }

    public function testQuotesAliasesAndWildcards(): void
    {
        $quoter = new SqlQuoter('mysql');

        self::assertSame('*', $quoter->quoteColumn('*', true));
        self::assertSame('`posts`.*', $quoter->quoteColumn('posts.*', true));
        self::assertSame('`posts`.`title` AS `post_title`', $quoter->quoteColumn('posts.title AS post_title', true));
        self::assertSame('`users` AS `u`', $quoter->quoteTable('users AS u'));
    }

    public function testRejectsWildcardInTableName(): void
    {
        $quoter = new SqlQuoter('mysql');

        $this->expectException(QueryException::class);
        $quoter->quoteTable('*');
    }

    public function testRejectsSqlInjectionInIdentifiers(): void
    {
        $quoter = new SqlQuoter('mysql');

        $this->expectException(QueryException::class);
        $quoter->quoteColumn('id; DROP TABLE users;--');
    }

    public function testValidatesOperatorsAndRejectsArbitrarySql(): void
    {
        $quoter = new SqlQuoter('pgsql');

        self::assertSame('=', $quoter->validateOperator('='));
        self::assertSame('NOT LIKE', $quoter->validateOperator('  not   like '));

        $this->expectException(QueryException::class);
        $quoter->validateOperator('= 1 OR 1=1 --');
    }

    public function testValidatesSortDirection(): void
    {
        $quoter = new SqlQuoter('pgsql');

        self::assertSame('ASC', $quoter->validateDirection('asc'));
        self::assertSame('DESC', $quoter->validateDirection(' DESC '));

        $this->expectException(QueryException::class);
        $quoter->validateDirection('ASC; DROP TABLE users');
    }
}
