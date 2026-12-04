<?php

declare(strict_types=1);

namespace Aidsoul\Pdo\Conditions;

use Aidsoul\Pdo\Operations\WhereInterface as OperationsWhereInterface;
use Aidsoul\Pdo\Operations\WhereTrait;
use Aidsoul\Pdo\SqlQuoter;

/**
 * Builder for nested parenthesized WHERE condition groups.
 *
 * @author aidsoul <work-aidsoul@outlook.com>
 * @license MIT
 */
class WhereGroup implements OperationsWhereInterface
{
    use WhereTrait;

    private SqlQuoter $quoter;

    public function __construct(?SqlQuoter $quoter = null)
    {
        $this->quoter = $quoter ?? new SqlQuoter();
    }

    public function isEmpty(): bool
    {
        return $this->whereConditions === [];
    }

    public function toSql(): string
    {
        return $this->renderWhereBody();
    }

    /**
     * @return array<int, mixed>
     */
    public function getParams(): array
    {
        return $this->getWhereParams();
    }

    protected function getQuoter(): SqlQuoter
    {
        return $this->quoter;
    }
}
