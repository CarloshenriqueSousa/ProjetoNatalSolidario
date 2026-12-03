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
        'rifa_prazo_dias' => ['int', 'Prazo para devolução/prestação'],
        'rifa_regularizacao_dias' => ['int', 'Prazo padrão para regularização'],
        'rifa_prazo_pagamento_dias' => ['int', 'Tolerância para pagamento'],
        'rifa_valor_minimo' => ['money', 'Valor mínimo de prestação'], 'rifa_usar_numeracao' => ['bool', 'Numeração inicial/final'],
        'rifa_perdida_cobrar' => ['bool', 'Cobrar rifas perdidas'],
        'perc_turma' => ['pct', 'Percentual da turma'], 'perc_escola' => ['pct', 'Percentual da escola'],
        'validade_alerta_dias' => ['int', 'Alerta de vencimento'], 'validade_minima_dias' => ['int', 'Validade mínima (edital)'],
        'modulo_higiene' => ['bool', 'Categoria Higiene'],
    ];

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
            if (!isset(self::CAMPOS[$k])) continue;
            [$tipo, $label] = self::CAMPOS[$k];
            $v = is_string($v) ? trim($v) : '';
            switch ($tipo) {
                case 'int':
                    if (!ctype_digit($v)) $errors[] = "\"$label\" deve ser um número inteiro.";
                    elseif ($k === 'rifa_regularizacao_dias' && (int) $v > 3650) $errors[] = "\"$label\" não pode ultrapassar 3650 dias.";
                    break;
                case 'money':
                    $v = (string) parse_money($v);
                    if ((float) $v < 0) $errors[] = "\"$label\" não pode ser negativo.";
                    break;
                case 'pct':
                    $v = str_replace(',', '.', $v);
                    if (!is_numeric($v) || $v < 0 || $v > 100) $errors[] = "\"$label\" deve estar entre 0 e 100.";
                    break;
                case 'text':
                    if ($v === '') $errors[] = "\"$label\" é obrigatório.";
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
        if (isset($vals['perc_turma']) || isset($vals['perc_escola'])) {
            $pt = (float) ($vals['perc_turma'] ?? Settings::get('perc_turma'));
            $pe = (float) ($vals['perc_escola'] ?? Settings::get('perc_escola'));
            if (abs($pt + $pe - 100) > 0.001) $errors[] = 'Os percentuais da turma e da escola devem somar 100%.';
        }
        if ($vals['rifa_valor'] ?? null) {
            if ((float) $vals['rifa_valor'] <= 0) $errors[] = 'O valor da rifa deve ser maior que zero.';
        }
        if ($errors) $this->fail($errors, $voltar);
        $alteradas = [];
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
