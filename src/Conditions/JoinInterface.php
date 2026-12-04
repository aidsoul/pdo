<?php

declare(strict_types=1);

namespace Aidsoul\Pdo\Conditions;

use Aidsoul\Pdo\SqlQuoter;

/**
 * Join clause interface.
 *
 * @author aidsoul <work-aidsoul@outlook.com>
 * @license MIT
 */
interface JoinInterface
{
    /**
     * Renders the JOIN clause using the given SQL quoter.
     */
    public function toSql(?SqlQuoter $quoter = null): string;

    /**
     * Alias for toSql().
     */
    public function get(?SqlQuoter $quoter = null): string;
}
