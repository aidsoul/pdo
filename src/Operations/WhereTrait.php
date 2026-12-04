<?php

declare(strict_types=1);

namespace Aidsoul\Pdo\Operations;

use Aidsoul\Pdo\Conditions\Where;
use Aidsoul\Pdo\Conditions\WhereGroup;
use Aidsoul\Pdo\Conditions\WhereInterface as ConditionWhereInterface;
use Closure;

/**
 * Shared fluent WHERE clause builder with isolated condition and parameter state.
 *
 * @author aidsoul <work-aidsoul@outlook.com>
 * @license MIT
 */
trait WhereTrait
{
    /** @var array<int, ConditionWhereInterface> */
    protected array $whereConditions = [];

    /** @var array<int, mixed> */
    protected array $whereParams = [];

    public function where(
        string|Closure $column,
        string $whereType = '=',
        mixed $value = null
    ): static {
        $this->addCondition($column, $whereType, $value, 'AND');

        return $this;
    }

    public function and(
        string|Closure $column,
        string $whereType = '=',
        mixed $value = null
    ): static {
        $this->addCondition($column, $whereType, $value, 'AND');

        return $this;
    }

    public function andWhere(
        string|Closure $column,
        string $whereType = '=',
        mixed $value = null
    ): static {
        return $this->and($column, $whereType, $value);
    }

    public function or(
        string|Closure $column,
        string $whereType = '=',
        mixed $value = null
    ): static {
        $this->addCondition($column, $whereType, $value, 'OR');

        return $this;
    }

    public function orWhere(
        string|Closure $column,
        string $whereType = '=',
        mixed $value = null
    ): static {
        return $this->or($column, $whereType, $value);
    }

    /**
     * @param string            $column
     * @param array<int, mixed> $values
     * @param string            $boolean
     */
    public function whereIn(string $column, array $values, string $boolean = 'AND'): static
    {
        $condition = Where::inList($column, $values, false, $boolean);
        $this->appendWhereCondition($condition);

        return $this;
    }

    /**
     * @param string            $column
     * @param array<int, mixed> $values
     * @param string            $boolean
     */
    public function whereNotIn(string $column, array $values, string $boolean = 'AND'): static
    {
        $condition = Where::inList($column, $values, true, $boolean);
        $this->appendWhereCondition($condition);

        return $this;
    }

    /**
     * @param string            $column
     * @param array<int, mixed> $values
     */
    public function orWhereIn(string $column, array $values): static
    {
        return $this->whereIn($column, $values, 'OR');
    }

    /**
     * @param string            $column
     * @param array<int, mixed> $values
     */
    public function orWhereNotIn(string $column, array $values): static
    {
        return $this->whereNotIn($column, $values, 'OR');
    }

    public function whereNull(string $column, string $boolean = 'AND'): static
    {
        $this->appendWhereCondition(Where::nullCheck($column, false, $boolean));

        return $this;
    }

    public function whereNotNull(string $column, string $boolean = 'AND'): static
    {
        $this->appendWhereCondition(Where::nullCheck($column, true, $boolean));

        return $this;
    }

    public function orWhereNull(string $column): static
    {
        return $this->whereNull($column, 'OR');
    }

    public function orWhereNotNull(string $column): static
    {
        return $this->whereNotNull($column, 'OR');
    }

    protected function renderWhereClause(): string
    {
        $body = $this->renderWhereBody();

        return $body !== '' ? "WHERE {$body}" : '';
    }

    protected function renderWhereBody(): string
    {
        if ($this->whereConditions === []) {
            return '';
        }

        $quoter = $this->getQuoter();
        $segments = [];

        foreach ($this->whereConditions as $index => $condition) {
            $sql = $condition->toSql($quoter);
            if ($index === 0) {
                $segments[] = $sql;
            } else {
                $segments[] = "{$condition->getBoolean()} {$sql}";
            }
        }

        return implode(' ', $segments);
    }

    /**
     * @return array<int, mixed>
     */
    protected function getWhereParams(): array
    {
        return $this->whereParams;
    }

    private function addCondition(
        string|Closure $column,
        string $whereType,
        mixed $value,
        string $boolean
    ): void {
        if ($column instanceof Closure) {
            $group = new WhereGroup($this->getQuoter());
            $column($group);

            if (!$group->isEmpty()) {
                $this->appendWhereCondition(
                    Where::group($group->toSql(), $group->getParams(), $boolean)
                );
            }

            return;
        }

        $condition = Where::comparison($column, $whereType, $value, $boolean, $this->getQuoter());
        $this->appendWhereCondition($condition);
    }

    private function appendWhereCondition(ConditionWhereInterface $condition): void
    {
        $this->whereConditions[] = $condition;
        foreach ($condition->getParams() as $param) {
            $this->whereParams[] = $param;
        }
    }
}
