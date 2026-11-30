<?php
/**
 * Conexão PDO (Singleton) com suporte a MySQL/MariaDB e SQLite.
 * Todas as consultas do sistema usam prepared statements.
 */
class Database
{
    private static ?PDO $pdo = null;

    public static function driver(): string
    {
        return DB_DRIVER === 'sqlite' ? 'sqlite' : 'mysql';
    }

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $opts = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];
            if (self::driver() === 'sqlite') {
                $dir = dirname(DB_SQLITE);
                if (!is_dir($dir)) {
                    mkdir($dir, 0775, true);
                }
                self::$pdo = new PDO('sqlite:' . DB_SQLITE, null, null, $opts);
                self::$pdo->exec('PRAGMA foreign_keys = ON');
                self::$pdo->exec('PRAGMA journal_mode = WAL');
            } else {
                $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
                self::$pdo = new PDO($dsn, DB_USER, DB_PASS, $opts);
            }
        }
        return self::$pdo;
    }

    /** Executa uma consulta preparada e retorna o statement. */
    public static function run(string $sql, array $params = []): PDOStatement
    {
        [$sql, $params] = self::expandirRepetidos($sql, $params);
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /**
     * O MySQL (sem emulação) não aceita o mesmo parâmetro nomeado duas vezes na consulta.
     * Renomeia as repetições (:q, :q__2, ...) para que as buscas possam reutilizar o valor.
     */
    private static function expandirRepetidos(string $sql, array $params): array
    {
        if (!$params || array_is_list($params)) return [$sql, $params];
        $vistos = [];
        $sql = preg_replace_callback('/:[a-zA-Z_]\w*/', function ($m) use (&$vistos, &$params) {
            $k = $m[0];
            if (!array_key_exists($k, $params)) return $k;
            $vistos[$k] = ($vistos[$k] ?? 0) + 1;
            if ($vistos[$k] === 1) return $k;
            $novo = $k . '__' . $vistos[$k];
            $params[$novo] = $params[$k];
            return $novo;
        }, $sql);
        return [$sql, $params];
    }

    public static function all(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function value(string $sql, array $params = [])
    {
        $v = self::run($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    /** INSERT a partir de um array associativo. Retorna o ID gerado. */
    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $table,
            implode(', ', $cols),
            implode(', ', array_map(fn($c) => ':' . $c, $cols))
        );
        self::run($sql, array_combine(array_map(fn($c) => ':' . $c, $cols), array_values($data)));
        return (int) self::pdo()->lastInsertId();
    }

    /** UPDATE ... WHERE id = :id */
    public static function update(string $table, int $id, array $data): void
    {
        $sets = implode(', ', array_map(fn($c) => "$c = :$c", array_keys($data)));
        $params = [];
        foreach ($data as $k => $v) {
            $params[':' . $k] = $v;
        }
        $params[':__id'] = $id;
        self::run("UPDATE $table SET $sets WHERE id = :__id", $params);
    }

    public static function transaction(callable $fn)
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $result = $fn();
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** Verifica se o banco já foi instalado. */
    public static function isInstalled(): bool
    {
        try {
            self::pdo()->query('SELECT 1 FROM configuracoes LIMIT 1');
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }
}
