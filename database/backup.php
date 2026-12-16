<?php
/**
 * Backup diário (cron do hPanel ou linha de comando), sem argumentos e só em PHP (sem mysqldump):
 *
 *   php database/backup.php
 *
 * Grava em NS_BACKUP_DIR (padrão storage/backups):
 *   db_AAAA-MM-DD_HHMMSS.sql.gz       banco inteiro, importável pelo phpMyAdmin (Importar)
 *   uploads_AAAA-MM-DD_HHMMSS.zip     public/uploads, para extrair de volta pelo Gerenciador de Arquivos
 * e apaga os db_* e uploads_* com mais de 14 dias. Log em storage/logs/backup.log. Só para MySQL.
 */
require_once __DIR__ . '/cli.php';
require_once __DIR__ . '/../core/bootstrap.php';

const NS_BACKUP_DIAS = 14;
$log = ns_logger('backup');

if (Database::driver() !== 'mysql') {
    $log('AVISO', 'O banco é SQLite: o backup só se aplica ao MySQL. Nada foi feito.');
    exit(0);
}

$dir = ns_backup_dir();
$quando = date('Y-m-d_His');
$tmp = [];
try {
    if (!is_dir($dir) && !mkdir($dir, 0700, true)) throw new RuntimeException("não foi possível criar a pasta $dir");

    // Banco: escreve num .tmp e só renomeia no fim, para nunca deixar um backup pela metade com o nome final.
    $arquivo = "$dir/db_$quando.sql.gz";
    $tmp[] = $gzTmp = "$arquivo.tmp";
    $gz = gzopen($gzTmp, 'wb6');
    if ($gz === false) throw new RuntimeException("não foi possível gravar $gzTmp");
    $pdo = Database::pdo();
    $pdo->exec("SET time_zone = '+00:00'");
    // Mesma ideia do --single-transaction: uma foto consistente sem travar o site.
    $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
    $tabelas = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
    gzwrite($gz, "-- Natal Solidário: backup do banco em $quando\n"
        . "SET NAMES utf8mb4;\nSET time_zone = '+00:00';\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\nSET FOREIGN_KEY_CHECKS = 0;\n");
    // Linha a linha (sem buffer do lado do PHP): a memória não cresce com o tamanho do banco.
    $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
    $pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
    $linhas = 0;
    foreach ($tabelas as $t) {
        $q = '`' . str_replace('`', '``', $t) . '`';
        $stmt = $pdo->query("SHOW CREATE TABLE $q");
        $create = $stmt->fetch(PDO::FETCH_NUM)[1];
        $stmt->closeCursor();
        gzwrite($gz, "\nDROP TABLE IF EXISTS $q;\n$create;\n");
        $stmt = $pdo->query("SELECT * FROM $q");
        $lote = '';
        $colunas = null;
        while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
            $colunas ??= implode(',', array_map(static fn ($c) => '`' . str_replace('`', '``', $c) . '`', array_keys($row)));
            $lote .= ($lote === '' ? '' : ',') . '(' . implode(',', array_map(static fn ($v) => $v === null ? 'NULL' : $pdo->quote($v), $row)) . ')';
            $linhas++;
            // INSERTs de até ~512 KB: cabem no max_allowed_packet e no limite de importação do phpMyAdmin.
            if (strlen($lote) > 512 * 1024) {
                gzwrite($gz, "INSERT INTO $q ($colunas) VALUES $lote;\n");
                $lote = '';
            }
        }
        $stmt->closeCursor();
        if ($lote !== '') gzwrite($gz, "INSERT INTO $q ($colunas) VALUES $lote;\n");
    }
    $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
    $pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, false);
    $pdo->exec('COMMIT');
    gzwrite($gz, "\nSET FOREIGN_KEY_CHECKS = 1;\n");
    if (!gzclose($gz) || !rename($gzTmp, $arquivo)) throw new RuntimeException("não foi possível gravar $arquivo");
    chmod($arquivo, 0600);
    $log('OK', sprintf('banco: %s (%d tabelas, %d linhas, %.1f KB)', basename($arquivo), count($tabelas), $linhas, filesize($arquivo) / 1024));

    // Uploads: tudo de public/uploads menos o .htaccess (que já vem com o sistema).
    $uploads = ROOT_PATH . '/public/uploads';
    $zipFinal = "$dir/uploads_$quando.zip";
    $tmp[] = $zipTmp = "$zipFinal.tmp";
    $zip = new ZipArchive();
    if ($zip->open($zipTmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException("não foi possível gravar $zipTmp");
    $arquivos = 0;
    if (is_dir($uploads)) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($uploads, FilesystemIterator::SKIP_DOTS)) as $f) {
            if (!$f->isFile() || $f->getFilename() === '.htaccess') continue;
            $zip->addFile($f->getPathname(), str_replace('\\', '/', substr($f->getPathname(), strlen($uploads) + 1)));
            $arquivos++;
        }
    }
    if (!$zip->close()) throw new RuntimeException("não foi possível gravar $zipTmp");
    if ($arquivos === 0) {
        @unlink($zipTmp);
        $log('OK', 'uploads: nenhum arquivo enviado ainda, zip não gerado');
    } else {
        if (!rename($zipTmp, $zipFinal)) throw new RuntimeException("não foi possível gravar $zipFinal");
        chmod($zipFinal, 0600);
        $log('OK', sprintf('uploads: %s (%d arquivos, %.1f KB)', basename($zipFinal), $arquivos, filesize($zipFinal) / 1024));
    }
} catch (Throwable $e) {
    if (isset($gz) && is_resource($gz)) gzclose($gz);
    foreach ($tmp as $t) @unlink($t);
    // Os backups antigos só saem depois de um backup novo completo.
    $log('ERRO', 'backup falhou: ' . $e->getMessage());
    exit(1);
}

$limite = time() - NS_BACKUP_DIAS * 86400;
foreach (array_merge(glob("$dir/db_*") ?: [], glob("$dir/uploads_*") ?: []) as $antigo) {
    if (is_file($antigo) && filemtime($antigo) < $limite && unlink($antigo)) $log('OK', 'apagado (mais de ' . NS_BACKUP_DIAS . ' dias): ' . basename($antigo));
}
$log('OK', 'backup concluído em ' . $dir);
