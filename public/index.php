<?php
/**
 * Front controller — ponto de entrada único.
 * Rotas no formato index.php?r=modulo/acao (funciona em qualquer servidor, inclusive XAMPP em subpasta).
 */
require_once __DIR__ . '/../core/bootstrap.php';
require_once ROOT_PATH . '/database/Installer.php';

$routes = [
    // Autenticação e senha (Login / Recuperar senha)
    'login'                 => ['AuthController', 'login'],
    'logout'                => ['AuthController', 'logout'],
    'esqueci-senha'         => ['AuthController', 'esqueci'],
    'redefinir-senha'       => ['AuthController', 'redefinir'],
    'perfil'                => ['AuthController', 'perfil'],

    'dashboard'             => ['DashboardController', 'index'],
    'dashboard/personalizar'=> ['DashboardController', 'personalizar'],

    'turmas'                => ['TurmasController', 'index'],
    'turmas/ver'            => ['TurmasController', 'ver'],
    'turmas/salvar'         => ['TurmasController', 'salvar'],
    'turmas/salvar-cor'     => ['TurmasController', 'salvarCor'],
    'turmas/status'         => ['TurmasController', 'status'],

    'usuarios'              => ['UsuariosController', 'index'],
    'usuarios/form'         => ['UsuariosController', 'form'],
    'usuarios/salvar'       => ['UsuariosController', 'salvar'],
    'usuarios/status'       => ['UsuariosController', 'status'],
    'usuarios/link-senha'   => ['UsuariosController', 'linkSenha'],
    'usuarios/excluir'      => ['UsuariosController', 'excluir'],

    'estoque'               => ['EstoqueController', 'index'],
    'estoque/registros'     => ['EstoqueController', 'registros'],
    'estoque/registro'      => ['EstoqueController', 'registro'],
    'estoque/lotes'         => ['EstoqueController', 'lotes'],
    'estoque/contabilizar'  => ['EstoqueController', 'contabilizar'],
    'estoque/entregar-lote' => ['EstoqueController', 'entregarLote'],
    'estoque/desfazer-lote' => ['EstoqueController', 'desfazerLote'],
    'estoque/novo'          => ['EstoqueController', 'novo'],
    'estoque/salvar-lote'   => ['EstoqueController', 'salvarLote'],
    'estoque/produto'       => ['EstoqueController', 'produto'],
    'estoque/salvar-produto'=> ['EstoqueController', 'salvarProduto'],
    'estoque/excluir'       => ['EstoqueController', 'excluir'],
    'estoque/movimentar'    => ['EstoqueController', 'movimentar'],
    'estoque/movimentacoes' => ['EstoqueController', 'movimentacoes'],

    'rifas'                 => ['RifasController', 'index'],
    'rifas/novo'            => ['RifasController', 'novo'],
    'rifas/salvar'          => ['RifasController', 'salvar'],
    'rifas/ver'             => ['RifasController', 'ver'],
    'rifas/editar'          => ['RifasController', 'editar'],
    'rifas/entregar'        => ['RifasController', 'entregar'],
    'rifas/acerto'          => ['RifasController', 'acerto'],
    'rifas/acerto-geral'    => ['RifasController', 'acertoGeral'],
    'rifas/encerrar'        => ['RifasController', 'encerrar'],
    'rifas/pagar'           => ['RifasController', 'pagar'],
    'rifas/cancelar'        => ['RifasController', 'cancelar'],
    'rifas/excluir'         => ['RifasController', 'excluir'],

    'financeiro'            => ['FinanceiroController', 'index'],
    'financeiro/salvar'     => ['FinanceiroController', 'salvar'],
    'financeiro/excluir'    => ['FinanceiroController', 'excluir'],
    'financeiro/premio'     => ['FinanceiroController', 'premio'],
    'financeiro/excluir-premio' => ['FinanceiroController', 'excluirPremio'],

    'patrocinio'            => ['PatrocinioController', 'index'],
    'patrocinio/ver'        => ['PatrocinioController', 'ver'],
    'patrocinio/salvar'     => ['PatrocinioController', 'salvar'],
    'patrocinio/contribuicao'=> ['PatrocinioController', 'contribuicao'],
    'patrocinio/excluir'    => ['PatrocinioController', 'excluir'],
    'patrocinio/excluir-contribuicao' => ['PatrocinioController', 'excluirContribuicao'],

    'familias'              => ['FamiliasController', 'index'],
    'familias/form'         => ['FamiliasController', 'form'],
    'familias/salvar'       => ['FamiliasController', 'salvar'],
    'familias/ver'          => ['FamiliasController', 'ver'],
    'familias/fichas'       => ['FamiliasController', 'fichas'],
    'familias/fichas-todas' => ['FamiliasController', 'fichasTodas'],
    'familias/entrega'      => ['FamiliasController', 'entrega'],
    'familias/cestas-todas' => ['FamiliasController', 'cestasTodas'],
    'familias/excluir'      => ['FamiliasController', 'excluir'],
    'familias/apagar-todas' => ['FamiliasController', 'apagarTodas'],
    'familias/escolas'      => ['FamiliasController', 'escolas'],
    'familias/salvar-escola'=> ['FamiliasController', 'salvarEscola'],
    'familias/excluir-escola'=> ['FamiliasController', 'excluirEscola'],
    'familias/salvar-comunidade'  => ['FamiliasController', 'salvarComunidade'],
    'familias/excluir-comunidade' => ['FamiliasController', 'excluirComunidade'],

    'metas'                 => ['MetasController', 'index'],
    'metas/salvar'          => ['MetasController', 'salvar'],
    'metas/excluir'         => ['MetasController', 'excluir'],
    'notificacoes/lidas'    => ['MetasController', 'marcarLidas'],

    'pontuacao'             => ['PontuacaoController', 'index'],
    'pontuacao/regras'      => ['PontuacaoController', 'regras'],
    'pontuacao/salvar-regra'=> ['PontuacaoController', 'salvarRegra'],
    'pontuacao/excluir-regra'=> ['PontuacaoController', 'excluirRegra'],
    'pontuacao/salvar-meta' => ['PontuacaoController', 'salvarMeta'],
    'pontuacao/excluir-meta'=> ['PontuacaoController', 'excluirMeta'],
    'pontuacao/ajuste'      => ['PontuacaoController', 'ajuste'],
    'pontuacao/excluir-ajuste' => ['PontuacaoController', 'excluirAjuste'],

    'relatorios'            => ['RelatoriosController', 'index'],
    'relatorios/ver'        => ['RelatoriosController', 'ver'],
    'relatorios/exportar'   => ['RelatoriosController', 'exportar'],

    'configuracoes'         => ['ConfiguracoesController', 'index'],
    'configuracoes/salvar'  => ['ConfiguracoesController', 'salvar'],

    'auditoria'             => ['AuditoriaController', 'index'],
];

