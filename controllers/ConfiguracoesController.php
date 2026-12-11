<?php
/**
 * Configurações — o diretor altera as regras do evento sem precisar modificar o sistema.
 */
class ConfiguracoesController extends Controller
{
    /** chave => [tipo, rótulo] */
    private const CAMPOS = [
        'evento_nome' => ['text', 'Nome do evento'], 'evento_ano' => ['int', 'Ano'], 'escola_nome' => ['text', 'Escola organizadora'],
        'rifa_valor' => ['money', 'Valor da rifa'], 'rifa_qtd_padrao' => ['int', 'Quantidade padrão por turma'],
        'rifa_prazo_dias' => ['int', 'Prazo para o acerto de contas'],
        'rifa_valor_minimo' => ['money', 'Valor mínimo do acerto'], 'rifa_usar_numeracao' => ['bool', 'Numeração inicial/final'],
        'rifa_perdida_cobrar' => ['bool', 'Cobrar rifas perdidas'], 'rifa_segunda_prestacao' => ['bool', 'Segunda prestação de contas'],
        'organizador_habilitado' => ['bool', 'Contas das turmas de 3º ano'], 'tema_cor' => ['color', 'Cor principal'],
        'perc_turma' => ['pct', 'Percentual da turma'], 'perc_escola' => ['pct', 'Percentual da escola'],
        'validade_alerta_dias' => ['int', 'Alerta de vencimento'], 'validade_minima_dias' => ['int', 'Validade mínima (edital)'],
        'kits_habilitado' => ['bool', 'Kits de higiene (opcional)'], 'cestas_maximo' => ['int', 'Quantidade máxima de cestas'],
        'lote_tamanho_cesta' => ['int', 'Cestas por lote'], 'lote_tamanho_roupa' => ['int', 'Roupas por lote'],
        'lote_tamanho_brinquedo' => ['int', 'Brinquedos por lote'], 'lote_tamanho_kit' => ['int', 'Kits por lote'],
        // Listas salvas em JSON: chegam por campos próprios (div_cat[], fin_cat[]), nunca por cfg[].
        'divisao_categorias' => ['json', 'Categorias divididas entre turma e escola'],
        'fin_categorias' => ['json', 'Categorias do financeiro'],
    ];

    private const LOGO_DIR = 'uploads/escola';

    private const ACENTOS = ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c'];

    /** Lê as categorias do financeiro editadas no formulário. Retorna [entrada => [chave => rótulo], saida => [...]]. */
    private function categoriasFinanceiro(array &$errors): array
    {
        $atuais = Financeiro::categorias();
        $usadas = array_merge(array_keys(Financeiro::CATEGORIAS['entrada']), array_keys(Financeiro::CATEGORIAS['saida']), array_keys($atuais['entrada']), array_keys($atuais['saida']));
        $out = [];
        foreach (['entrada' => 'entrada', 'saida' => 'saída'] as $tipo => $nomeTipo) {
            $lista = [];
            foreach ((array) ($_POST['fin_cat'][$tipo] ?? []) as $k => $label) {
                $k = (string) $k;
                if (!is_string($label) || !isset($atuais[$tipo][$k]) || in_array($k, Financeiro::SISTEMA[$tipo], true)) continue;
                $label = trim($label);
                if ($label === '') { $errors[] = "Informe o nome de todas as categorias de $nomeTipo."; continue; }
                $lista[$k] = mb_substr($label, 0, 60);
            }
            foreach ((array) ($_POST['fin_cat_novo'][$tipo] ?? []) as $label) {
                $label = is_string($label) ? trim($label) : '';
                if ($label === '') continue;
                $base = substr(trim(preg_replace('/[^a-z0-9]+/', '_', strtr(mb_strtolower($label), self::ACENTOS)), '_'), 0, 24) ?: 'categoria';
                $k = $base;
                for ($n = 2; in_array($k, $usadas, true); $n++) $k = $base . '_' . $n;
                $usadas[] = $k;
                $lista[$k] = mb_substr($label, 0, 60);
            }
            foreach (Financeiro::SISTEMA[$tipo] as $k) $lista[$k] = Financeiro::CATEGORIAS[$tipo][$k];
            foreach (array_diff_key($atuais[$tipo], $lista) as $k => $l) {
                if (Database::value('SELECT COUNT(*) FROM financeiro WHERE categoria = :c', [':c' => $k])) {
                    $errors[] = "A categoria \"$l\" possui lançamentos e não pode ser removida. Renomeie-a, se preferir.";
                    $lista[$k] = $l;
                }
            }
            if (count(array_unique(array_map('mb_strtolower', $lista))) !== count($lista)) $errors[] = "Há categorias de $nomeTipo com o mesmo nome.";
            if (!array_diff_key($lista, array_flip(Financeiro::SISTEMA[$tipo]))) $errors[] = "Mantenha ao menos uma categoria de $nomeTipo para lançamentos manuais.";
            $out[$tipo] = $lista;
        }
        return $out;
    }

