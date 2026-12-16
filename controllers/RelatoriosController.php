<?php
/**
 * Relatórios — visualização em tela e exportação para PDF, Excel (XLSX) e CSV.
 */
class RelatoriosController extends Controller
{
    private function params(): array
    {
        return [
            'turma_id' => Auth::scopeTurma(input_int('turma_id')) ?: null,
            'categoria' => input('categoria') ?: null,
            'de' => input_date('de'), 'ate' => input_date('ate'),
            'ordem' => input('ordem') ?: 'pontos', 'id' => input_int('id'),
        ];
    }

    private function autorizar(string $tipo): void
    {
        Auth::require('relatorios');
        $modulo = $tipo === 'lote_rifa' ? 'rifas' : (Relatorio::TIPOS[$tipo][3] ?? null);
        if (!$modulo) {
            http_response_code(404);
            exit('Relatório inexistente.');
        }
        if (!Auth::can($modulo)) Auth::deny('Você não tem acesso a este relatório.');
    }

    public function index(): void
    {
        Auth::require('relatorios');
        $tipos = array_filter(Relatorio::TIPOS, fn($t) => Auth::can($t[3]));
        $this->view('relatorios/index', ['title' => 'Relatórios', 'tipos' => $tipos]);
    }

    public function ver(): void
    {
        $tipo = (string) input('tipo');
        $this->autorizar($tipo);
        Rifa::sincronizarStatus();
        $p = $this->params();
        $this->view('relatorios/ver', [
            'title' => Relatorio::TIPOS[$tipo][0] ?? 'Relatório', 'tipo' => $tipo, 'p' => $p, 'r' => Relatorio::build($tipo, $p),
            'turmas' => Database::all('SELECT id, nome FROM turmas WHERE ativo = 1 ORDER BY nome'),
        ]);
    }

    public function exportar(): void
    {
        $tipo = (string) input('tipo');
        $this->autorizar($tipo);
        Rifa::sincronizarStatus();
        $r = Relatorio::build($tipo, $this->params());
        $nome = 'natal-solidario-' . $tipo . '-' . date('Y-m-d');
        Audit::log('relatorios', 'exportou', null, $tipo . ' · ' . input('formato', 'pdf'));
        match (input('formato', 'pdf')) {
            'xlsx'  => $this->xlsx($r, $nome),
            'csv'   => $this->csv($r, $nome),
            default => $this->pdf($r, $nome),
        };
    }

