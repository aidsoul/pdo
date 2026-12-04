<?php

declare(strict_types=1);

namespace Aidsoul\Pdo\Conditions;

use Aidsoul\Pdo\SqlQuoter;

/**
 * Condition clause interface.
 *
 * @author aidsoul <work-aidsoul@outlook.com>
 * @license MIT
 */
interface WhereInterface
{
    /**
     * Returns the boolean connector (`AND` or `OR`).
     */
    public function getBoolean(): string;

    /**
     * Renders the predicate SQL without the leading boolean connector.
     */
    public function toSql(?SqlQuoter $quoter = null): string;

    /**
     * Alias for toSql().
     */
    public function get(?SqlQuoter $quoter = null): string;

    /**
     * Returns bound parameter values in SQL order.
     *
     * @return array<int, mixed>
     */
    public function getParams(): array;
}
