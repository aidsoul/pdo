<?php

declare(strict_types=1);

namespace Aidsoul\Pdo;

use Aidsoul\Pdo\Exceptions\QueryException;
use PDO;

/**
 * Validates and quotes SQL identifiers, operators, and sort directions
 * according to the active PDO driver.
 *
 * @author aidsoul <work-aidsoul@outlook.com>
 * @license MIT
 */
final class SqlQuoter
{
    private const IDENTIFIER_SEGMENT_PATTERN = '/^[a-zA-Z_][a-zA-Z0-9_]*$/';

    /** @var array<string, bool> */
    private const ALLOWED_OPERATORS = [
        '=' => true,
        '!=' => true,
        '<>' => true,
        '<' => true,
        '>' => true,
        '<=' => true,
        '>=' => true,
        'LIKE' => true,
        'NOT LIKE' => true,
        'ILIKE' => true,
        'NOT ILIKE' => true,
        'IS' => true,
        'IS NOT' => true,
        'IN' => true,
        'NOT IN' => true,
    ];

    /** @var array<string, bool> */
    private const ALLOWED_JOIN_TYPES = [
        'JOIN' => true,
        'INNER JOIN' => true,
        'LEFT JOIN' => true,
        'RIGHT JOIN' => true,
        'FULL JOIN' => true,
        'CROSS JOIN' => true,
    ];

    private string $driver;

    public function __construct(string $driver = 'ansi')
    {
        $this->driver = strtolower(trim($driver));
    }

    public static function fromPdo(PDO $pdo): self
    {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        return new self(is_string($driver) ? $driver : 'ansi');
    }

    public static function fromDsn(string $dsn): self
    {
        $colonPos = strpos($dsn, ':');
        if ($colonPos === false) {
            return new self('ansi');
        }

        return new self(substr($dsn, 0, $colonPos));
    }

    public function getDriver(): string
    {
        return $this->driver;
    }

    /**
     * Validates and quotes a table name (supports `table`, `schema.table`, and `AS alias`).
     */
    public function quoteTable(string $table): string
    {
        return $this->quoteIdentifierExpression($table, false);
    }

    /**
     * Validates and quotes a column name (supports `col`, `table.col`, `AS alias`, and optional `*` / `table.*`).
     */
    public function quoteColumn(string $column, bool $allowWildcard = false): string
    {
        return $this->quoteIdentifierExpression($column, $allowWildcard);
    }

    /**
     * Quotes a single validated identifier segment according to the PDO driver.
     */
    public function quoteSegment(string $segment): string
    {
        if (!preg_match(self::IDENTIFIER_SEGMENT_PATTERN, $segment)) {
            throw new QueryException(sprintf('Invalid SQL identifier "%s".', $segment));
        }

        return match ($this->driver) {
            'mysql', 'mariadb' => "`{$segment}`",
            'sqlsrv' => "[{$segment}]",
            default => "\"{$segment}\"",
        };
    }

    /**
     * Validates and normalizes a WHERE/HAVING/ON comparison operator.
     */
    public function validateOperator(string $operator): string
    {
        $normalized = strtoupper((string) preg_replace('/\s+/', ' ', trim($operator)));

        if (!isset(self::ALLOWED_OPERATORS[$normalized])) {
            throw new QueryException(sprintf('Invalid SQL operator "%s".', $operator));
        }

        return $normalized;
    }

    /**
     * Validates and normalizes an ORDER BY direction (`ASC` or `DESC`).
     */
    public function validateDirection(string $direction): string
    {
        $normalized = strtoupper(trim($direction));

        if ($normalized !== 'ASC' && $normalized !== 'DESC') {
            throw new QueryException(sprintf('Invalid sort direction "%s". Expected ASC or DESC.', $direction));
        }

        return $normalized;
    }

    /**
     * Validates and normalizes a JOIN type.
     */
    public function validateJoinType(string $joinType): string
    {
        $normalized = strtoupper((string) preg_replace('/\s+/', ' ', trim($joinType)));

        if (!isset(self::ALLOWED_JOIN_TYPES[$normalized])) {
            throw new QueryException(sprintf('Invalid JOIN type "%s".', $joinType));
        }

        return $normalized;
    }

    /**
     * Extracts the effective table name or alias from a table reference (e.g. `users AS u` -> `u`).
     */
    public function extractTableReference(string $table): string
    {
        $trimmed = trim($table);
        if ($trimmed === '') {
            throw new QueryException('Table name cannot be empty.');
        }

        if (preg_match('/^(.+?)\s+AS\s+([a-zA-Z_][a-zA-Z0-9_]*)$/i', $trimmed, $matches)) {
            return $matches[2];
        }

        return $trimmed;
    }

    private function quoteIdentifierExpression(string $identifier, bool $allowWildcard): string
    {
        $trimmed = trim($identifier);
        if ($trimmed === '') {
            throw new QueryException('SQL identifier cannot be empty.');
        }

        if ($trimmed === '*') {
            if (!$allowWildcard) {
                throw new QueryException('Wildcard "*" is not allowed in this context.');
            }

            return '*';
        }

        $alias = null;
        if (preg_match('/^(.+?)\s+AS\s+([^\s]+)$/i', $trimmed, $matches)) {
            $trimmed = trim($matches[1]);
            $alias = $this->quoteSegment(trim($matches[2]));
        }

        $parts = explode('.', $trimmed);
        if (count($parts) > 3) {
            throw new QueryException(sprintf('Invalid SQL identifier "%s".', $identifier));
        }

        $quotedParts = [];
        $lastIndex = count($parts) - 1;

        foreach ($parts as $index => $part) {
            if ($part === '*' && $allowWildcard && $index === $lastIndex && $alias === null) {
                $quotedParts[] = '*';
            } else {
                $quotedParts[] = $this->quoteSegment($part);
            }
        }

        $result = implode('.', $quotedParts);

        return $alias !== null ? "{$result} AS {$alias}" : $result;
    }
}
