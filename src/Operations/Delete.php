<?php

declare(strict_types=1);

namespace Aidsoul\Pdo\Operations;

use Aidsoul\Pdo\Connect;
use Aidsoul\Pdo\Db;
use Aidsoul\Pdo\Exceptions\QueryException;
use Aidsoul\Pdo\SqlQuoter;
use PDO;

/**
 * Class for constructing and executing DELETE queries.
 *
 * @author aidsoul <work-aidsoul@outlook.com>
 * @license MIT
 */
class Delete extends Connect implements DeleteInterface
{
    use WhereTrait;

    private string $table = '';

    public function __construct(PDO|Db $dbh, string $table = '', ?SqlQuoter $quoter = null)
    {
        parent::__construct($dbh, $quoter);
        $this->table = trim($table);
    }

    public function from(string $table): static
    {
        if (trim($table) === '') {
            throw new QueryException('DELETE table name cannot be empty.');
        }

        $this->table = trim($table);

        return $this;
    }

    public function toSql(): string
    {
        if ($this->table === '') {
            throw new QueryException('DELETE query requires a FROM table.');
        }

        $sql = sprintf('DELETE FROM %s', $this->getQuoter()->quoteTable($this->table));

        $whereClause = $this->renderWhereClause();
        if ($whereClause !== '') {
            $sql .= ' ' . $whereClause;
        }

        return $sql;
    }

    /**
     * @return array<int, mixed>
     */
    public function getParams(): array
    {
        return $this->getWhereParams();
    }
}
