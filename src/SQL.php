<?php

declare(strict_types=1);

namespace Pipe;

use LogicException;
use PDO;
use PDOStatement;
use Throwable;

/**
 * Thin PDO helper: prepared queries, fetch shortcuts and transactions.
 *
 *     $db = (new Pipe\SQL())->configure('mysql:host=localhost;dbname=app;charset=utf8mb4', 'user', 'secret');
 *     $users = $db->query('SELECT * FROM users WHERE active = ?', [1])->all();
 *
 * configure() does not connect; the connection opens on the first query (lazy).
 * Rows are returned as objects (PDO::FETCH_OBJ); errors throw PDOException.
 */
class SQL
{
    private ?PDO $connection = null;

    /** @var (\Closure(): PDO)|null */
    private ?\Closure $connector = null;

    private ?PDOStatement $stmt = null;
    private bool $lastResult = false;

    /**
     * Configure a connection without opening it.
     *
     * @param array<int, mixed> $options PDO attributes; they override the defaults
     */
    public function configure(
        string $dsn,
        ?string $user = null,
        #[\SensitiveParameter] ?string $password = null,
        array $options = [],
    ): self {
        $defaults = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ,
        ];
        if (str_starts_with($dsn, 'mysql:')) {
            $defaults[PDO::ATTR_EMULATE_PREPARES] = false;
        }
        $options += $defaults;

        $this->connector = static fn (): PDO => new PDO($dsn, $user, $password, $options);
        $this->connection = null;
        $this->stmt = null;

        return $this;
    }

    /** Connect to MySQL/MariaDB immediately. */
    public function connect(
        string $host,
        string $user,
        #[\SensitiveParameter] string $password,
        string $dbname,
        int $port = 3306,
        string $encoding = "utf8mb4",
    ): self {
        $this->configure("mysql:host=$host;port=$port;dbname=$dbname;charset=$encoding", $user, $password);
        $this->pdo();

        return $this;
    }

    /**
     * The PDO connection, opened on first use.
     *
     * @throws LogicException when no connection was configured
     */
    public function pdo(): PDO
    {
        if ($this->connection === null) {
            if ($this->connector === null) {
                throw new LogicException('No database connection configured. Call configure() or connect() first.');
            }
            $this->connection = ($this->connector)();
        }

        return $this->connection;
    }

    public function connected(): bool
    {
        return $this->connection !== null;
    }

    /**
     * Run SQL without parameters (DDL, maintenance). Never put user input into $sql:
     * use query() with parameters instead.
     */
    public function raw(string $sql): self
    {
        $stmt = $this->pdo()->query($sql);
        $this->stmt = $stmt ?: null;
        $this->lastResult = $stmt !== false;

        return $this;
    }

    /** Prepare and execute $sql with positional (?) or named (:name) parameters. */
    public function query(string $sql, array $args = []): self
    {
        $this->stmt = $this->pdo()->prepare($sql);
        $this->lastResult = $this->stmt->execute($args);

        return $this;
    }

    /** Every row of the last query. */
    public function all(): array
    {
        return $this->statement()->fetchAll();
    }

    /** Next row of the last query, or null when there are no more rows. */
    public function first(): mixed
    {
        $row = $this->statement()->fetch();

        return $row === false ? null : $row;
    }

    /** First column of the next row (e.g. COUNT(*)), or null when there are no more rows. */
    public function one(): mixed
    {
        $value = $this->statement()->fetchColumn();

        return $value === false ? null : $value;
    }

    /** Rows affected by the last INSERT, UPDATE or DELETE. */
    public function rowCount(): int
    {
        return $this->statement()->rowCount();
    }

    /**
     * Statement of the last query. Each query() replaces it, so fetch results before running the next query.
     *
     * @throws LogicException when no query has run yet
     */
    public function statement(): PDOStatement
    {
        return $this->stmt ?? throw new LogicException('No query has been executed yet.');
    }

    public function lastInsertId(): string
    {
        return (string) $this->pdo()->lastInsertId();
    }

    public function lastResult(): bool
    {
        return $this->lastResult;
    }

    public function begin(): self
    {
        $this->pdo()->beginTransaction();

        return $this;
    }

    public function commit(): self
    {
        $this->pdo()->commit();

        return $this;
    }

    public function rollBack(): self
    {
        $this->pdo()->rollBack();

        return $this;
    }

    public function inTransaction(): bool
    {
        return $this->connection !== null && $this->connection->inTransaction();
    }

    /**
     * Run $callback($this) in a transaction: commit when it returns, roll back and rethrow when it throws.
     * Inside an already open transaction the callback simply joins it.
     */
    public function transaction(callable $callback): mixed
    {
        if ($this->inTransaction()) {
            return $callback($this);
        }

        $this->begin();
        try {
            $result = $callback($this);
            $this->commit();

            return $result;
        } catch (Throwable $e) {
            if ($this->inTransaction()) {
                $this->rollBack();
            }
            throw $e;
        }
    }

    /** Keeps credentials out of var_dump()/print_r(). */
    public function __debugInfo(): array
    {
        return [
            'configured' => $this->connector !== null,
            'connected' => $this->connected(),
            'inTransaction' => $this->inTransaction(),
        ];
    }
}
