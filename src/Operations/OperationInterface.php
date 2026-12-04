<?php

declare(strict_types=1);

namespace Aidsoul\Pdo\Operations;

use PDOStatement;

/**
 * Common contract for all executable query builder operations.
 *
 * @author aidsoul <work-aidsoul@outlook.com>
 * @license MIT
 */
interface OperationInterface
{
    /**
     * Compiles and returns the parameterized SQL string.
     */
    public function toSql(): string;

    /**
     * Returns bound parameter values in SQL execution order.
     *
     * @return array<int, mixed>
     */
    public function getParams(): array;

    /**
     * Executes the compiled query against the database.
     */
    public function execute(): static;

    /**
     * Returns the number of rows affected by the last execution.
     */
    public function rowCount(): int;

    /**
     * Returns the PDOStatement produced by the last execution, if any.
     */
    public function getLastStatement(): ?PDOStatement;
}
