<?php

declare(strict_types=1);

namespace Aidsoul\Pdo\Operations;

use Aidsoul\Pdo\Conditions\Join;
use Aidsoul\Pdo\Conditions\JoinInterface;
use Aidsoul\Pdo\Conditions\Where;
use Aidsoul\Pdo\Conditions\WhereInterface as ConditionWhereInterface;
use Aidsoul\Pdo\Connect;
use Aidsoul\Pdo\Db;
use Aidsoul\Pdo\Exceptions\QueryException;
use Aidsoul\Pdo\RawExpression;
use Aidsoul\Pdo\SqlQuoter;
use Generator;
use PDO;
use PDOStatement;
use stdClass;

/**
 * Class for constructing and executing SELECT queries.
 *
 * @author aidsoul <work-aidsoul@outlook.com>
 * @license MIT
 */
class Select extends Connect implements SelectInterface
{
    use WhereTrait;

    /** @var array<int, string|RawExpression> */
    private array $columns = ['*'];

    private bool $distinct = false;

    private string $table = '';

    /** @var array<int, JoinInterface> */
    private array $joins = [];

    /** @var array{type: string, rightTable: string}|null */
    private ?array $pendingJoin = null;

    /** @var array<int, string|RawExpression> */
    private array $groupByColumns = [];

    /** @var array<int, ConditionWhereInterface> */
    private array $havingConditions = [];

    /** @var array<int, mixed> */
    private array $havingParams = [];

    /** @var array<int, array{column: string, direction: string}> */
    private array $orderByClauses = [];

    private ?int $limitValue = null;

    private ?int $offsetValue = null;

    /**
     * @param PDO|Db                           $dbh
     * @param array<int, string|RawExpression> $columns
     * @param SqlQuoter|null                   $quoter
     */
    public function __construct(PDO|Db $dbh, array $columns = ['*'], ?SqlQuoter $quoter = null)
    {
        parent::__construct($dbh, $quoter);
        $this->columns = $columns !== [] ? array_values($columns) : ['*'];
    }

    public function distinct(bool $distinct = true): static
    {
        $this->distinct = $distinct;

        return $this;
    }

    public function from(string $table): static
    {
        if (trim($table) === '') {
            throw new QueryException('Table name cannot be empty.');
        }

        $this->table = $table;

        return $this;
    }

    public function join(
        string $rightTable,
        ?string $leftColumn = null,
        ?string $operator = null,
        ?string $rightColumn = null
    ): static {
        return $this->addJoin('JOIN', $rightTable, $leftColumn, $operator, $rightColumn);
    }

    public function leftJoin(
        string $rightTable,
        ?string $leftColumn = null,
        ?string $operator = null,
        ?string $rightColumn = null
    ): static {
        return $this->addJoin('LEFT JOIN', $rightTable, $leftColumn, $operator, $rightColumn);
    }

    public function rightJoin(
        string $rightTable,
        ?string $leftColumn = null,
        ?string $operator = null,
        ?string $rightColumn = null
    ): static {
        return $this->addJoin('RIGHT JOIN', $rightTable, $leftColumn, $operator, $rightColumn);
    }

    public function fullJoin(
        string $rightTable,
        ?string $leftColumn = null,
        ?string $operator = null,
        ?string $rightColumn = null
    ): static {
        return $this->addJoin('FULL JOIN', $rightTable, $leftColumn, $operator, $rightColumn);
    }

    public function crossJoin(string $rightTable): static
    {
        $this->ensureNoPendingJoin();
        $this->joins[] = Join::cross($rightTable);

        return $this;
    }

    public function on(string $leftColumn, string $rightColumn, string $operator = '='): static
    {
        if ($this->pendingJoin === null) {
            throw new QueryException('on() must be called immediately after a join() method.');
        }

        $this->joins[] = new Join(
            rightTable: $this->pendingJoin['rightTable'],
            leftTable: $this->table !== '' ? $this->table : null,
            leftColumn: $leftColumn,
            rightColumn: $rightColumn,
            type: $this->pendingJoin['type'],
            operator: $operator
        );

        $this->pendingJoin = null;

        return $this;
    }

    /**
     * @param string|RawExpression|array<int, string|RawExpression> $columns
     */
    public function groupBy(string|RawExpression|array $columns): static
    {
        $items = is_array($columns) ? $columns : [$columns];
        if ($items === []) {
            throw new QueryException('groupBy() requires at least one column.');
        }

        foreach ($items as $column) {
            $this->groupByColumns[] = $column;
        }

        return $this;
    }

    public function having(
        string|RawExpression $column,
        string $operator,
        mixed $value = null,
        string $boolean = 'AND'
    ): static {
        $condition = Where::comparison($column, $operator, $value, $boolean, $this->getQuoter());
        $this->havingConditions[] = $condition;
        foreach ($condition->getParams() as $param) {
            $this->havingParams[] = $param;
        }

        return $this;
    }

    public function orHaving(string|RawExpression $column, string $operator, mixed $value = null): static
    {
        return $this->having($column, $operator, $value, 'OR');
    }

    /**
     * @param array<string, string>|string $columns
     * @param string                       $direction
     */
    public function orderBy(array|string $columns, string $direction = 'ASC'): static
    {
        $quoter = $this->getQuoter();

        if (is_string($columns)) {
            $this->orderByClauses[] = [
                'column' => $columns,
                'direction' => $quoter->validateDirection($direction),
            ];

            return $this;
        }

        if ($columns === []) {
            throw new QueryException('orderBy() requires at least one column.');
        }

        foreach ($columns as $column => $dir) {
            $this->orderByClauses[] = [
                'column' => (string) $column,
                'direction' => $quoter->validateDirection($dir),
            ];
        }

        return $this;
    }

