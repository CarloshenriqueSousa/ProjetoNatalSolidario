<?php
/** Testes dos ajustes pedidos pelas escolas: rifas sem segunda prestação e acerto geral, metas com notificação,
 *  conta de 3º ano, sexo dos integrantes, validade só das cestas básicas e cor do tema.
 *  Uso: php tests/ajustes_escolas.php */
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "pdo_sqlite is required to run these tests.\n");
    exit(2);
}

$testDirectory = sys_get_temp_dir() . '/natsol-escolas-' . bin2hex(random_bytes(8));
mkdir($testDirectory, 0700);
$databasePath = $testDirectory . '/escolas.sqlite';
putenv('NS_DB_DRIVER=sqlite');
putenv('NS_DB_SQLITE=' . $databasePath);
register_shutdown_function(static function () use ($testDirectory, $databasePath): void {
    (new ReflectionProperty(Database::class, 'pdo'))->setValue(null, null);
    foreach ([$databasePath, $databasePath . '-wal', $databasePath . '-shm'] as $file) {
        if (is_file($file)) unlink($file);
    }
    if (is_dir($testDirectory)) rmdir($testDirectory);
});

require_once __DIR__ . '/../core/bootstrap.php';
require_once ROOT_PATH . '/database/Installer.php';

Installer::createSchema();
Installer::seedDefaults();

$passed = 0;
$failed = 0;
$assert = static function (bool $condition, string $message) use (&$passed, &$failed): void {
    if ($condition) { $passed++; echo "PASS: $message\n"; }
    else { $failed++; fwrite(STDERR, "FAIL: $message\n"); }
};
/** Troca o usuário logado (limpa o cache estático do Auth). */
$login = static function (?int $id): void {
    foreach (['user', 'perms', 'turmas'] as $prop) (new ReflectionProperty(Auth::class, $prop))->setValue(null, null);
    if ($id) $_SESSION['uid'] = $id; else unset($_SESSION['uid']);
};

$admin = Installer::createAdmin('Diretor', 'dir@teste.local', 'segredo123');
$login($admin);
$t1 = Database::insert('turmas', ['nome' => '3º A', 'ativo' => 1, 'criado_em' => now()]);
$t2 = Database::insert('turmas', ['nome' => '1º A', 'ativo' => 1, 'criado_em' => now()]);
$t3 = Database::insert('turmas', ['nome' => '1º B', 'ativo' => 1, 'criado_em' => now()]);
$novoLote = static fn(int $turma, int $qtd = 10) => Rifa::find(Database::insert('lotes_rifas', [
    'codigo' => Rifa::nextCodigo(), 'turma_id' => $turma, 'quantidade' => $qtd, 'valor_unitario' => '5.00',
    'data_entrega' => today(), 'data_prevista' => date('Y-m-d', strtotime('+5 days')), 'status' => 'com_turma', 'criado_em' => now(),
]));
$acerto = static fn(int $v, string $valor) => ['qtd_vendida' => (string) $v, 'qtd_devolvida' => (string) (10 - $v), 'qtd_perdida' => '0', 'valor_entregue' => $valor, 'prestacao_responsavel' => 'Líder'];

