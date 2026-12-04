<?php

declare(strict_types=1);

namespace Aidsoul\Pdo\Operations;

/**
 * Delete query builder contract.
 *
 * @author aidsoul <work-aidsoul@outlook.com>
 * @license MIT
 */
interface DeleteInterface extends OperationInterface, WhereInterface
{
    /**
     * Sets the target table for the DELETE query.
     */
    public function from(string $table): static;
}