    public function limit(int $limit): static
    {
        if ($limit < 0) {
            throw new QueryException('LIMIT must be greater than or equal to 0.');
        }

        $this->limitValue = $limit;

        return $this;
    }

    public function offset(int $offset): static
    {
        if ($offset < 0) {
            throw new QueryException('OFFSET must be greater than or equal to 0.');
        }

        $this->offsetValue = $offset;

        return $this;
    }

    public function toSql(): string
    {
        if ($this->table === '') {
            throw new QueryException('SELECT query requires a FROM table.');
        }

        $this->ensureNoPendingJoin();

        $quoter = $this->getQuoter();
        $formattedColumns = [];
        foreach ($this->columns as $column) {
            $formattedColumns[] = $column instanceof RawExpression
                ? $column->getValue()
                : $quoter->quoteColumn($column, true);
        }

        $selectKeyword = $this->distinct ? 'SELECT DISTINCT' : 'SELECT';
        $parts = [
            sprintf('%s %s FROM %s', $selectKeyword, implode(', ', $formattedColumns), $quoter->quoteTable($this->table)),
        ];

        if ($this->joins !== []) {
            $joinSql = [];
            foreach ($this->joins as $join) {
                $joinSql[] = $join->toSql($quoter);
            }
            $parts[] = implode(' ', $joinSql);
        }

        $whereClause = $this->renderWhereClause();
        if ($whereClause !== '') {
            $parts[] = $whereClause;
        }

        if ($this->groupByColumns !== []) {
            $groupCols = [];
            foreach ($this->groupByColumns as $column) {
                $groupCols[] = $column instanceof RawExpression
                    ? $column->getValue()
                    : $quoter->quoteColumn($column);
            }
            $parts[] = 'GROUP BY ' . implode(', ', $groupCols);
        }

        if ($this->havingConditions !== []) {
            $havingSegments = [];
            foreach ($this->havingConditions as $index => $condition) {
                $sql = $condition->toSql($quoter);
                $havingSegments[] = $index === 0 ? $sql : "{$condition->getBoolean()} {$sql}";
            }
            $parts[] = 'HAVING ' . implode(' ', $havingSegments);
        }

        if ($this->orderByClauses !== []) {
            $orderSegments = [];
            foreach ($this->orderByClauses as $clause) {
                $orderSegments[] = $quoter->quoteColumn($clause['column']) . ' ' . $clause['direction'];
            }
            $parts[] = 'ORDER BY ' . implode(', ', $orderSegments);
        }

        if ($this->limitValue !== null) {
            $parts[] = "LIMIT {$this->limitValue}";
        }

        if ($this->offsetValue !== null) {
            $parts[] = "OFFSET {$this->offsetValue}";
        }

        return implode(' ', $parts);
    }

    /**
     * @return array<int, mixed>
     */
    public function getParams(): array
    {
        return array_merge($this->getWhereParams(), $this->havingParams);
    }

    /**
     * @return array<string|int, mixed>|object|false
     */
    public function fetch(?int $mode = null): array|object|false
    {
        $stmt = $this->requireExecutedStatement();

        return $mode !== null ? $stmt->fetch($mode) : $stmt->fetch();
    }

    /**
     * @return array<int, mixed>
     */
    public function fetchAll(?int $mode = null): array
    {
        $stmt = $this->requireExecutedStatement();

        return $mode !== null ? $stmt->fetchAll($mode) : $stmt->fetchAll();
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->requireExecutedStatement()->fetchColumn($column);
    }

    /**
     * @param class-string      $class
     * @param array<int, mixed> $constructorArgs
     */
    public function fetchObject(string $class = stdClass::class, array $constructorArgs = []): object|false
    {
        return $this->requireExecutedStatement()->fetchObject($class, $constructorArgs);
    }

    /**
     * @return Generator<int, mixed>
     */
    public function cursor(?int $mode = null): Generator
    {
        $stmt = $this->requireExecutedStatement();

        while (true) {
            $row = $mode !== null ? $stmt->fetch($mode) : $stmt->fetch();
            if ($row === false) {
                break;
            }

            yield $row;
        }
    }

    private function addJoin(
        string $joinType,
        string $rightTable,
        ?string $leftColumn,
        ?string $operator,
        ?string $rightColumn
    ): static {
        $this->ensureNoPendingJoin();

        if (trim($rightTable) === '') {
            throw new QueryException('Joined table name cannot be empty.');
        }

        if ($leftColumn !== null || $operator !== null || $rightColumn !== null) {
            if ($leftColumn === null || $operator === null || $rightColumn === null) {
                throw new QueryException('Inline join requires $leftColumn, $operator, and $rightColumn.');
            }

            $this->joins[] = new Join(
                rightTable: $rightTable,
                leftTable: $this->table !== '' ? $this->table : null,
                leftColumn: $leftColumn,
                rightColumn: $rightColumn,
                type: $joinType,
                operator: $operator
            );

            return $this;
        }

        $this->pendingJoin = [
            'type' => $joinType,
            'rightTable' => $rightTable,
        ];

        return $this;
    }

    private function ensureNoPendingJoin(): void
    {
        if ($this->pendingJoin !== null) {
            throw new QueryException(sprintf(
                'Incomplete %s on table "%s": missing on() condition.',
                $this->pendingJoin['type'],
                $this->pendingJoin['rightTable']
            ));
        }
    }

    private function requireExecutedStatement(): PDOStatement
    {
        if ($this->lastStatement === null) {
            throw new QueryException('Query must be executed with execute() before fetching results.');
        }

        return $this->lastStatement;
    }
}
