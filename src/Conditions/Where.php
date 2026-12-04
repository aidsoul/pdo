<?php

declare(strict_types=1);

namespace Aidsoul\Pdo\Conditions;

use Aidsoul\Pdo\Exceptions\QueryException;
use Aidsoul\Pdo\RawExpression;
use Aidsoul\Pdo\SqlQuoter;

/**
 * Immutable representation of a single WHERE / HAVING predicate or grouped expression.
 *
 * @author aidsoul <work-aidsoul@outlook.com>
 * @license MIT
 */
class Where implements WhereInterface
{
    private string $boolean;

    private string|RawExpression|null $column;

    private ?string $operator;

    /** @var mixed */
    private mixed $value;

    /** @var array<int, mixed> */
    private array $params = [];

    private ?string $rawGroupSql = null;

    private bool $isNullCheck = false;

    private bool $isInList = false;

    /**
     * @param string|RawExpression|null $column
     * @param string|null               $operator
     * @param mixed                     $value
     * @param string                    $boolean
     * @param array<int, mixed>         $params
     */
    private function __construct(
        string|RawExpression|null $column,
        ?string $operator,
        mixed $value,
        string $boolean = 'AND',
        array $params = [],
        ?string $rawGroupSql = null,
        bool $isNullCheck = false,
        bool $isInList = false
    ) {
        $normalizedBoolean = strtoupper(trim($boolean));
        if ($normalizedBoolean !== 'AND' && $normalizedBoolean !== 'OR') {
            throw new QueryException(sprintf('Invalid boolean operator "%s". Expected AND or OR.', $boolean));
        }

        $this->column = $column;
        $this->operator = $operator;
        $this->value = $value;
        $this->boolean = $normalizedBoolean;
        $this->params = $params;
        $this->rawGroupSql = $rawGroupSql;
        $this->isNullCheck = $isNullCheck;
        $this->isInList = $isInList;
    }

    public static function comparison(
        string|RawExpression $column,
        string $operator,
        mixed $value,
        string $boolean = 'AND',
        ?SqlQuoter $quoter = null
    ): self {
        $quoter = $quoter ?? new SqlQuoter();
        $validatedOp = $quoter->validateOperator($operator);

        if ($validatedOp === 'IN' || $validatedOp === 'NOT IN') {
            if (!is_array($value)) {
                throw new QueryException(sprintf('Operator "%s" requires an array of values.', $validatedOp));
            }

            if ($column instanceof RawExpression) {
                throw new QueryException('IN/NOT IN requires a column name string.');
            }

            return self::inList($column, $value, $validatedOp === 'NOT IN', $boolean);
        }

        if ($value === null) {
            if ($column instanceof RawExpression) {
                if ($validatedOp === '=' || $validatedOp === 'IS') {
                    return new self($column, 'IS NULL', null, $boolean, [], null, true);
                }
                if ($validatedOp === '!=' || $validatedOp === '<>' || $validatedOp === 'IS NOT') {
                    return new self($column, 'IS NOT NULL', null, $boolean, [], null, true);
                }
            } else {
                if ($validatedOp === '=' || $validatedOp === 'IS') {
                    return self::nullCheck($column, false, $boolean);
                }
                if ($validatedOp === '!=' || $validatedOp === '<>' || $validatedOp === 'IS NOT') {
                    return self::nullCheck($column, true, $boolean);
                }
            }

            throw new QueryException(sprintf('Operator "%s" cannot be used with a NULL value.', $validatedOp));
        }

        if ($validatedOp === 'IS' || $validatedOp === 'IS NOT') {
            throw new QueryException(sprintf('Operator "%s" can only be used with NULL.', $validatedOp));
        }

        if ($value instanceof RawExpression) {
            return new self($column, $validatedOp, $value, $boolean, []);
        }

        if (!is_scalar($value)) {
            throw new QueryException(sprintf(
                'WHERE value must be scalar, null, array (for IN/NOT IN), or RawExpression; %s given.',
                get_debug_type($value)
            ));
        }

        return new self($column, $validatedOp, $value, $boolean, [$value]);
    }

    public static function nullCheck(string $column, bool $not = false, string $boolean = 'AND'): self
    {
        return new self(
            column: $column,
            operator: $not ? 'IS NOT NULL' : 'IS NULL',
            value: null,
            boolean: $boolean,
            params: [],
            isNullCheck: true
        );
    }

    /**
     * @param string            $column
     * @param array<int, mixed> $values
     * @param bool              $not
     * @param string            $boolean
     */
    public static function inList(string $column, array $values, bool $not = false, string $boolean = 'AND'): self
    {
        $normalizedValues = array_values($values);
        foreach ($normalizedValues as $item) {
            if (!is_scalar($item)) {
                throw new QueryException(sprintf(
                    'Values for IN/NOT IN must be scalar; %s given.',
                    get_debug_type($item)
                ));
            }
        }

        return new self(
            column: $column,
            operator: $not ? 'NOT IN' : 'IN',
            value: $normalizedValues,
            boolean: $boolean,
            params: $normalizedValues,
            isInList: true
        );
    }

    /**
     * @param string            $groupSql
     * @param array<int, mixed> $params
     * @param string            $boolean
     */
    public static function group(string $groupSql, array $params, string $boolean = 'AND'): self
    {
        return new self(
            column: null,
            operator: null,
            value: null,
            boolean: $boolean,
            params: array_values($params),
            rawGroupSql: "({$groupSql})"
        );
    }

    public function getBoolean(): string
    {
        return $this->boolean;
    }

    public function toSql(?SqlQuoter $quoter = null): string
    {
        if ($this->rawGroupSql !== null) {
            return $this->rawGroupSql;
        }

        $quoter = $quoter ?? new SqlQuoter();
        $quotedColumn = $this->column instanceof RawExpression
            ? $this->column->getValue()
            : $quoter->quoteColumn((string) $this->column);

        if ($this->isNullCheck) {
            return "{$quotedColumn} {$this->operator}";
        }

        if ($this->isInList) {
            if ($this->params === []) {
                // Safe SQL equivalent for empty IN () / NOT IN () lists
                return $this->operator === 'NOT IN' ? '1 = 1' : '1 = 0';
            }

            $placeholders = implode(', ', array_fill(0, count($this->params), '?'));

            return "{$quotedColumn} {$this->operator} ({$placeholders})";
        }

        if ($this->value instanceof RawExpression) {
            return "{$quotedColumn} {$this->operator} {$this->value->getValue()}";
        }

        return "{$quotedColumn} {$this->operator} ?";
    }

    public function get(?SqlQuoter $quoter = null): string
    {
        return $this->toSql($quoter);
    }

    /**
     * @return array<int, mixed>
     */
    public function getParams(): array
    {
        return $this->params;
    }
}
