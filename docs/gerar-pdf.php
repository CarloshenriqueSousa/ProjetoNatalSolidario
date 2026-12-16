<?php
/**
 * Gera docs/guia-hostinger.pdf (guia local e Hostinger) a partir de docs/guia-hostinger.html, com o Dompdf do vendor/:
 *
 *   php docs/gerar-pdf.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../vendor/autoload.php';

$html = file_get_contents(__DIR__ . '/guia-hostinger.html');
if ($html === false) {
    fwrite(STDERR, "Não foi possível ler docs/guia-hostinger.html\n");
    exit(1);
}

$opt = new \Dompdf\Options();
$opt->set('isHtml5ParserEnabled', true);
$opt->set('defaultFont', 'DejaVu Sans');
$pdf = new \Dompdf\Dompdf($opt);
$pdf->loadHtml($html, 'UTF-8');
$pdf->setPaper('A4', 'portrait');
$pdf->render();
$canvas = $pdf->getCanvas();
$canvas->page_text($canvas->get_width() / 2 - 30, $canvas->get_height() - 30, 'Página {PAGE_NUM} de {PAGE_COUNT}', null, 8, [0.45, 0.48, 0.55]);

$destino = __DIR__ . '/guia-hostinger.pdf';
if (file_put_contents($destino, $pdf->output()) === false) {
    fwrite(STDERR, "Não foi possível gravar $destino\n");
    exit(1);
}
echo "PDF gerado: docs/guia-hostinger.pdf ({$canvas->get_page_count()} páginas)\n";