/* ---- Rifas: segunda prestação de contas opcional ---- */
$assert(Settings::get('rifa_segunda_prestacao') === '0', 'segunda prestação vem desligada por padrão');
$l = $novoLote($t1);
[$st, , $falta] = Database::transaction(fn() => Rifa::registrarAcerto($l, $acerto(10, '40,00')));
$l = Rifa::find((int) $l['id']);
$assert($st === 'pendente' && $falta === 1000, 'sem segunda prestação, a falta de dinheiro deixa o lote com pendência (não é perdoada)');
$assert($l['resolucao_divergencia'] === null && Rifa::valorPendente($l) === '10.00', 'o valor faltante continua a ser cobrado');
$assert((float) Database::value('SELECT valor FROM financeiro WHERE lote_rifa_id = :l', [':l' => $l['id']]) === 40.0, 'só o valor recebido entra no financeiro');
$assert(!Rifa::podeAcertar($l), 'sem segunda prestação, o lote com pendência não aceita refazer o acerto');
$v = Rifa::valores([$l]);
$assert($v['parte_turma'] === '28.00' && $v['parte_escola'] === '12.00' && $v['saldo_turma'] === '18.00', '70% do recebido é da turma, 30% da escola, e a falta sai da parte da sala');
$assert(isset(Rifa::turmasComDiferenca()[$t1]) && Rifa::turmasComDiferenca()[$t1]['falta'] === '10.00', 'a turma com falta aparece nos avisos');
$erroPag = null;
try { Rifa::registrarPagamento((int) $l['id'], 1001, today()); } catch (DomainException $e) { $erroPag = $e->getMessage(); }
$assert($erroPag !== null, 'recusa pagamento maior que o valor faltante');
$assert(Rifa::registrarPagamento((int) $l['id'], 400, today()) === 'pendente', 'pagamento parcial mantém a pendência');
$assert(Rifa::registrarPagamento((int) $l['id'], 600, today(), 'trouxe o restante') === 'encerrado', 'pagamento do restante quita e encerra o lote');
$l = Rifa::find((int) $l['id']);
$fin = array_map('floatval', array_column(Database::all('SELECT valor FROM financeiro WHERE lote_rifa_id = :l ORDER BY id', [':l' => $l['id']]), 'valor'));
$assert($fin === [40.0, 4.0, 6.0] && $l['valor_entregue'] == 50 && Rifa::valorPendente($l) === '0.00', 'cada pagamento entra no financeiro e soma ao recebido do lote');
$assert(!isset(Rifa::turmasComDiferenca()[$t1]), 'o aviso some quando a pendência é paga');
Settings::set('rifa_percentual_turma', '60');
$assert(Rifa::divisao(1001) === [600, 401], 'o percentual da turma é configurável e o centavo do arredondamento fica com a escola');
Settings::set('rifa_percentual_turma', '70');

Settings::set('rifa_segunda_prestacao', '1');
$l = $novoLote($t1);
[$st] = Database::transaction(fn() => Rifa::registrarAcerto($l, $acerto(10, '40,00')));
$assert($st === 'pendente', 'com segunda prestação ligada, o lote fica com pendência');
[$st] = Database::transaction(fn() => Rifa::registrarAcerto(Rifa::find((int) $l['id']), $acerto(10, '50,00')));
$assert($st === 'encerrado', 'a segunda prestação completa encerra o lote');
Settings::set('rifa_segunda_prestacao', '0');

$l = $novoLote($t2);
$assert(Rifa::validarAcerto($l, ['qtd_vendida' => '11', 'valor_entregue' => '55', 'prestacao_responsavel' => 'X']) !== [], 'recusa vendidas acima do lote');
$assert(Rifa::validarAcerto($l, ['qtd_vendida' => '-1', 'valor_entregue' => '5', 'prestacao_responsavel' => 'X']) !== [], 'recusa quantidade negativa');
$assert(Rifa::validarAcerto($l, ['qtd_vendida' => '2', 'valor_entregue' => '', 'prestacao_responsavel' => 'X']) !== [], 'exige o valor recebido');
$assert(Rifa::validarAcerto($l, ['qtd_vendida' => '2', 'valor_entregue' => '10', 'prestacao_responsavel' => '']) !== [], 'exige quem entregou');
$assert(Rifa::validarAcerto($l, $acerto(10, '50,00')) === [], 'aceita um acerto válido');

/* ---- Metas do evento e notificações ---- */
$coleta = Database::insert('usuarios', ['nome' => 'Coleta 1A', 'email' => 'c1a@t.local', 'senha_hash' => 'x', 'perfil' => 'coleta', 'turma_id' => $t2, 'ativo' => 1, 'criado_em' => now()]);
$coletaB = Database::insert('usuarios', ['nome' => 'Coleta 1B', 'email' => 'c1b@t.local', 'senha_hash' => 'x', 'perfil' => 'coleta', 'turma_id' => $t3, 'ativo' => 1, 'criado_em' => now()]);
$mTodos = Database::insert('metas_evento', ['nome' => 'R$ 80 em caixa', 'tipo' => 'dinheiro', 'alvo' => '80.00', 'publico' => 'todos', 'ativo' => 1, 'criado_em' => now()]);
$mRestrita = Database::insert('metas_evento', ['nome' => 'Meta só do 1º A', 'tipo' => 'manual', 'alvo' => '10', 'valor_manual' => '10', 'publico' => 'restrito', 'publico_turmas' => json_encode([$t2]), 'publico_perfis' => '[]', 'ativo' => 1, 'criado_em' => now()]);
$mFutura = Database::insert('metas_evento', ['nome' => 'Mil itens', 'tipo' => 'doacoes', 'alvo' => '1000', 'publico' => 'todos', 'ativo' => 1, 'criado_em' => now()]);
Meta::verificar();
Meta::verificar(); // a segunda verificação não duplica
$assert((int) Database::value('SELECT COUNT(*) FROM notificacoes WHERE meta_id = :m', [':m' => $mTodos]) === 1, 'meta alcançada gera uma única notificação');
$assert((int) Database::value('SELECT COUNT(*) FROM notificacoes WHERE meta_id = :m', [':m' => $mFutura]) === 0, 'meta não alcançada não notifica');
$assert(count(Meta::notificacoes()) === 2, 'a direção vê todas as notificações');

