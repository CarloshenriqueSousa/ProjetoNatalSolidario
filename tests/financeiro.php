<?php
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "pdo_sqlite is required to run the finance integration tests.\n");
    exit(2);
}

$testDirectory = sys_get_temp_dir() . '/natsol-financeiro-' . bin2hex(random_bytes(8));
if (!mkdir($testDirectory, 0700)) {
    throw new RuntimeException('Não foi possível criar o diretório temporário dos testes.');
}
$databasePath = $testDirectory . '/financeiro.sqlite';
putenv('NS_DB_DRIVER=sqlite');
putenv('NS_DB_SQLITE=' . $databasePath);
register_shutdown_function(static function () use ($testDirectory, $databasePath): void {
    $connection = new ReflectionProperty(Database::class, 'pdo');
    $connection->setValue(null, null);
    foreach ([$databasePath, $databasePath . '-wal', $databasePath . '-shm'] as $file) {
        if (is_file($file)) unlink($file);
    }
    if (is_dir($testDirectory)) rmdir($testDirectory);
});

require_once __DIR__ . '/../core/bootstrap.php';
require_once ROOT_PATH . '/database/Installer.php';
require_once ROOT_PATH . '/models/Financeiro.php';
require_once ROOT_PATH . '/models/Rifa.php';
require_once ROOT_PATH . '/models/Relatorio.php';

Installer::createSchema();
Installer::seedDefaults();

$passed = 0;
$failed = 0;
$assert = static function (bool $condition, string $message) use (&$passed, &$failed): void {
    if ($condition) {
        $passed++;
        echo "PASS: $message\n";
    } else {
        $failed++;
        fwrite(STDERR, "FAIL: $message\n");
    }
};

$turmaA = Database::insert('turmas', ['nome' => 'Turma A', 'ativo' => 1, 'criado_em' => now()]);
$turmaB = Database::insert('turmas', ['nome' => 'Turma B', 'ativo' => 1, 'criado_em' => now()]);
$registrar = static function (string $tipo, string $categoria, string $descricao, string $valor, string $data, ?int $turmaId = null): int {
    return Database::insert('financeiro', [
        'tipo' => $tipo,
        'categoria' => $categoria,
        'descricao' => $descricao,
        'valor' => $valor,
        'data' => $data,
        'turma_id' => $turmaId,
        'usuario_id' => null,
        'criado_em' => now(),
    ]);
};

$registrar('entrada', 'rifas', 'Lote A', '0.05', '2026-01-10', $turmaA);
$registrar('entrada', 'doacao', 'Doação escola', '10.01', '2026-01-12');
$registrar('saida', 'compras', 'Compra cesta', '3.00', '2026-01-15');
$registrar('saida', 'repasse', 'Repasse Turma A', '0.02', '2026-01-20', $turmaA);
$registrar('entrada', 'rifas', 'Lote B', '0.03', '2026-02-01', $turmaB);
$registrar('entrada', 'evento', 'Entrada de hoje', '0.10', today());
$registrar('saida', 'transporte', 'Despesa de hoje', '0.05', today());

$assert(parse_money_cents('R$ 1.234,56') === 123456, 'parse moeda brasileira em centavos');
$assert(parse_money_cents('1234.56') === 123456, 'parse decimal com ponto');
$assert(parse_money_cents('-0,05') === -5, 'preserva o sinal sem ponto flutuante');
$assert(parse_money_cents('9.999.999.999,99') === 999999999999, 'aceita o limite DECIMAL(12,2)');
$assert(input_money_cents('valor') === null, 'não aceita valor malformado');
$_POST['valor'] = '9.999.999.999,99';
$assert(input_money_cents('valor') === 999999999999, 'aceita o limite monetário de entrada');
$_POST['valor'] = '10.000.000.000,00';
$assert(input_money_cents('valor') === null, 'rejeita valor acima do limite monetário');
unset($_POST['valor']);

$assert(money_from_cents(123456) === '1234.56', 'converte centavos sem erro de arredondamento');
$assert(money(-1234.56) === 'R$ -1.234,56', 'formata moeda negativa corretamente');
$assert(money('9999999999.99') === 'R$ 9.999.999.999,99', 'formata o maior lançamento sem float');

