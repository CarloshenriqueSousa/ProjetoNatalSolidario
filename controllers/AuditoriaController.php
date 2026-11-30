<?php
/**
 * Histórico (auditoria) — todas as ações relevantes realizadas no sistema.
 */
class AuditoriaController extends Controller
{
    public function index(): void
    {
        Auth::require('auditoria');
        $f = ['modulo' => input('modulo', ''), 'usuario_id' => input_int('usuario_id'), 'de' => input_date('de'), 'ate' => input_date('ate')];
        $w = ['1=1'];
        $p = [];
        if ($f['modulo'])     { $w[] = 'a.modulo = :m'; $p[':m'] = $f['modulo']; }
        if ($f['usuario_id']) { $w[] = 'a.usuario_id = :u'; $p[':u'] = $f['usuario_id']; }
        if ($f['de'])         { $w[] = 'a.criado_em >= :de'; $p[':de'] = $f['de'] . ' 00:00:00'; }
        if ($f['ate'])        { $w[] = 'a.criado_em <= :ate'; $p[':ate'] = $f['ate'] . ' 23:59:59'; }
        $page = max(1, input_int('p', 1));
        $per = 50;
        $total = (int) Database::value('SELECT COUNT(*) FROM auditoria a WHERE ' . implode(' AND ', $w), $p);
        $logs = Database::all(
            'SELECT a.*, u.nome AS usuario_nome FROM auditoria a LEFT JOIN usuarios u ON u.id = a.usuario_id WHERE ' . implode(' AND ', $w)
            . ' ORDER BY a.id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per),
            $p
        );
        $this->view('auditoria/index', [
            'title' => 'Histórico', 'logs' => $logs, 'f' => $f, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per)), 'total' => $total,
            'modulos' => array_column(Database::all('SELECT DISTINCT modulo FROM auditoria ORDER BY modulo'), 'modulo'),
            'usuarios' => Database::all('SELECT id, nome FROM usuarios ORDER BY nome'),
        ]);
    }
}
