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
 * Class for constructing and executing UPDATE queries.
 *
 * @author aidsoul <work-aidsoul@outlook.com>
 * @license MIT
 */
class Update extends Connect implements UpdateInterface
{
    use WhereTrait;

    private string $table = '';

    /** @var array<string, mixed> */
    private array $assignments = [];

    public function __construct(PDO|Db $dbh, string $table = '', ?SqlQuoter $quoter = null)
    {
        parent::__construct($dbh, $quoter);
        $this->table = trim($table);
    }

    public function table(string $table): static
    {
        if (trim($table) === '') {
            throw new QueryException('UPDATE table name cannot be empty.');
        }

        $this->table = trim($table);

        return $this;
    }

    /**
     * @param array<string, mixed> $columns
     */
    public function set(array $columns): static
    {
        if ($columns === []) {
            throw new QueryException('UPDATE set() requires at least one column assignment.');
        }

        foreach ($columns as $column => $value) {
            if (!is_string($column) || trim($column) === '') {
                throw new QueryException('UPDATE column names must be non-empty strings.');
            }

            if ($value !== null && !is_scalar($value) && !$value instanceof RawExpression) {
                throw new QueryException(sprintf(
                    'UPDATE value for column "%s" must be scalar, null, or RawExpression; %s given.',
                    $column,
                    get_debug_type($value)
                ));
            }

            $this->assignments[$column] = $value;
        }

        return $this;
    }

    public function toSql(): string
    {
        if ($this->table === '') {
            throw new QueryException('UPDATE query requires a target table.');
        }

        if ($this->assignments === []) {
            throw new QueryException('UPDATE query requires at least one SET assignment.');
        }

        $quoter = $this->getQuoter();
        $setParts = [];

        foreach ($this->assignments as $column => $value) {
            $quotedColumn = $quoter->quoteColumn($column);
            if ($value instanceof RawExpression) {
                $setParts[] = "{$quotedColumn} = {$value->getValue()}";
            } else {
                $setParts[] = "{$quotedColumn} = ?";
            }
        }

        $sql = sprintf('UPDATE %s SET %s', $quoter->quoteTable($this->table), implode(', ', $setParts));

        $whereClause = $this->renderWhereClause();
        if ($whereClause !== '') {
            $sql .= ' ' . $whereClause;
        }

        return $sql;
    }

    /**
     * Always returns SET parameters followed by WHERE parameters regardless of call order.
     *
     * @return array<int, mixed>
     */
    public function getParams(): array
    {
        $setParams = [];
        foreach ($this->assignments as $value) {
            if (!$value instanceof RawExpression) {
                $setParams[] = $value;
            }
        }

        return array_merge($setParams, $this->getWhereParams());
    }
}
