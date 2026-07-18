<?php
/**
 * LoggedPDO - PDO wrapper with query logging.
 *
 * Wraps PDO to automatically log all SQL queries with bound parameters,
 * execution time, and caller information. Highlights slow queries.
 */

if (class_exists('LoggedPDO', false)) {
    return;
}

class LoggedPDO
{
    private \PDO $pdo;
    private array $config;
    private int $queryCount = 0;
    private float $totalQueryTime = 0.0;
    private array $slowQueries = [];

    public function __construct(string $dsn, string $username, string $password, array $options = [])
    {
        $this->config = [
            'log_queries' => true,
            'slow_threshold' => 0.5, // seconds
        ];

        try {
            $this->pdo = new \PDO($dsn, $username, $password, $options);
            Logger::info('Database connection established', [
                'dsn' => preg_replace('/password=[^;]+/i', 'password=***', $dsn),
            ], 'db');
        } catch (\PDOException $e) {
            Logger::error('Database connection failed', [
                'dsn'   => preg_replace('/password=[^;]+/i', 'password=***', $dsn),
                'error' => $e->getMessage(),
                'code'  => $e->getCode(),
            ], 'db');
            throw $e;
        }
    }

    /**
     * Forward attribute set/get to underlying PDO.
     */
    public function setAttribute(int $attribute, mixed $value): bool
    {
        return $this->pdo->setAttribute($attribute, $value);
    }

    public function getAttribute(int $attribute): mixed
    {
        return $this->pdo->getAttribute($attribute);
    }

    /**
     * Prepare a statement, optionally logging it.
     */
    public function prepare(string $sql, array $options = []): \PDOStatement|false
    {
        $start = microtime(true);
        try {
            $stmt = $this->pdo->prepare($sql, $options);
            $time = microtime(true) - $start;
            $this->queryCount++;
            $this->totalQueryTime += $time;

            if ($this->config['log_queries']) {
                Logger::query($sql, [
                    'time'       => round($time, 4),
                    'type'       => 'prepare',
                    'query_count' => $this->queryCount,
                ]);
            }

            if ($time > $this->config['slow_threshold']) {
                $this->slowQueries[] = [
                    'sql'  => $sql,
                    'time' => $time,
                    'at'   => date('Y-m-d H:i:s'),
                ];
            }

            return $stmt;
        } catch (\PDOException $e) {
            $time = microtime(true) - $start;
            Logger::error('PDO prepare failed: ' . $e->getMessage(), [
                'sql'  => $sql,
                'time' => round($time, 4),
                'code' => $e->getCode(),
            ], 'db');
            throw $e;
        }
    }

    /**
     * Execute a query directly, logging it.
     */
    public function query(string $sql, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
    {
        $start = microtime(true);
        try {
            $result = $fetchMode === null
                ? $this->pdo->query($sql)
                : $this->pdo->query($sql, $fetchMode, ...$fetchModeArgs);
            $time = microtime(true) - $start;
            $this->queryCount++;
            $this->totalQueryTime += $time;

            if ($this->config['log_queries']) {
                Logger::query($sql, [
                    'time'       => round($time, 4),
                    'type'       => 'query',
                    'query_count' => $this->queryCount,
                ]);
            }

            if ($time > $this->config['slow_threshold']) {
                $this->slowQueries[] = [
                    'sql'  => $sql,
                    'time' => $time,
                    'at'   => date('Y-m-d H:i:s'),
                ];
            }

            return $result;
        } catch (\PDOException $e) {
            $time = microtime(true) - $start;
            Logger::error('PDO query failed: ' . $e->getMessage(), [
                'sql'  => $sql,
                'time' => round($time, 4),
                'code' => $e->getCode(),
            ], 'db');
            throw $e;
        }
    }

    /**
     * Execute an SQL statement and return the number of affected rows.
     */
    public function exec(string $sql): int|false
    {
        $start = microtime(true);
        try {
            $result = $this->pdo->exec($sql);
            $time = microtime(true) - $start;
            $this->queryCount++;
            $this->totalQueryTime += $time;

            if ($this->config['log_queries']) {
                Logger::query($sql, [
                    'time'       => round($time, 4),
                    'type'       => 'exec',
                    'affected'   => $result,
                    'query_count' => $this->queryCount,
                ]);
            }

            if ($time > $this->config['slow_threshold']) {
                $this->slowQueries[] = [
                    'sql'  => $sql,
                    'time' => $time,
                    'at'   => date('Y-m-d H:i:s'),
                ];
            }

            return $result;
        } catch (\PDOException $e) {
            $time = microtime(true) - $start;
            Logger::error('PDO exec failed: ' . $e->getMessage(), [
                'sql'  => $sql,
                'time' => round($time, 4),
                'code' => $e->getCode(),
            ], 'db');
            throw $e;
        }
    }

    /**
     * Begin a transaction.
     */
    public function beginTransaction(): bool
    {
        Logger::debug('BEGIN TRANSACTION', [], 'db');
        return $this->pdo->beginTransaction();
    }

    /**
     * Commit a transaction.
     */
    public function commit(): bool
    {
        Logger::debug('COMMIT', [], 'db');
        return $this->pdo->commit();
    }

    /**
     * Roll back a transaction.
     */
    public function rollBack(): bool
    {
        Logger::warn('ROLLBACK', [], 'db');
        return $this->pdo->rollBack();
    }

    /**
     * Check if inside a transaction.
     */
    public function inTransaction(): bool
    {
        return $this->pdo->inTransaction();
    }

    /**
     * Get the last inserted ID.
     */
    public function lastInsertId(?string $name = null): string|false
    {
        return $this->pdo->lastInsertId($name);
    }

    /**
     * Quote a string for safe use in queries.
     */
    public function quote(string $string, int $type = \PDO::PARAM_STR): string|false
    {
        return $this->pdo->quote($string, $type);
    }

    /**
     * Access the underlying PDO instance directly if needed.
     */
    public function getPdo(): \PDO
    {
        return $this->pdo;
    }

    // -----------------------------------------------------------------------
    //  Statistics
    // -----------------------------------------------------------------------

    public function getQueryCount(): int
    {
        return $this->queryCount;
    }

    public function getTotalQueryTime(): float
    {
        return $this->totalQueryTime;
    }

    public function getSlowQueries(): array
    {
        return $this->slowQueries;
    }

    public function resetStats(): void
    {
        $this->queryCount = 0;
        $this->totalQueryTime = 0.0;
        $this->slowQueries = [];
    }
}