try {
    // Sem banco ou sem diretor: aviso de não instalado (a instalação é pela CLI)
    if (($motivo = Database::motivoNaoInstalado()) !== null) {
        (new AuthController())->instalar($motivo);
        exit;
    }
    Installer::migrate();

    $route = trim((string) ($_GET['r'] ?? ''), '/');
    if ($route === '') {
        redirect(Auth::user() ? 'dashboard' : 'login');
    }
    if (!isset($routes[$route])) {
        http_response_code(404);
        Auth::requireLogin();
        View::render('errors/404', ['title' => 'Página não encontrada']);
        exit;
    }
    [$class, $method] = $routes[$route];
    (new $class())->$method();
} catch (PDOException $e) {
    http_response_code(500);
    error_log($e->getMessage());
    $msg = APP_DEBUG ? $e->getMessage() : 'Não foi possível acessar o banco de dados. Verifique a configuração do banco (NS_DB_*) no arquivo .env.';
    echo '<!doctype html><meta charset="utf-8"><title>Erro</title><div style="font-family:system-ui;max-width:640px;margin:80px auto;padding:24px;border:1px solid #f3c2c9;border-radius:12px;background:#fff5f6;color:#7a1626"><h2 style="margin-top:0">Erro de banco de dados</h2><p>' . e($msg) . '</p></div>';
} catch (Throwable $e) {
    http_response_code(500);
    error_log((string) $e);
    if (APP_DEBUG) {
        echo '<pre style="padding:20px;white-space:pre-wrap">' . e((string) $e) . '</pre>';
    } else {
        echo '<!doctype html><meta charset="utf-8"><title>Erro</title><p style="font-family:system-ui;text-align:center;margin-top:80px">Ocorreu um erro inesperado. Tente novamente.</p>';
    }
}