$login($coleta);
$titulos = array_column(Meta::notificacoes(), 'titulo');
$assert(in_array('Meta alcançada: Meta só do 1º A', $titulos, true) && in_array('Meta alcançada: R$ 80 em caixa', $titulos, true), 'a turma do público vê a meta restrita e a meta para todos');
Meta::marcarLidas();
$assert(!array_filter(Meta::notificacoes(), fn($n) => !(int) $n['lida']), 'marcar como lidas zera as não lidas');

$login($coletaB);
$titulos = array_column(Meta::notificacoes(), 'titulo');
$assert(!in_array('Meta alcançada: Meta só do 1º A', $titulos, true) && count($titulos) === 1, 'quem está fora do público não vê a meta restrita');
$assert(count(Meta::visiveis()) === 2, 'lista de metas respeita o público');
$assert(Auth::can('metas') && !Auth::can('metas', 'editar'), 'turmas veem metas mas não editam');

/* ---- Conta de 3º ano (organizador) ---- */
$login($admin);
$org = Database::insert('usuarios', ['nome' => '3º A org', 'email' => 'org@t.local', 'senha_hash' => password_hash('senha123', PASSWORD_DEFAULT), 'perfil' => 'organizador', 'turma_id' => $t1, 'ativo' => 1, 'criado_em' => now()]);
foreach ([$t1, $t2] as $t) Database::insert('usuario_turmas', ['usuario_id' => $org, 'turma_id' => $t]);
$login(null);
$assert(!Auth::attempt('org@t.local', 'senha123'), 'conta de 3º ano não entra enquanto o recurso está desligado');
Settings::set('organizador_habilitado', '1');
$login($org);
$assert(Auth::user() !== null && Auth::isScoped(), 'conta de 3º ano entra quando o diretor habilita');
$assert(Auth::podeVerTurma($t2) && !Auth::podeVerTurma($t3), 'vê só as salas sob sua organização');
$assert(Auth::scopeTurma($t2) === $t2 && Auth::scopeTurma($t3) === $t1, 'filtro de turma fica preso às suas salas');
$assert(Auth::can('estoque') && !Auth::can('estoque', 'editar') && !Auth::can('financeiro'), 'acesso somente leitura');
Settings::set('organizador_habilitado', '0');
$login($org);
$assert(Auth::user() === null, 'desligar o recurso encerra a sessão da conta de 3º ano');

/* ---- Famílias: sexo dos integrantes ---- */
$assert(FamiliasController::sexoLabel('Filho(a)', 'M') === 'Menino' && FamiliasController::sexoLabel('filha', 'F') === 'Menina', 'filhos são menino/menina');
$assert(FamiliasController::sexoLabel('Responsável', 'F') === 'Feminino' && FamiliasController::sexoLabel('Avô/Avó', 'M') === 'Masculino', 'demais integrantes são masculino/feminino');
$assert(FamiliasController::sexoLabel('Filho(a)', null) === '—', 'sexo não informado aparece como traço');
$com = Database::insert('comunidades', ['nome' => 'Vila', 'criado_em' => now()]);
$esc = Database::insert('escolas', ['nome' => 'EM Vila', 'comunidade_id' => $com, 'criado_em' => now()]);
$fam = Database::insert('familias', ['escola_id' => $esc, 'responsavel_nome' => 'Ana', 'criado_em' => now()]);
$assert((int) Database::value('SELECT ativo FROM comunidades WHERE id = :i', [':i' => $com]) === 1
    && (int) Database::value('SELECT ativo FROM escolas WHERE id = :i', [':i' => $esc]) === 1
    && (int) Database::value('SELECT ativo FROM familias WHERE id = :i', [':i' => $fam]) === 1, 'comunidades, escolas e famílias nascem ativas');
