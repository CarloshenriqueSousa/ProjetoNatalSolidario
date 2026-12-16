<?php
/**
 * Base dos scripts de operação (install, verificar, backup), rodados pela tarefa de cron do hPanel.
 * Só pela linha de comando: chamados pela web respondem 404. Cada um grava o próprio log em storage/logs/<script>.log.
 * Só PHP (sem exec/mysqldump): em hospedagem compartilhada essas funções costumam estar desabilitadas.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// Só a configuração: verificar.php confere a versão do PHP antes do vendor/ (que exige 8.3) ser carregado.
require_once __DIR__ . '/../config/config.php';

/**
 * Devolve fn(status, mensagem, saída = "status mensagem"): imprime a saída (ERRO vai para o STDERR)
 * e acrescenta "AAAA-MM-DD HH:MM:SS status mensagem" ao log. Nunca passe senha nem dado pessoal.
 */
function ns_logger(string $script): Closure
{
    $arquivo = ROOT_PATH . "/storage/logs/$script.log";
    return static function (string $status, string $msg, ?string $saida = null) use ($arquivo): void {
        $saida ??= "$status $msg";
        $status === 'ERRO' ? fwrite(STDERR, "$saida\n") : print "$saida\n";
        if (!is_dir(dirname($arquivo))) @mkdir(dirname($arquivo), 0700, true);
        @file_put_contents($arquivo, date('Y-m-d H:i:s') . " $status $msg\n", FILE_APPEND | LOCK_EX);
    };
}

/** Pasta dos backups: NS_BACKUP_DIR ou storage/backups (protegida pelo .htaccess da raiz e pelo de storage/). */
function ns_backup_dir(): string
{
    return rtrim((string) ns_env('NS_BACKUP_DIR'), '/\\') ?: ROOT_PATH . '/storage/backups';
}
