<?php

declare(strict_types=1);

namespace Aidsoul\Pdo\Operations;

use Aidsoul\Pdo\Connect;
use Aidsoul\Pdo\Db;
use Aidsoul\Pdo\Exceptions\QueryException;
use Aidsoul\Pdo\RawExpression;
use Aidsoul\Pdo\SqlQuoter;
use PDO;

/**
 * Class for constructing and executing single-row and batch INSERT queries.
 *
 * @author aidsoul <work-aidsoul@outlook.com>
 * @license MIT
 */
class Insert extends Connect implements InsertInterface
{
    private string $table = '';

    /** @var array<int, string> */
    private array $columns = [];

    /** @var array<int, array<int, mixed>> */
    private array $rows = [];

    private ?int $expectedRowLength = null;

    /**
     * @param PDO|Db             $dbh
     * @param array<int, string> $columns
     * @param SqlQuoter|null     $quoter
     */
    public function __construct(PDO|Db $dbh, array $columns = [], ?SqlQuoter $quoter = null)
    {
        parent::__construct($dbh, $quoter);

        $filtered = array_values(array_filter(
            $columns,
            static fn (mixed $col): bool => is_string($col) && trim($col) !== ''
        ));

        if ($columns !== [] && count($filtered) !== count($columns)) {
            throw new QueryException('INSERT column names must be non-empty strings.');
        }

        $this->columns = $filtered;
        if ($this->columns !== []) {
            $this->expectedRowLength = count($this->columns);
        }
    }

    public function into(string $table): static
    {
        if (trim($table) === '') {
            throw new QueryException('INSERT table name cannot be empty.');
        }

        $this->table = $table;

        return $this;
    }

    /**
     * Adds a single row (indexed or associative) or a batch of rows.
     *
     * @param array<int|string, mixed> $values
     */
    public function values(array $values): static
    {
        if ($values === []) {
            throw new QueryException('INSERT values cannot be empty.');
        }

        $first = reset($values);
        if (is_array($first)) {
            foreach ($values as $row) {
                if (!is_array($row)) {
                    throw new QueryException('Batch INSERT expects all elements to be row arrays.');
                }
                $this->appendRow($row);
            }

            return $this;
        }

        $this->appendRow($values);

        return $this;
    }

    public function toSql(): string
    {
        if ($this->table === '') {
            throw new QueryException('INSERT query requires an INTO table.');
        }

        if ($this->rows === []) {
            throw new QueryException('INSERT query requires at least one row of values.');
        }

        $quoter = $this->getQuoter();
        $quotedTable = $quoter->quoteTable($this->table);

        $columnsPart = '';
        if ($this->columns !== []) {
            $quotedColumns = array_map(
                static fn (string $column): string => $quoter->quoteColumn($column),
                $this->columns
            );
            $columnsPart = ' (' . implode(', ', $quotedColumns) . ')';
        }

        $valueGroups = [];
        foreach ($this->rows as $row) {
            $placeholders = [];
            foreach ($row as $cell) {
                $placeholders[] = $cell instanceof RawExpression ? $cell->getValue() : '?';
            }
            $valueGroups[] = '(' . implode(', ', $placeholders) . ')';
        }

        return sprintf('INSERT INTO %s%s VALUES %s', $quotedTable, $columnsPart, implode(', ', $valueGroups));
    }

    /**
     * @return array<int, mixed>
     */
    public function getParams(): array
    {
        $params = [];
        foreach ($this->rows as $row) {
            foreach ($row as $cell) {
                if (!$cell instanceof RawExpression) {
                    $params[] = $cell;
                }
            }
        }

        return $params;
    }

    public function lastInsertId(?string $name = null): string|false
    {
        return $this->getPdo()->lastInsertId($name);
    }

    /**
     * @param array<int|string, mixed> $row
     */
    private function appendRow(array $row): void
    {
        if ($row === []) {
            throw new QueryException('INSERT row cannot be empty.');
        }

        $isAssoc = !$this->isList($row);

        if ($this->columns === [] && $isAssoc) {
            if ($this->rows !== []) {
                throw new QueryException('Cannot mix positional rows with associative rows in INSERT.');
            }
            $this->columns = array_map('strval', array_keys($row));
            $this->expectedRowLength = count($this->columns);
        }

        if ($this->columns !== [] && $isAssoc) {
            if (count($row) !== count($this->columns)) {
                throw new QueryException(sprintf(
                    'INSERT row column count (%d) does not match expected columns (%d).',
                    count($row),
                    count($this->columns)
                ));
            }

            $ordered = [];
            foreach ($this->columns as $column) {
                if (!array_key_exists($column, $row)) {
                    throw new QueryException(sprintf('Missing value for INSERT column "%s".', $column));
                }
                $ordered[] = $this->validateCellValue($row[$column]);
            }

            $this->rows[] = $ordered;

            return;
        }

        $values = array_values($row);
        $rowLength = count($values);

        if ($this->expectedRowLength === null) {
            $this->expectedRowLength = $rowLength;
        } elseif ($rowLength !== $this->expectedRowLength) {
            throw new QueryException(sprintf(
                'INSERT row value count (%d) does not match expected count (%d).',
                $rowLength,
                $this->expectedRowLength
            ));
        }

        $normalized = [];
        foreach ($values as $cell) {
            $normalized[] = $this->validateCellValue($cell);
        }

        $this->rows[] = $normalized;
    }

    private function validateCellValue(mixed $value): mixed
    {
        if ($value === null || is_scalar($value) || $value instanceof RawExpression) {
            return $value;
        }

        throw new QueryException(sprintf(
            'INSERT values must be scalar, null, or RawExpression; %s given.',
            get_debug_type($value)
        ));
    }

    /**
     * PHP 8.0-compatible equivalent of array_is_list().
     *
     * @param array<int|string, mixed> $array
     */
    private function isList(array $array): bool
    {
        if ($array === []) {
            return true;
        }

        return array_keys($array) === range(0, count($array) - 1);
    }
}