Database::update('comunidades', $com, ['ativo' => 0]);
$assert(!(int) array_column(FamiliasController::comunidades(), 'ativo', 'id')[$com], 'comunidade desativada aparece como desativada');

/* ---- Validade só das cestas básicas ---- */
$login($admin);
$lote = Database::insert('lotes_produtos', ['codigo' => 'LT-X-1', 'turma_id' => $t1, 'categoria' => 'brinquedo', 'criado_em' => now()]);
Database::insert('produtos', ['lote_id' => $lote, 'turma_id' => $t1, 'categoria' => 'brinquedo', 'descricao' => 'Bola', 'quantidade_inicial' => 3, 'quantidade' => 3, 'validade' => '2000-01-01', 'criado_em' => now()]);
$assert(Produto::totais()['vencidos'] === 0 && !Produto::list(['validade' => 'vencido']), 'itens que não são cestas básicas não contam como vencidos');
$assert(Produto::catLabel('cesta') === 'Cestas básicas' && Produto::catLabel('kit') === 'Kits de higiene', 'rótulos de cesta básica e kit de higiene');

/* ---- Cor do tema ---- */
$assert(valid_hex_color('#0F6CBF') === '#0f6cbf' && valid_hex_color('red') === null && valid_hex_color('#0f6cbf;}') === null, 'só aceita cor hexadecimal');
$assert(mix_color('#000000', 1) === '#ffffff' && mix_color('#ffffff', -1) === '#000000' && mix_color('#808080', 0) === '#808080', 'mistura de cores do tema');

/* ---- Prêmio: uma turma ou compartilhado entre salas ---- */
$partes = Financeiro::dividirPremio(10000, [$t1, $t2, $t3]);
$assert(array_sum($partes) === 10000 && $partes === [$t1 => 3334, $t2 => 3333, $t3 => 3333], 'prêmio compartilhado divide em partes iguais sem perder centavos');
$assert(Financeiro::dividirPremio(5000, [$t2]) === [$t2 => 5000], 'prêmio de uma única turma fica inteiro com ela');
Settings::set('fin_categorias', json_encode(['entrada' => ['doacao' => 'Doação'], 'saida' => ['compras' => 'Compras']]));
$assert(isset(Financeiro::categorias()['saida']['premio']), 'a categoria Prêmio é do sistema e não some com categorias personalizadas');
$saldoAntes = Financeiro::toCents(Financeiro::resumo()['saldo_escola']);
foreach ($partes as $tid => $c) {
    Database::insert('financeiro', ['tipo' => 'saida', 'categoria' => 'premio', 'premio_grupo' => str_repeat('a', 32), 'turma_id' => $tid, 'descricao' => 'Prêmio: Destaque', 'valor' => money_from_cents($c), 'data' => today(), 'criado_em' => now()]);
}
$premios = Financeiro::premios();
$assert(count($premios) === 1 && $premios[0]['modo'] === 'compartilhado' && $premios[0]['total'] === '100.00' && count($premios[0]['turmas']) === 3, 'prêmio aparece agrupado com as salas e o total');
$assert($saldoAntes - Financeiro::toCents(Financeiro::resumo()['saldo_escola']) === 10000, 'o prêmio sai do saldo da escola');
$assert(Financeiro::resumo()['premios'] === '100.00' && Financeiro::resumo()['repasses'] === '0.00', 'resumo separa os prêmios (não são repasses)');
$assert(!method_exists(Financeiro::class, 'divisaoPorTurma') && !isset(Settings::DEFAULTS['perc_turma']), 'a divisão por turma foi retirada');