$_GET['data'] = '2024-02-29';
$assert(input_date('data') === '2024-02-29', 'aceita data válida em ano bissexto');
$_GET['data'] = '2025-02-29';
$assert(input_date('data') === null, 'rejeita data impossível');
$_GET['data'] = '2026-2-01';
$assert(input_date('data') === null, 'rejeita data fora do formato ISO');
unset($_GET['data']);

$divisao = Financeiro::dividirCents(5);
$assert($divisao === ['turma' => 2, 'escola' => 3], 'distribui centavo de arredondamento sem criar dinheiro');
$divisao = Financeiro::dividirCents(10001);
$assert($divisao['turma'] + $divisao['escola'] === 10001, 'mantém a soma da divisão igual ao total em centavos');

$assert(e('<script>alert(1)</script>') === '&lt;script&gt;alert(1)&lt;/script&gt;', 'escapa conteúdo HTML para evitar XSS');

$resumo = Financeiro::resumo();
$assert($resumo['entradas'] === '10.19' && $resumo['saidas'] === '3.07' && $resumo['saldo'] === '7.12', 'resume entradas, saídas e saldo em centavos');
$assert($resumo['parte_turmas'] === '0.03' && $resumo['parte_escola'] === '10.16', 'divide a arrecadação por turma preservando todos os centavos');
$assert($resumo['repasse_pendente'] === '0.01' && $resumo['saldo_escola'] === '7.11', 'calcula repasses e saldo da escola sem criar diferenças');

$periodo = ['de' => '2026-01-01', 'ate' => '2026-01-31'];
$resumoJaneiro = Financeiro::resumo($periodo);
$assert($resumoJaneiro['entradas'] === '10.06' && $resumoJaneiro['saidas'] === '3.02' && $resumoJaneiro['saldo'] === '7.04', 'filtra o resumo pelo período');
$assert(count(Financeiro::list($periodo + ['categoria' => 'rifas'])) === 1, 'filtra lançamentos por período e categoria');
$categorias = Financeiro::porCategoria('entrada');
$assert(array_column($categorias, 'total', 'categoria') === ['doacao' => '10.01', 'evento' => '0.10', 'rifas' => '0.08'], 'agrupa categorias com soma exata em centavos');

$divisao = Financeiro::divisaoPorTurma();
$porTurma = array_column($divisao, null, 'id');
$assert($porTurma[$turmaA]['parte_turma'] === '0.02' && $porTurma[$turmaA]['a_repassar'] === '0.00', 'calcula a parcela e o repasse pendente da primeira turma');
$assert($porTurma[$turmaB]['parte_turma'] === '0.01' && $porTurma[$turmaB]['a_repassar'] === '0.01', 'calcula a parcela e o repasse pendente da segunda turma');
$assert(count(Financeiro::divisaoPorTurma($periodo)) === 2, 'aplica o período ao relatório de divisão por turma');
$assert(Financeiro::repassePendenteTurmaCents($turmaB) === 1, 'calcula saldo de repasse em centavos');

$fluxo = Financeiro::fluxo(3);
$assert(end($fluxo)['entrada'] === '0.10' && end($fluxo)['saida'] === '0.05', 'soma o fluxo diário em centavos');
$assert(count(Financeiro::list(['q' => "' OR 1=1 --"])) === 0, 'trata entrada de busca como dado, não como SQL');

$relatorio = Relatorio::build('financeiro', $periodo);
$assert($relatorio['resumo'][0][1] === money('10.06') && count($relatorio['secoes'][0]['linhas']) === 4, 'gera relatório coerente com o período selecionado');

