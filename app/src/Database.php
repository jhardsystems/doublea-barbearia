<?php
declare(strict_types=1);

namespace DoubleA;

use PDO;
use PDOStatement;

/**
 * Acesso à base de dados com PDO e consultas sempre parametrizadas.
 * Nomes de tabelas/colunas usados em insert()/update() vêm apenas do código, nunca do utilizador.
 */
final class Database
{
    private PDO $pdo;
    private string $driver;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    }

    public static function fromEnv(): self
    {
        $driver = Env::get('DB_DRIVER', 'mysql');
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ];

        if ($driver === 'sqlite') {
            $path = Env::get('DB_SQLITE_PATH', 'storage/database.sqlite');
            if (!preg_match('~^([a-zA-Z]:)?[\\\\/]~', $path)) {
                $path = APP_ROOT . '/' . $path;
            }
            $pdo = new PDO('sqlite:' . $path, null, null, $options);
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA busy_timeout = 5000');
            return new self($pdo);
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            Env::get('DB_HOST', 'localhost'),
            (int) Env::get('DB_PORT', '3306'),
            Env::get('DB_NAME', '')
        );
        $pdo = new PDO($dsn, Env::get('DB_USER', ''), Env::get('DB_PASS', ''), $options);
        $pdo->exec("SET time_zone = '+00:00'");
        $pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO'");
        return new self($pdo);
    }

    public function driver(): string
    {
        return $this->driver;
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /** @param array<int|string,mixed> $params */
    public function run(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $name = is_int($k) ? $k + 1 : (str_starts_with($k, ':') ? $k : ':' . $k);
            $type = match (true) {
                is_int($v) => PDO::PARAM_INT,
                is_bool($v) => PDO::PARAM_INT,
                $v === null => PDO::PARAM_NULL,
                default => PDO::PARAM_STR,
            };
            $stmt->bindValue($name, is_bool($v) ? (int) $v : $v, $type);
        }
        $stmt->execute();
        return $stmt;
    }

    /** @return list<array<string,mixed>> */
    public function all(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public function one(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public function value(string $sql, array $params = []): mixed
    {
        $v = $this->run($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    /** @param array<string,mixed> $data */
    public function insert(string $table, array $data): int
    {
        self::assertIdentifier($table);
        $cols = array_keys($data);
        array_walk($cols, [self::class, 'assertIdentifier']);
        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $table,
            implode(', ', $cols),
            implode(', ', array_map(static fn ($c) => ':' . $c, $cols))
        );
        $this->run($sql, $data);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string,mixed> $data
     * @param array<string,mixed> $where coluna => valor (igualdade)
     */
    public function update(string $table, array $data, array $where): int
    {
        self::assertIdentifier($table);
        $set = [];
        $params = [];
        foreach ($data as $col => $val) {
            self::assertIdentifier($col);
            $set[] = "$col = :s_$col";
            $params["s_$col"] = $val;
        }
        $cond = [];
        foreach ($where as $col => $val) {
            self::assertIdentifier($col);
            $cond[] = "$col = :w_$col";
            $params["w_$col"] = $val;
        }
        $sql = sprintf('UPDATE %s SET %s WHERE %s', $table, implode(', ', $set), implode(' AND ', $cond));
        return $this->run($sql, $params)->rowCount();
    }

    /**
     * Executa $fn numa transação. Com $forWrite = true, em SQLite usa BEGIN IMMEDIATE
     * (bloqueia escritas concorrentes desde o início); em MySQL usa READ COMMITTED,
     * combinado com SELECT ... FOR UPDATE em lockRows().
     *
     * @template T
     * @param callable(self):T $fn
     * @return T
     */
    public function transaction(callable $fn, bool $forWrite = false): mixed
    {
        if ($this->driver === 'sqlite') {
            $this->pdo->exec($forWrite ? 'BEGIN IMMEDIATE' : 'BEGIN');
        } else {
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
            $this->pdo->beginTransaction();
        }
        try {
            $result = $fn($this);
            $this->driver === 'sqlite' ? $this->pdo->exec('COMMIT') : $this->pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            try {
                $this->driver === 'sqlite' ? $this->pdo->exec('ROLLBACK') : $this->pdo->rollBack();
            } catch (\Throwable) {
                // a transação pode já ter sido terminada pelo motor
            }
            throw $e;
        }
    }

    /**
     * Bloqueia linhas (por id, ordem crescente para evitar deadlocks) até ao fim da transação.
     * Em SQLite o BEGIN IMMEDIATE já serializa as escritas, por isso não é necessário.
     *
     * @param list<int> $ids
     */
    public function lockRows(string $table, array $ids): void
    {
        if ($this->driver === 'sqlite' || $ids === []) {
            return;
        }
        self::assertIdentifier($table);
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $this->run("SELECT id FROM $table WHERE id IN ($ph) ORDER BY id FOR UPDATE", $ids)->fetchAll();
    }

    public function inClause(array $values): string
    {
        return implode(',', array_fill(0, max(1, count($values)), '?'));
    }

    private static function assertIdentifier(string $name): void
    {
        if (!preg_match('/^[a-z_][a-z0-9_]*$/', $name)) {
            throw new \InvalidArgumentException('Identificador SQL inválido');
        }
    }
}
