<?php

declare(strict_types=1);

namespace Aidsoul\Pdo;

use Aidsoul\Pdo\Exceptions\QueryException;

/**
 * Explicit wrapper for trusted raw SQL expressions (e.g. COUNT(*), NOW()).
 *
 * @author aidsoul <work-aidsoul@outlook.com>
 * @license MIT
 */
final class RawExpression
{
    private string $expression;

    public function __construct(string $expression)
    {
        $trimmed = trim($expression);
        if ($trimmed === '') {
            throw new QueryException('Raw SQL expression cannot be empty.');
        }

        $this->expression = $trimmed;
    }

    public function getValue(): string
    {
        return $this->expression;
    }

    public function __toString(): string
    {
        return $this->expression;
    }
}
