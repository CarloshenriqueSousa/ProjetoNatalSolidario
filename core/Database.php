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
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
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

    /**
     * Por que o sistema ainda não abre: null quando está pronto, senão um motivo curto e sem senhas
     * ('conexao', 'tabelas' ou 'diretor'). O detalhe técnico vai para storage/logs/php-error.log.
     */
    public static function motivoNaoInstalado(): ?string
    {
        try {
            self::pdo();
        } catch (Throwable $e) {
            error_log('Sistema não instalado: sem conexão com o banco ' . DB_DRIVER . ' (' . (DB_DRIVER === 'sqlite' ? DB_SQLITE : DB_USER . '@' . DB_HOST . ':' . DB_PORT . '/' . DB_NAME) . '): ' . $e->getMessage());
            return 'conexao';
        }
        if (!self::isInstalled()) {
            error_log('Sistema não instalado: o banco ' . DB_NAME . ' conecta, mas não tem as tabelas (database/install.php não rodou).');
            return 'tabelas';
        }
        if (!self::value("SELECT COUNT(*) FROM usuarios WHERE perfil = 'admin'")) {
            error_log('Sistema não instalado: tabelas criadas, mas sem diretor (NS_ADMIN_* vazios ou inválidos no .env quando o install.php rodou).');
            return 'diretor';
        }
        return null;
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
