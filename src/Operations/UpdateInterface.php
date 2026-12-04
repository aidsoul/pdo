<?php

declare(strict_types=1);

namespace Aidsoul\Pdo\Operations;

/**
 * Update query builder contract.
 *
 * @author aidsoul <work-aidsoul@outlook.com>
 * @license MIT
 */
interface UpdateInterface extends OperationInterface, WhereInterface
{
    /**
     * Sets the target table for the UPDATE query.
     */
    public function table(string $table): static;

    /**
     * Adds column-value assignments to the SET clause.
     *
     * @param array<string, mixed> $columns
     */
    public function set(array $columns): static;
}