/* ---- Ilhas, turmas vinculadas ao 3º ano e fichas das famílias ---- */
$login($admin);
$assert(TurmasController::terceiroAno(['nome' => '3º A', 'serie' => '']) && !TurmasController::terceiroAno(['nome' => '3º A', 'serie' => '1º ano']) && !TurmasController::terceiroAno(['nome' => '1º A']), 'reconhece o 3º ano pela série ou pelo nome');
Database::update('turmas', $t1, ['ilha' => 2]);
Database::update('turmas', $t2, ['vinculada_a' => $t1]);
Database::update('turmas', $t3, ['vinculada_a' => $t1]);
$vinc = TurmasController::vinculadas($t1);
$assert(count($vinc['turmas']) === 2, 'um 3º ano pode ter várias turmas vinculadas');
$assert(TurmasController::ilhas() === [$t1 => 'Ilha 2 · 3º A'], 'lista as ilhas dos 3º anos');
$subadmin = Database::insert('usuarios', ['nome' => 'Sub', 'email' => 'sub@teste.local', 'senha_hash' => 'x', 'perfil' => 'subadmin', 'ativo' => 1, 'criado_em' => now()]);
$login($subadmin);
$assert(Auth::canManageIslandColor(), 'sub-administrador pode alterar a cor da ilha');
$org = Database::insert('usuarios', ['nome' => 'Org', 'email' => 'org@teste.local', 'senha_hash' => 'x', 'perfil' => 'organizador', 'turma_id' => $t1, 'ativo' => 1, 'criado_em' => now()]);
$login($org);
$assert(!Auth::canManageIslandColor(), 'perfil de turma não pode alterar a cor da ilha');
$assert(Auth::podeVerTurma($t2) && Auth::podeVerTurma($t3) && Auth::podeVerTurma($t1), 'a conta do 3º ano vê as turmas vinculadas sem marcá-las uma a uma');
$login($admin);
$assert(Auth::canManageIslandColor(), 'administrador pode alterar a cor da ilha');
$loteExcluir = $novoLote($t1);
Database::transaction(fn() => Rifa::registrarAcerto($loteExcluir, $acerto(10, '50,00')));
Database::insert('rifas_devolucoes', ['lote_id' => $loteExcluir['id'], 'quantidade' => 1, 'data_devolucao' => today(), 'criado_em' => now()]);
Rifa::historico((int) $loteExcluir['id'], 'Teste', 'com_turma', 'encerrado');
$soEntrega = Database::insert('usuarios', ['nome' => 'Só entrega', 'email' => 'entrega@teste.local', 'senha_hash' => 'x', 'perfil' => 'subadmin', 'pode_entregar_rifas' => 1, 'pode_receber_rifas' => 0, 'ativo' => 1, 'criado_em' => now()]);
Database::insert('permissoes', ['usuario_id' => $soEntrega, 'modulo' => 'rifas', 'nivel' => 'editar']);
$login($soEntrega);
$assert(Auth::canHandleRifas('entregar') && !Auth::canHandleRifas('receber'), 'usuário de teste só entrega rifas');
$assert(Rifa::temFinanceiro((int) $loteExcluir['id']) && !Rifa::podeExcluir((int) $loteExcluir['id']), 'quem só entrega rifas não exclui lote com dinheiro lançado');
$assert(Rifa::podeExcluir((int) $novoLote($t1)['id']), 'quem só entrega rifas exclui lote sem dinheiro lançado');
$login($admin);
$assert(Rifa::podeExcluir((int) $loteExcluir['id']), 'administrador exclui lote com dinheiro lançado');
Rifa::excluir((int) $loteExcluir['id']);
$assert(!Database::value('SELECT COUNT(*) FROM lotes_rifas WHERE id = :l', [':l' => $loteExcluir['id']])
    && !Database::value('SELECT COUNT(*) FROM financeiro WHERE lote_rifa_id = :l', [':l' => $loteExcluir['id']])
    && !Database::value('SELECT COUNT(*) FROM rifas_historico WHERE lote_id = :l', [':l' => $loteExcluir['id']])
    && !Database::value('SELECT COUNT(*) FROM rifas_devolucoes WHERE lote_id = :l', [':l' => $loteExcluir['id']]),
    'exclusão de lote remove histórico, devoluções e lançamentos financeiros vinculados');
$assert(FamiliasController::codigo(['ilha_numero' => 2, 'ilha_seq' => 7]) === 'i2-007' && FamiliasController::codigo(['ilha_numero' => null, 'ilha_seq' => null]) === null, 'código da família na ilha: i2-007');
$assert(FamiliasController::nomeCurto('  Ana Maria de Souza ') === 'Ana Souza' && FamiliasController::nomeCurto('Ana') === 'Ana', 'ficha mostra nome e sobrenome');
$assert(Settings::DEFAULTS['tema_cor'] === '#35874a', 'cor padrão do site é rgb(53, 135, 74)');

echo "\n$passed passed, $failed failed\n";
exit($failed ? 1 : 0);
