<?php

declare(strict_types=1);

namespace Aidsoul\Pdo\Operations;

use Closure;

/**
 * Fluent WHERE clause contract for query builder operations.
 *
 * @author aidsoul <work-aidsoul@outlook.com>
 * @license MIT
 */
interface WhereInterface
{
    /**
     * Adds a WHERE condition (or AND condition if WHERE already started) or a parenthesized group.
     */
    public function where(
        string|Closure $column,
        string $whereType = '=',
        mixed $value = null
    ): static;

    /**
     * Adds an AND condition or parenthesized group.
     */
    public function and(
        string|Closure $column,
        string $whereType = '=',
        mixed $value = null
    ): static;

    /**
     * Alias for and().
     */
    public function andWhere(
        string|Closure $column,
        string $whereType = '=',
        mixed $value = null
    ): static;

    /**
     * Adds an OR condition or parenthesized group.
     */
    public function or(
        string|Closure $column,
        string $whereType = '=',
        mixed $value = null
    ): static;

    /**
     * Alias for or().
     */
    public function orWhere(
        string|Closure $column,
        string $whereType = '=',
        mixed $value = null
    ): static;

    /**
     * Adds a WHERE column IN (...) condition.
     *
     * @param string            $column
     * @param array<int, mixed> $values
     * @param string            $boolean
     */
    public function whereIn(string $column, array $values, string $boolean = 'AND'): static;

    /**
     * Adds a WHERE column NOT IN (...) condition.
     *
     * @param string            $column
     * @param array<int, mixed> $values
     * @param string            $boolean
     */
    public function whereNotIn(string $column, array $values, string $boolean = 'AND'): static;

    /**
     * Adds an OR column IN (...) condition.
     *
     * @param string            $column
     * @param array<int, mixed> $values
     */
    public function orWhereIn(string $column, array $values): static;

    /**
     * Adds an OR column NOT IN (...) condition.
     *
     * @param string            $column
     * @param array<int, mixed> $values
     */
    public function orWhereNotIn(string $column, array $values): static;

    /**
     * Adds a WHERE column IS NULL condition.
     */
    public function whereNull(string $column, string $boolean = 'AND'): static;

    /**
     * Adds a WHERE column IS NOT NULL condition.
     */
    public function whereNotNull(string $column, string $boolean = 'AND'): static;

    /**
     * Adds an OR column IS NULL condition.
     */
    public function orWhereNull(string $column): static;

    /**
     * Adds an OR column IS NOT NULL condition.
     */
    public function orWhereNotNull(string $column): static;
}