$loteCalculo = ['quantidade' => 5, 'valor_unitario' => '0.05'];
$calculo = Rifa::calcular($loteCalculo, 3, 1, 1, '0.20');
$assert($calculo['esperado'] === '0.20' && $calculo['diferenca'] === '0.00' && !$calculo['divergente'], 'calcula prestação de rifas sem erro de arredondamento');
$calculo = Rifa::calcular($loteCalculo, 3, 1, 1, '0.19');
$assert($calculo['diferenca'] === '-0.01' && $calculo['divergente'], 'detecta divergência de exatamente um centavo');
$assert(Rifa::statusAcerto($calculo) === 'pendente', 'deixa com pendência o acerto com um centavo faltando');
$assert(Rifa::resumoAcerto($calculo) === 'Faltam ' . money('0.01'), 'resume a falta em uma frase');
$assert(Rifa::statusAcerto(Rifa::calcular($loteCalculo, 3, 1, 1, '0.20')) === 'encerrado', 'encerra sozinho quando tudo bate');
$assert(Rifa::resumoAcerto(Rifa::calcular($loteCalculo, 3, 1, 1, '0.20')) === 'Tudo certo', 'resume acerto exato como "Tudo certo"');
$calculoQtdPendente = Rifa::calcular($loteCalculo, 3, 0, 0, '0.15');
$assert(Rifa::statusAcerto($calculoQtdPendente) === 'pendente' && Rifa::resumoAcerto($calculoQtdPendente) === '2 rifa(s) sem destino', 'aponta rifas sem destino mesmo com o dinheiro certo');
$assert(Rifa::valorPendente([
    'status' => 'com_turma', 'data_prestacao' => null, 'valor_esperado' => '0.20', 'valor_entregue' => '0.00',
]) === '0.00', 'não cobra lotes com a turma antes do acerto');
$assert(Rifa::valorPendente([
    'status' => 'pendente', 'data_prestacao' => today(), 'valor_esperado' => '0.20', 'valor_entregue' => '0.19',
]) === '0.01', 'cobra a falta de lotes com pendência');

$novoLote = static fn(string $codigo, array $extra) => Database::insert('lotes_rifas', $extra + [
    'codigo' => $codigo, 'turma_id' => $turmaB, 'quantidade' => 5, 'valor_unitario' => '0.05', 'criado_em' => now(),
]);
$statusDe = static fn(int $id) => Database::value('SELECT status FROM lotes_rifas WHERE id = :id', [':id' => $id]);
$atrasado = $novoLote('TESTE-ATRASO', ['status' => 'com_turma', 'data_prevista' => date('Y-m-d', strtotime('-1 day'))]);
$noPrazo = $novoLote('TESTE-PRAZO', ['status' => 'com_turma', 'data_prevista' => today()]);
$prorrogado = $novoLote('TESTE-PRORROGADO', ['status' => 'atrasado', 'data_prevista' => date('Y-m-d', strtotime('+3 days'))]);
Rifa::sincronizarStatus();
$assert($statusDe($atrasado) === 'atrasado' && $statusDe($noPrazo) === 'com_turma', 'marca atraso só depois do dia do prazo');
$assert($statusDe($prorrogado) === 'com_turma', 'tira do atraso quando o prazo é prorrogado');

$antigos = [
    'finalizado' => [['data_prestacao' => today(), 'valor_esperado' => '0.20', 'valor_entregue' => '0.19', 'qtd_vendida' => 4, 'qtd_devolvida' => 1], 'encerrado'],
    'com_divergencia' => [['data_prestacao' => today(), 'valor_esperado' => '0.20', 'valor_entregue' => '0.19', 'qtd_vendida' => 4, 'qtd_devolvida' => 1], 'pendente'],
    'prestacao_realizada' => [['data_prestacao' => today(), 'valor_esperado' => '0.20', 'valor_entregue' => '0.20', 'qtd_vendida' => 4, 'qtd_devolvida' => 1], 'encerrado'],
    'em_andamento' => [['data_prevista' => date('Y-m-d', strtotime('+2 days'))], 'com_turma'],
    'aguardando_prestacao' => [['data_prevista' => date('Y-m-d', strtotime('-2 days'))], 'atrasado'],
    'em_atraso' => [['data_prevista' => date('Y-m-d', strtotime('-2 days'))], 'atrasado'],
];
$ids = [];
foreach ($antigos as $st => [$extra]) $ids[$st] = $novoLote('TESTE-ANTIGO-' . $st, ['status' => $st] + $extra);
Settings::set('schema_version', '1'); // instalação antiga: versão do banco anterior à atual
Installer::migrate();
foreach ($antigos as $st => [, $esperado]) $assert($statusDe($ids[$st]) === $esperado, "converte o status antigo \"$st\" para \"$esperado\"");
$assert(count(array_filter(Rifa::atencao(), static fn($l) => $l['codigo'] === 'TESTE-ANTIGO-com_divergencia')) === 1, 'lista lotes com pendência em "Precisa de atenção"');

