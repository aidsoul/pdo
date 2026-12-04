<?php

declare(strict_types=1);

namespace Aidsoul\Pdo\Operations;

/**
 * Insert query builder contract.
 *
 * @author aidsoul <work-aidsoul@outlook.com>
 * @license MIT
 */
interface InsertInterface extends OperationInterface
{
    /**
     * Sets the target table for the INSERT query.
     */
    public function into(string $table): static;

    /**
     * Adds one row or multiple rows (batch insert) to insert.
     *
     * @param array<int|string, mixed> $values
     */
    public function values(array $values): static;

    /**
     * Returns the ID of the last inserted row or sequence value.
     */
    public function lastInsertId(?string $name = null): string|false;
}