    public function index(): void
    {
        Auth::require('configuracoes');
        $this->view('configuracoes/index', ['title' => 'Configurações', 'cfg' => Settings::all()]);
    }

    public function salvar(): void
    {
        Auth::require('configuracoes', 'editar');
        $this->post();
        $in = is_array($_POST['cfg'] ?? null) ? $_POST['cfg'] : [];
        $voltar = in_array(input('_voltar'), ['financeiro', 'configuracoes'], true) ? input('_voltar') : 'configuracoes';
        $errors = [];
        $vals = [];
        foreach ($in as $k => $v) {
            if (!isset(self::CAMPOS[$k]) || self::CAMPOS[$k][0] === 'json') continue;
            [$tipo, $label] = self::CAMPOS[$k];
            $v = is_string($v) ? trim($v) : '';
            switch ($tipo) {
                case 'int':
                    if (!ctype_digit($v)) $errors[] = "\"$label\" deve ser um número inteiro.";
                    elseif ($k === 'cestas_maximo' && ((int) $v < 1 || (int) $v > Lote::TAMANHO_MAXIMO)) $errors[] = "\"$label\" deve estar entre 1 e " . num(Lote::TAMANHO_MAXIMO) . '.';
                    elseif (str_starts_with($k, 'lote_tamanho_') && (int) $v > Lote::TAMANHO_MAXIMO) $errors[] = "\"$label\" não pode ultrapassar " . num(Lote::TAMANHO_MAXIMO) . '.';
                    break;
                case 'money':
                    $cents = parse_money_cents($v === '' ? '0' : $v);
                    if ($cents === null) $errors[] = "\"$label\" deve ser um valor válido.";
                    elseif ($cents < 0) $errors[] = "\"$label\" não pode ser negativo.";
                    $v = money_from_cents($cents ?? 0);
                    break;
                case 'pct':
                    $v = str_replace(',', '.', $v);
                    if (!is_numeric($v) || $v < 0 || $v > 100) $errors[] = "\"$label\" deve estar entre 0 e 100.";
                    break;
                case 'text':
                    if ($v === '') $errors[] = "\"$label\" é obrigatório.";
                    break;
                case 'color':
                    $v = valid_hex_color($v) ?? '';
                    if ($v === '') $errors[] = "\"$label\" deve ser uma cor válida.";
                    break;
            }
            $vals[$k] = $v;
        }
        // Campos booleanos ausentes = desligados (apenas quando o formulário completo foi enviado)
        if (input('_completo')) {
            foreach (self::CAMPOS as $k => [$tipo]) {
                if ($tipo === 'bool') $vals[$k] = !empty($in[$k]) ? '1' : '0';
            }
        }
        $entradas = array_keys(Financeiro::categorias()['entrada']);
        if (input('_fin_cat')) {
            $fin = $this->categoriasFinanceiro($errors);
            $vals['fin_categorias'] = json_encode($fin, JSON_UNESCAPED_UNICODE);
            $entradas = array_keys($fin['entrada']);
        }
        if (input('_divisao')) {
            $div = array_values(array_intersect(array_filter((array) ($_POST['div_cat'] ?? []), 'is_string'), $entradas));
            $vals['divisao_categorias'] = json_encode($div);
        }
        if (isset($vals['perc_turma']) || isset($vals['perc_escola'])) {
            $pt = (float) ($vals['perc_turma'] ?? Settings::get('perc_turma'));
            $pe = (float) ($vals['perc_escola'] ?? Settings::get('perc_escola'));
            if (abs($pt + $pe - 100) > 0.001) $errors[] = 'Os percentuais da turma e da escola devem somar 100%.';
        }
        if (isset($vals['rifa_valor'])) {
            if (parse_money_cents($vals['rifa_valor']) <= 0) $errors[] = 'O valor da rifa deve ser maior que zero.';
        }
        // Logo da escola (opcional): substitui ou remove a atual.
        $logo = $errors ? null : upload_image('escola_logo', self::LOGO_DIR, $errors);
        if ($errors) $this->fail($errors, $voltar);
        $alteradas = [];
        if ($logo !== null || input('remover_logo')) {
            if (Settings::get('escola_logo')) delete_upload(Settings::get('escola_logo'), self::LOGO_DIR);
            Settings::set('escola_logo', $logo ?? '');
            $alteradas[] = $logo ? 'Logo da escola atualizada' : 'Logo da escola removida';
        }
        foreach ($vals as $k => $v) {
            if ((string) Settings::get($k) !== (string) $v) {
                $alteradas[] = self::CAMPOS[$k][1] . ': ' . Settings::get($k) . ' → ' . $v;
                Settings::set($k, $v);
            }
        }
        if ($alteradas) Audit::log('configuracoes', 'alterou_configuracoes', null, implode('; ', $alteradas));
        flash('success', $alteradas ? 'Configurações salvas (' . count($alteradas) . ' alteração(ões)).' : 'Nenhuma alteração.');
        redirect($voltar);
    }
}