$loteId = Database::insert('lotes_rifas', [
    'codigo' => 'TESTE-FIN-1',
    'turma_id' => $turmaA,
    'quantidade' => 1,
    'valor_unitario' => '0.05',
    'status' => 'pendente',
    'valor_esperado' => '0.05',
    'valor_entregue' => '0.03',
    'data_prestacao' => today(),
    'criado_em' => now(),
]);
$lote = Database::one('SELECT * FROM lotes_rifas WHERE id = :id', [':id' => $loteId]);
$assert(Rifa::valorPendente($lote) === '0.02', 'calcula valor pendente do lote em centavos');
Rifa::sincronizarFinanceiro($lote);
Rifa::sincronizarFinanceiro($lote);
$sincronizados = Database::all('SELECT valor FROM financeiro WHERE lote_rifa_id = :id', [':id' => $loteId]);
$assert(count($sincronizados) === 1 && Financeiro::toCents($sincronizados[0]['valor']) === 3, 'sincroniza uma única entrada de rifa');
$lote['valor_entregue'] = '0.04';
Rifa::sincronizarFinanceiro($lote);
$sincronizados = Database::all('SELECT valor FROM financeiro WHERE lote_rifa_id = :id', [':id' => $loteId]);
$assert(count($sincronizados) === 1 && Financeiro::toCents($sincronizados[0]['valor']) === 4, 'atualiza o lançamento da prestação sem duplicá-lo');
$lote['status'] = 'cancelado';
Rifa::sincronizarFinanceiro($lote);
$assert((int) Database::value('SELECT COUNT(*) FROM financeiro WHERE lote_rifa_id = :id', [':id' => $loteId]) === 0, 'remove a entrada financeira quando a prestação é cancelada');

$lotePerdoadoId = Database::insert('lotes_rifas', [
    'codigo' => 'TESTE-PERDOADO-1',
    'turma_id' => $turmaA,
    'quantidade' => 1,
    'valor_unitario' => '0.05',
    'status' => 'encerrado',
    'valor_esperado' => '0.05',
    'valor_entregue' => '0.03',
    'data_prestacao' => today(),
    'resolucao_divergencia' => 'perdoada',
    'criado_em' => now(),
]);
$lotePerdoado = Database::one('SELECT * FROM lotes_rifas WHERE id = :id', [':id' => $lotePerdoadoId]);
$assert(Rifa::valorPendente($lotePerdoado) === '0.00', 'não cobra valor perdoado pelo diretor');
$assert(Rifa::totais($turmaA)['pendente'] === '0.02', 'exclui o valor perdoado do total pendente da turma');

$antes = (int) Database::value('SELECT COUNT(*) FROM financeiro');
try {
    Database::transaction(static function () use ($registrar): void {
        $registrar('entrada', 'doacao', 'Não deve persistir', '1.00', today());
        throw new RuntimeException('Falha simulada dentro da transação');
    });
} catch (RuntimeException $e) {
    $assert($e->getMessage() === 'Falha simulada dentro da transação', 'propaga a falha simulada');
}
$assert((int) Database::value('SELECT COUNT(*) FROM financeiro') === $antes, 'faz rollback quando uma operação falha no meio da transação');

$usuarioTurma = Database::insert('usuarios', [
    'nome' => 'Usuário da Turma',
    'email' => 'turma-teste@natal.local',
    'senha_hash' => password_hash('teste', PASSWORD_DEFAULT),
    'perfil' => 'turma',
    'turma_id' => $turmaA,
    'ativo' => 1,
    'criado_em' => now(),
]);
$_SESSION['uid'] = $usuarioTurma;
$assert(!Auth::can('financeiro') && Auth::can('rifas'), 'perfil de turma não acessa o financeiro e mantém acesso às rifas');
unset($_SESSION['uid']);

printf("\n%d passed, %d failed\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