    private function pdf(array $r, string $nome): void
    {
        if (!class_exists(\Dompdf\Dompdf::class)) {
            // Fallback: versão para impressão no navegador
            echo View::partial('relatorios/print', ['r' => $r, 'auto' => true]);
            return;
        }
        $opt = new \Dompdf\Options();
        $opt->set('isHtml5ParserEnabled', true);
        $opt->set('defaultFont', 'DejaVu Sans');
        $pdf = new \Dompdf\Dompdf($opt);
        $pdf->loadHtml(View::partial('relatorios/print', ['r' => $r, 'auto' => false]), 'UTF-8');
        $largo = max(array_map(fn($s) => count($s['colunas']), $r['secoes'] ?: [['colunas' => []]])) > 7;
        $pdf->setPaper('A4', $largo ? 'landscape' : 'portrait');
        $pdf->render();
        $canvas = $pdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 110, $canvas->get_height() - 28, 'Página {PAGE_NUM} de {PAGE_COUNT}', null, 7, [0.55, 0.58, 0.65]);
        $pdf->stream($nome . '.pdf', ['Attachment' => true]);
        exit;
    }

    private function xlsx(array $r, string $nome): void
    {
        if (!class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)) {
            $this->csv($r, $nome);
            return;
        }
        $ss = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $ss->getProperties()->setCreator(Settings::get('evento_nome'))->setTitle($r['titulo']);
        $sheet = $ss->getActiveSheet();
        $sheet->setTitle(mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', '', $r['titulo']), 0, 31));
        $row = 1;
        $sheet->setCellValue([1, $row], $r['titulo']);
        $sheet->getStyle([1, $row])->getFont()->setBold(true)->setSize(15)->getColor()->setRGB('D42A42');
        $row++;
        $sheet->setCellValue([1, $row], trim($r['subtitulo'] . ' · Gerado em ' . date('d/m/Y H:i'), ' ·'));
        $sheet->getStyle([1, $row])->getFont()->setItalic(true)->getColor()->setRGB('64748B');
        $row += 2;
        foreach ($r['resumo'] as [$k, $v]) {
            $sheet->setCellValue([1, $row], $k);
            $sheet->setCellValue([2, $row], $v);
            $sheet->getStyle([1, $row])->getFont()->setBold(true);
            $row++;
        }
        $maxCols = 1;
        foreach ($r['secoes'] as $s) {
            $row++;
            $sheet->setCellValue([1, $row], $s['titulo']);
            $sheet->getStyle([1, $row])->getFont()->setBold(true)->setSize(12);
            $row++;
            $maxCols = max($maxCols, count($s['colunas']));
            foreach ($s['colunas'] as $c => [$h]) {
                $sheet->setCellValue([$c + 1, $row], $h);
            }
            $sheet->getStyle([1, $row, count($s['colunas']), $row])->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '0D1626']],
            ]);
            $row++;
            $lines = $s['linhas'];
            if (!empty($s['total'])) $lines[] = $s['total'];
            foreach ($lines as $li => $linha) {
                foreach (array_values($linha) as $c => $v) {
                    $t = $s['colunas'][$c][1] ?? 'text';
                    if ($t === 'date' && $v) $v = br_date((string) $v);
                    if (in_array($t, ['int', 'money', 'pct'], true) && is_numeric($v)) {
                        $sheet->setCellValue([$c + 1, $row], $t === 'pct' ? $v / 100 : (float) $v);
                        $sheet->getStyle([$c + 1, $row])->getNumberFormat()->setFormatCode(
                            $t === 'money' ? '"R$" #,##0.00;[Red]-"R$" #,##0.00' : ($t === 'pct' ? '0.0%' : '#,##0')
                        );
                    } else {
                        $sheet->setCellValueExplicit([$c + 1, $row], (string) ($v ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    }
                }
                if (!empty($s['total']) && $li === count($lines) - 1) {
                    $sheet->getStyle([1, $row, count($s['colunas']), $row])->getFont()->setBold(true);
                }
                $row++;
            }
        }
        for ($c = 1; $c <= $maxCols; $c++) {
            $sheet->getColumnDimensionByColumn($c)->setAutoSize(true);
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $nome . '.xlsx"');
        header('Cache-Control: max-age=0');
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($ss))->save('php://output');
        exit;
    }

    private function csv(array $r, string $nome): void
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $nome . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // BOM para o Excel reconhecer UTF-8
        // Texto digitado (nome de família, patrocinador...) que começa com = + - @ tab ou CR viraria fórmula no Excel.
        $txt = static fn($v): string => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;
        fputcsv($out, [$txt($r['titulo'])], ';', '"', '');
        fputcsv($out, [$txt($r['subtitulo'])], ';', '"', '');
        foreach ($r['resumo'] as $kv) fputcsv($out, array_map($txt, $kv), ';', '"', '');
        foreach ($r['secoes'] as $s) {
            fputcsv($out, [], ';', '"', '');
            fputcsv($out, [$txt($s['titulo'])], ';', '"', '');
            fputcsv($out, array_map($txt, array_column($s['colunas'], 0)), ';', '"', '');
            $lines = $s['linhas'];
            if (!empty($s['total'])) $lines[] = $s['total'];
            foreach ($lines as $l) {
                $vals = [];
                foreach (array_values($l) as $c => $v) {
                    $t = $s['colunas'][$c][1] ?? 'text';
                    $vals[] = match ($t) {
                        'money', 'pct' => is_numeric($v) ? number_format((float) $v, 2, ',', '') : (string) $v,
                        'date' => $v ? br_date((string) $v) : '',
                        'int' => (string) ($v ?? ''),
                        default => $txt($v ?? ''),
                    };
                }
                fputcsv($out, $vals, ';', '"', '');
            }
        }
        fclose($out);
        exit;
    }
}
