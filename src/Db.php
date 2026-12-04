<?php

declare(strict_types=1);

namespace Aidsoul\Pdo;

use Aidsoul\Pdo\Exceptions\QueryException;
use Aidsoul\Pdo\Operations\Delete;
use Aidsoul\Pdo\Operations\DeleteInterface;
use Aidsoul\Pdo\Operations\Insert;
use Aidsoul\Pdo\Operations\InsertInterface;
use Aidsoul\Pdo\Operations\Select;
use Aidsoul\Pdo\Operations\SelectInterface;
use Aidsoul\Pdo\Operations\Update;
use Aidsoul\Pdo\Operations\UpdateInterface;
use PDO;
use Throwable;

/**
 * Database connection facade and query builder entry point.
 *
 * Uses composition over PDO with lazy connection support and transaction helpers.
 *
 * @author aidsoul <work-aidsoul@outlook.com>
 * @license MIT
 */
class Db
{
    private ?PDO $pdo = null;

    private string $dsn;

    private ?string $username;

    private ?string $password;

    /** @var array<int, mixed> */
    private array $options;

    private SqlQuoter $quoter;

    /**
     * @param string            $dsn
     * @param string|null       $username
     * @param string|null       $password
     * @param array<int, mixed> $options
     */
    public function __construct(
        string $dsn,
        ?string $username = null,
        ?string $password = null,
        array $options = []
    ) {
        if (trim($dsn) === '') {
            throw new QueryException('PDO DSN cannot be empty.');
        }

        $this->dsn = $dsn;
        $this->username = $username;
        $this->password = $password;
        $this->options = $options;
        $this->quoter = SqlQuoter::fromDsn($dsn);
    }

    /**
     * Creates a Db instance wrapping an existing PDO connection.
     */
    public static function fromPdo(PDO $pdo): self
    {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $driverName = is_string($driver) ? $driver : 'ansi';

        $instance = new self("{$driverName}:existing");
        $instance->pdo = $pdo;
        $instance->quoter = SqlQuoter::fromPdo($pdo);

        return $instance;
    }

    /**
     * Wraps a trusted raw SQL expression for use in SELECT, SET, WHERE, or HAVING clauses.
     */
    public static function raw(string $expression): RawExpression
    {
        return new RawExpression($expression);
    }

    /**
     * Returns the underlying PDO instance, lazily establishing the connection on first call.
     */
    public function getPdo(): PDO
    {
        if ($this->pdo === null) {
            $this->pdo = new PDO(
                $this->dsn,
                $this->username,
                $this->password,
                $this->options + $this->getDefaultOptions()
            );
            $this->quoter = SqlQuoter::fromPdo($this->pdo);
        }

        return $this->pdo;
    }

    /**
     * Indicates whether the underlying PDO connection has been established.
     */
    public function isConnected(): bool
    {
        return $this->pdo !== null;
    }

    /**
     * Returns the driver-aware SQL identifier quoter.
     */
    public function getQuoter(): SqlQuoter
    {
        return $this->quoter;
    }

    /**
     * Starts a SELECT query builder.
     *
     * @param array<int, string|RawExpression> $columns
     */
    public function select(array $columns = ['*']): SelectInterface
    {
        return new Select($this, $columns, $this->quoter);
    }

    /**
     * Starts an INSERT query builder.
     *
     * @param array<int, string> $columns
     */
    public function insert(array $columns = []): InsertInterface
    {
        return new Insert($this, $columns, $this->quoter);
    }

    /**
     * Starts an UPDATE query builder.
     */
    public function update(string $tableName = ''): UpdateInterface
    {
        return new Update($this, $tableName, $this->quoter);
    }

    /**
     * Starts a DELETE query builder.
     */
    public function delete(string $tableName = ''): DeleteInterface
    {
        return new Delete($this, $tableName, $this->quoter);
    }

    /**
     * Executes a callback inside a database transaction, committing on success
     * and rolling back on any thrown error.
     *
     * @template T
     * @param callable(self): T $callback
     * @return T
     */
    public function transaction(callable $callback): mixed
    {
        $pdo = $this->getPdo();
        $startedTransaction = !$pdo->inTransaction();

        if ($startedTransaction) {
            $pdo->beginTransaction();
        }

        try {
            $result = $callback($this);
            if ($startedTransaction) {
                $pdo->commit();
            }

            return $result;
        } catch (Throwable $e) {
            if ($startedTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $e;
        }
    }

    public function beginTransaction(): bool
    {
        return $this->getPdo()->beginTransaction();
    }

    public function commit(): bool
    {
        return $this->getPdo()->commit();
    }

    public function rollBack(): bool
    {
        return $this->getPdo()->rollBack();
    }

    public function inTransaction(): bool
    {
        return $this->pdo !== null && $this->pdo->inTransaction();
    }

    public function lastInsertId(?string $name = null): string|false
    {
        return $this->getPdo()->lastInsertId($name);
    }

    /**
     * @codeCoverageIgnore
     *
     * @return array<int, mixed>
     */
    protected function getDefaultOptions(): array
    {
        return [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];
    }
}
