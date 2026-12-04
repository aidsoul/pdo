<?php

declare(strict_types=1);

namespace Aidsoul\Pdo\Exceptions;

use InvalidArgumentException;

/**
 * Exception thrown when a query is constructed with invalid syntax, identifiers, or state.
 *
 * @author aidsoul <work-aidsoul@outlook.com>
 * @license MIT
 */
class QueryException extends InvalidArgumentException
{
}
