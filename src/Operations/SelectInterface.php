<?php

declare(strict_types=1);

namespace Aidsoul\Pdo\Operations;

use Aidsoul\Pdo\RawExpression;
use Generator;
use stdClass;

/**
 * Select query builder contract.
 *
 * @author aidsoul <work-aidsoul@outlook.com>
 * @license MIT
 */
interface SelectInterface extends OperationInterface, WhereInterface
{
    /**
     * Enables or disables SELECT DISTINCT.
     */
    public function distinct(bool $distinct = true): static;

    /**
     * Sets the target table for the SELECT query.
     */
    public function from(string $table): static;

    /**
     * Adds an INNER JOIN (either chained with on() or inline with 4 arguments).
     */
    public function join(
        string $rightTable,
        ?string $leftColumn = null,
        ?string $operator = null,
        ?string $rightColumn = null
    ): static;

    /**
     * Adds a LEFT JOIN.
     */
    public function leftJoin(
        string $rightTable,
        ?string $leftColumn = null,
        ?string $operator = null,
        ?string $rightColumn = null
    ): static;

    /**
     * Adds a RIGHT JOIN.
     */
    public function rightJoin(
        string $rightTable,
        ?string $leftColumn = null,
        ?string $operator = null,
        ?string $rightColumn = null
    ): static;

    /**
     * Adds a FULL JOIN.
     */
    public function fullJoin(
        string $rightTable,
        ?string $leftColumn = null,
        ?string $operator = null,
        ?string $rightColumn = null
    ): static;

    /**
     * Adds a CROSS JOIN.
     */
    public function crossJoin(string $rightTable): static;

    /**
     * Defines the ON condition for the pending JOIN clause.
     */
    public function on(string $leftColumn, string $rightColumn, string $operator = '='): static;

    /**
     * Adds GROUP BY columns.
     *
     * @param string|RawExpression|array<int, string|RawExpression> $columns
     */
    public function groupBy(string|RawExpression|array $columns): static;

    /**
     * Adds a HAVING condition.
     */
    public function having(
        string|RawExpression $column,
        string $operator,
        mixed $value = null,
        string $boolean = 'AND'
    ): static;

    /**
     * Adds an OR HAVING condition.
     */
    public function orHaving(string|RawExpression $column, string $operator, mixed $value = null): static;

    /**
     * Adds ORDER BY clauses (either ['col' => 'ASC', ...] or ('col', 'DESC')).
     *
     * @param array<string, string>|string $columns
     * @param string                       $direction
     */
    public function orderBy(array|string $columns, string $direction = 'ASC'): static;

    /**
     * Sets the maximum number of rows to return.
     */
    public function limit(int $limit): static;

    /**
     * Sets the number of rows to skip.
     */
    public function offset(int $offset): static;

    /**
     * Fetches the next row from the executed result set.
     *
     * @return array<string|int, mixed>|object|false
     */
    public function fetch(?int $mode = null): array|object|false;

    /**
     * Fetches all remaining rows from the executed result set.
     *
     * @return array<int, mixed>
     */
    public function fetchAll(?int $mode = null): array;

    /**
     * Fetches a single column value from the next row.
     */
    public function fetchColumn(int $column = 0): mixed;

    /**
     * Fetches the next row as an object of the given class.
     *
     * @param class-string       $class
     * @param array<int, mixed>  $constructorArgs
     */
    public function fetchObject(string $class = stdClass::class, array $constructorArgs = []): object|false;

    /**
     * Streams rows lazily one at a time using a generator.
     *
     * @return Generator<int, mixed>
     */
    public function cursor(?int $mode = null): Generator;
}
