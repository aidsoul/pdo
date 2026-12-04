<?php

declare(strict_types=1);

namespace Aidsoul\Pdo\Conditions;

use Aidsoul\Pdo\Exceptions\QueryException;
use Aidsoul\Pdo\SqlQuoter;

/**
 * Immutable representation of a SQL JOIN clause.
 *
 * @author aidsoul <work-aidsoul@outlook.com>
 * @license MIT
 */
class Join implements JoinInterface
{
    private string $type;

    private string $rightTable;

    private ?string $leftTable;

    private ?string $leftColumn;

    private ?string $rightColumn;

    private string $operator;

    public function __construct(
        string $rightTable,
        ?string $leftTable = null,
        ?string $leftColumn = null,
        ?string $rightColumn = null,
        string $type = 'JOIN',
        string $operator = '='
    ) {
        if (trim($rightTable) === '') {
            throw new QueryException('Joined table name cannot be empty.');
        }

        $this->rightTable = $rightTable;
        $this->leftTable = $leftTable;
        $this->leftColumn = $leftColumn;
        $this->rightColumn = $rightColumn;
        $this->type = $type;
        $this->operator = $operator;
    }

    public static function inner(
        string $rightTable,
        string $leftColumn,
        string $rightColumn,
        ?string $leftTable = null,
        string $operator = '='
    ): self {
        return new self($rightTable, $leftTable, $leftColumn, $rightColumn, 'INNER JOIN', $operator);
    }

    public static function left(
        string $rightTable,
        string $leftColumn,
        string $rightColumn,
        ?string $leftTable = null,
        string $operator = '='
    ): self {
        return new self($rightTable, $leftTable, $leftColumn, $rightColumn, 'LEFT JOIN', $operator);
    }

    public static function right(
        string $rightTable,
        string $leftColumn,
        string $rightColumn,
        ?string $leftTable = null,
        string $operator = '='
    ): self {
        return new self($rightTable, $leftTable, $leftColumn, $rightColumn, 'RIGHT JOIN', $operator);
    }

    public static function full(
        string $rightTable,
        string $leftColumn,
        string $rightColumn,
        ?string $leftTable = null,
        string $operator = '='
    ): self {
        return new self($rightTable, $leftTable, $leftColumn, $rightColumn, 'FULL JOIN', $operator);
    }

    public static function cross(string $rightTable): self
    {
        return new self($rightTable, null, null, null, 'CROSS JOIN');
    }

    public function toSql(?SqlQuoter $quoter = null): string
    {
        $quoter = $quoter ?? new SqlQuoter();
        $joinType = $quoter->validateJoinType($this->type);
        $quotedRightTable = $quoter->quoteTable($this->rightTable);

        if ($joinType === 'CROSS JOIN') {
            return "CROSS JOIN {$quotedRightTable}";
        }

        if ($this->leftColumn === null || trim($this->leftColumn) === '' ||
            $this->rightColumn === null || trim($this->rightColumn) === ''
        ) {
            throw new QueryException('JOIN requires both left and right ON columns.');
        }

        $leftRef = $this->qualifyColumn($this->leftColumn, $this->leftTable, $quoter);
        $rightRef = $this->qualifyColumn($this->rightColumn, $this->rightTable, $quoter);
        $operator = $quoter->validateOperator($this->operator);

        return "{$joinType} {$quotedRightTable} ON {$leftRef} {$operator} {$rightRef}";
    }

    public function get(?SqlQuoter $quoter = null): string
    {
        return $this->toSql($quoter);
    }

    private function qualifyColumn(string $column, ?string $defaultTable, SqlQuoter $quoter): string
    {
        $trimmedColumn = trim($column);
        if (str_contains($trimmedColumn, '.')) {
            return $quoter->quoteColumn($trimmedColumn);
        }

        if ($defaultTable === null || trim($defaultTable) === '') {
            return $quoter->quoteColumn($trimmedColumn);
        }

        $tableRef = $quoter->extractTableReference($defaultTable);

        return $quoter->quoteColumn("{$tableRef}.{$trimmedColumn}");
    }
}
