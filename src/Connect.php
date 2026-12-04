<?php

declare(strict_types=1);

namespace Aidsoul\Pdo;

use Aidsoul\Pdo\Exceptions\QueryException;
use Aidsoul\Pdo\Operations\OperationInterface;
use PDO;
use PDOStatement;

/**
 * Base class for executing prepared SQL operations.
 *
 * @author aidsoul <work-aidsoul@outlook.com>
 * @license MIT
 */
abstract class Connect implements OperationInterface
{
    protected ?PDOStatement $lastStatement = null;

    private PDO|Db $connection;

    private SqlQuoter $quoter;

    public function __construct(PDO|Db $dbh, ?SqlQuoter $quoter = null)
    {
        $this->connection = $dbh;
        $this->quoter = $quoter ?? ($dbh instanceof Db ? $dbh->getQuoter() : SqlQuoter::fromPdo($dbh));
    }

    /**
     * Executes a prepared SQL statement with typed parameter binding.
     *
     * Native PDOException instances are allowed to propagate untouched
     * so callers retain the SQLSTATE code, errorInfo, and stack trace.
     *
     * @param string             $query
     * @param array<int|string, mixed> $params
     *
     * @return PDOStatement
     */
    public function executeQuery(string $query, array $params = []): PDOStatement
    {
        if (trim($query) === '') {
            throw new QueryException('SQL query cannot be empty.');
        }

        $stmt = $this->getPdo()->prepare($query);

        foreach ($params as $key => $value) {
            $paramType = match (true) {
                is_int($value) => PDO::PARAM_INT,
                is_bool($value) => PDO::PARAM_BOOL,
                is_null($value) => PDO::PARAM_NULL,
                default => PDO::PARAM_STR,
            };

            $parameter = is_int($key) ? $key + 1 : $key;
            $stmt->bindValue($parameter, $value, $paramType);
        }

        $stmt->execute();
        $this->lastStatement = $stmt;

        return $stmt;
    }

    /**
     * Compiles and executes the current query builder operation.
     */
    public function execute(): static
    {
        $this->executeQuery($this->toSql(), $this->getParams());

        return $this;
    }

    /**
     * Returns the number of rows affected by the last executed statement.
     */
    public function rowCount(): int
    {
        return $this->lastStatement?->rowCount() ?? 0;
    }

    /**
     * Returns the underlying PDOStatement from the last execution, if any.
     */
    public function getLastStatement(): ?PDOStatement
    {
        return $this->lastStatement;
    }

    protected function getPdo(): PDO
    {
        return $this->connection instanceof Db ? $this->connection->getPdo() : $this->connection;
    }

    protected function getQuoter(): SqlQuoter
    {
        return $this->quoter;
    }
}
