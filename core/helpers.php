<?php
/**
 * Funções auxiliares globais (views, URLs, segurança, formatação).
 */

/** Escapa saída HTML (proteção contra XSS). */
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/** Caminho base da aplicação (funciona em subpastas, ex.: XAMPP/htdocs/projeto/public). */
function base_path(): string
{
    static $base = null;
    if ($base === null) {
        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
        // dirname('/index.php') devolve '\' no Windows; normaliza para não gerar URLs "/\/".
        $base = rtrim(str_replace('\\', '/', dirname($script)), '/') . '/';
        // Subdomínio na raiz do projeto: o .htaccess reescreve /x para /public/x, então a URL pública não leva o /public.
        $uri = isset($_SERVER['REQUEST_URI']) ? (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) : null;
        if ($uri !== null && str_ends_with($base, '/public/') && !str_starts_with($uri, $base)) {
            $base = substr($base, 0, -strlen('public/'));
        }
    }
    return $base;
}

/** Gera URL de rota: url('rifas/ver', ['id' => 3]) => /index.php?r=rifas/ver&id=3 */
function url(string $route = '', array $params = []): string
{
    $q = $route === '' ? $params : array_merge(['r' => $route], $params);
    return base_path() . 'index.php' . ($q ? '?' . http_build_query($q) : '');
}

function asset(string $path): string
{
    $file = ROOT_PATH . '/public/assets/' . $path;
    $v = file_exists($file) ? filemtime($file) : 1;
    return base_path() . 'assets/' . $path . '?v=' . $v;
}

function redirect(string $route, array $params = []): void
{
    header('Location: ' . url($route, $params));
    exit;
}

function back(): void
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    $host = parse_url($ref, PHP_URL_HOST);
    if (!$ref || ($host && $host !== parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST))) {
        $ref = url('dashboard');
    }
    header('Location: ' . $ref);
    exit;
}

/** HTTPS direto ou APP_URL https (TLS terminado no proxy); X-Forwarded-* não é confiável. */
function conexao_segura(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || stripos((string) APP_URL, 'https://') === 0;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function input(string $key, $default = null)
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $v;
}

function input_int(string $key, int $default = 0): int
{
    $v = input($key);
    return is_numeric($v) ? (int) $v : $default;
}

/** Converte "1.234,56" ou "1234.56" para float. */
function input_money(string $key): float
{
    return parse_money((string) input($key, '0'));
}

function parse_money(string $v): float
{
    $v = trim(str_replace(['R$', ' '], '', $v));
    if ($v === '') return 0.0;
    if (strpos($v, ',') !== false) {
        $v = str_replace('.', '', $v);
        $v = str_replace(',', '.', $v);
    }
    return round((float) $v, 2);
}

/** Converte uma entrada monetária válida em centavos, sem aritmética de ponto flutuante. */
function parse_money_cents(string $value): ?int
{
    $value = trim(str_replace(['R$', ' ', "\u{00A0}"], '', $value));
    if (!preg_match('/^([+-]?)(?:(\d{1,3}(?:\.\d{3})*|\d+)(?:,(\d{1,2}))?|(\d+)\.(\d{1,2}))$/D', $value, $match, PREG_UNMATCHED_AS_NULL)) {
        return null;
    }

    $whole = str_replace('.', '', $match[2] ?? $match[4] ?? '');
    $fraction = $match[3] ?? $match[5] ?? '';
    $digits = ltrim($whole . str_pad($fraction, 2, '0'), '0');
    $digits = $digits === '' ? '0' : $digits;
    $maximum = (string) PHP_INT_MAX;
    if (strlen($digits) > strlen($maximum) || (strlen($digits) === strlen($maximum) && strcmp($digits, $maximum) > 0)) {
        return null;
    }

    $cents = (int) $digits;
    return $match[1] === '-' ? -$cents : $cents;
}

function input_money_cents(string $key): ?int
{
    $cents = parse_money_cents((string) input($key, ''));
    return $cents !== null && abs($cents) <= 999999999999 ? $cents : null;
}

function money_from_cents(int $cents): string
{
    $amount = (string) abs($cents);
    $amount = str_pad($amount, 3, '0', STR_PAD_LEFT);
    $formatted = substr($amount, 0, -2) . '.' . substr($amount, -2);
    return $cents < 0 ? '-' . $formatted : $formatted;
}

function valid_date(string $v): bool
{
    return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $v, $parts) === 1 && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
}

function input_date(string $key): ?string
{
    $v = (string) input($key, '');
    return valid_date($v) ? $v : null;
}

function only_digits(string $v): string
{
    return preg_replace('/\D+/', '', $v);
}

/** Telefone no padrão "(85) 99999-9999" ou "(85) 3333-4444". '' quando vazio, null quando inválido. */
function normalize_phone(string $v): ?string
{
    $d = only_digits($v);
    if ($d === '') return '';
    if (strlen($d) === 11) return sprintf('(%s) %s-%s', substr($d, 0, 2), substr($d, 2, 5), substr($d, 7));
    if (strlen($d) === 10) return sprintf('(%s) %s-%s', substr($d, 0, 2), substr($d, 2, 4), substr($d, 6));
    return null;
}

/** Telefone do formulário já padronizado (null quando vazio); telefone inválido vira mensagem em $errors. */
function input_phone(array &$errors, string $key = 'telefone'): ?string
{
    $tel = normalize_phone((string) input($key, ''));
    if ($tel === null) $errors[] = 'Telefone inválido: informe DDD + número, ex.: (85) 99999-9999.';
    return $tel ?: null;
}

/** Valida e formata CPF (000.000.000-00) ou CNPJ (00.000.000/0000-00). '' quando vazio, null quando inválido. */
function normalize_document(string $v, string $tipo): ?string
{
    $d = only_digits($v);
    if ($d === '') return '';
    $len = $tipo === 'cpf' ? 11 : 14;
    if (strlen($d) !== $len || preg_match('/^(\d)\1+$/', $d)) return null;
    // Dígitos verificadores: pesos decrescentes (CPF) ou 5..2/9..2 (CNPJ), módulo 11.
    for ($pos = $len - 2; $pos < $len; $pos++) {
        $sum = 0;
        for ($i = 0; $i < $pos; $i++) {
            $peso = $tipo === 'cpf' ? $pos + 1 - $i : (($pos - $i - 1) % 8) + 2;
            $sum += (int) $d[$i] * $peso;
        }
        $dv = $sum % 11 < 2 ? 0 : 11 - $sum % 11;
        if ((int) $d[$pos] !== $dv) return null;
    }
    return $tipo === 'cpf'
        ? vsprintf('%s.%s.%s-%s', [substr($d, 0, 3), substr($d, 3, 3), substr($d, 6, 3), substr($d, 9)])
        : vsprintf('%s.%s.%s/%s-%s', [substr($d, 0, 2), substr($d, 2, 3), substr($d, 5, 3), substr($d, 8, 4), substr($d, 12)]);
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function today(): string
{
    return date('Y-m-d');
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): void
{
    $sent = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        flash('error', 'Sua sessão expirou ou o formulário é inválido. Tente novamente.');
        back();
    }
}

/* ---------- Flash / old input ---------- */

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

function flashes(): array
{
    $f = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $f;
}

function remember_input(): void
{
    $data = $_POST;
    unset($data['_csrf'], $data['senha'], $data['senha_confirmacao']);
    $_SESSION['_old'] = $data;
}

function old(string $key, $default = '')
{
    return $_SESSION['_old'][$key] ?? $default;
}

function clear_old(): void
{
    unset($_SESSION['_old']);
}

/* ---------- Formatação ---------- */

function money($v): string
{
    $cents = parse_money_cents((string) ($v ?? '0'));
    if ($cents === null) {
        throw new InvalidArgumentException('Valor monetário inválido.');
    }
    $amount = ltrim(money_from_cents($cents), '-');
    [$whole, $fraction] = explode('.', $amount, 2);
    $formatted = number_format((int) $whole, 0, ',', '.') . ',' . $fraction;
    return 'R$ ' . ($cents < 0 ? '-' : '') . $formatted;
}

function num($v, int $dec = 0): string
{
    return number_format((float) $v, $dec, ',', '.');
}

function pct($v, int $dec = 1): string
{
    return number_format((float) $v, $dec, ',', '.') . '%';
}

function br_date(?string $d): string
{
    if (!$d) return '—';
    $t = strtotime($d);
    return $t ? date('d/m/Y', $t) : '—';
}

function br_datetime(?string $d): string
{
    if (!$d) return '—';
    $t = strtotime($d);
    return $t ? date('d/m/Y H:i', $t) : '—';
}

function days_between(string $from, string $to): int
{
    return (int) floor((strtotime(substr($to, 0, 10)) - strtotime(substr($from, 0, 10))) / 86400);
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    $i = mb_substr($parts[0] ?? '', 0, 1);
    if (count($parts) > 1) {
        $i .= mb_substr(end($parts), 0, 1);
    }
    return mb_strtoupper($i);
}

/** Renderiza um ícone do sprite SVG. */
function icon(string $name, string $class = ''): string
{
    return '<svg class="icon ' . e($class) . '" aria-hidden="true"><use href="#i-' . e($name) . '"></use></svg>';
}

/** Badge de status padronizado. */
function badge(string $label, string $tone = 'neutral'): string
{
    return '<span class="badge badge-' . e($tone) . '">' . e($label) . '</span>';
}

function selected($a, $b): string
{
    return (string) $a === (string) $b ? 'selected' : '';
}

function checked($v): string
{
    return $v ? 'checked' : '';
}

/** Card de indicador (KPI). */
function kpi(string $label, string $value, string $icon, string $tone = '', string $foot = '', ?array $spark = null): string
{
    $s = $spark ? '<div data-chart="spark" data-config=\'' . e(json_encode(['values' => array_values($spark)])) . '\'></div>' : '';
    return '<div class="kpi"><div class="kpi-top"><span class="kpi-label">' . e($label) . '</span><span class="kpi-icon ' . e($tone) . '">' . icon($icon) . '</span></div>'
        . '<div class="kpi-value">' . $value . '</div>' . ($foot !== '' ? '<div class="kpi-foot">' . $foot . '</div>' : '') . $s . '</div>';
}

/** Atributo data-config JSON seguro para gráficos. */
function chart_config(array $cfg): string
{
    return e(json_encode($cfg, JSON_UNESCAPED_UNICODE));
}

function empty_state(string $title, string $text = '', string $icon = 'box', string $action = ''): string
{
    return '<div class="empty"><div class="empty-icon">' . icon($icon) . '</div><h3>' . e($title) . '</h3>'
        . ($text ? '<p>' . e($text) . '</p>' : '') . ($action ? '<div class="mt-2">' . $action . '</div>' : '') . '</div>';
}

/* ---------- Upload de imagens (logos) ---------- */

const UPLOAD_IMAGE_TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/gif' => 'gif'];

/** Valida e salva a imagem enviada em public/$dir. Retorna o caminho público, ou null quando nenhuma foi enviada. */
function upload_image(string $field, string $dir, array &$errors, int $maxBytes = 2 * 1024 * 1024): ?string
{
    $f = $_FILES[$field] ?? null;
    if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) { $errors[] = 'Não foi possível receber a imagem. Tente novamente.'; return null; }
    if ($f['size'] > $maxBytes) { $errors[] = 'A imagem deve ter no máximo ' . round($maxBytes / 1048576) . ' MB.'; return null; }
    // O tipo vem do conteúdo do arquivo, nunca do nome enviado; a extensão salva é a do tipo detectado.
    $ext = UPLOAD_IMAGE_TYPES[(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name'])] ?? null;
    if (!$ext || !getimagesize($f['tmp_name'])) { $errors[] = 'A imagem deve ser PNG, JPG, WEBP ou GIF.'; return null; }
    $abs = ROOT_PATH . '/public/' . $dir;
    if (!is_dir($abs) && !mkdir($abs, 0775, true)) { $errors[] = 'Não foi possível salvar a imagem.'; return null; }
    $nome = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], "$abs/$nome")) { $errors[] = 'Não foi possível salvar a imagem.'; return null; }
    return $dir . '/' . $nome;
}

/** Apaga uma imagem enviada, somente se estiver dentro da pasta esperada. */
function delete_upload(string $path, string $dir): void
{
    if (preg_match('#^' . preg_quote($dir, '#') . '/[a-f0-9]{32}\.(png|jpg|webp|gif)$#', $path) && is_file(ROOT_PATH . '/public/' . $path)) {
        unlink(ROOT_PATH . '/public/' . $path);
    }
}

/** Cor hexadecimal #rrggbb válida, ou null. */
function valid_hex_color(string $v): ?string
{
    return preg_match('/^#[0-9a-f]{6}$/iD', $v) ? strtolower($v) : null;
}

/** Mistura a cor com branco (peso > 0) ou preto (peso < 0). */
function mix_color(string $hex, float $peso): string
{
    $alvo = $peso >= 0 ? 255 : 0;
    $p = abs($peso);
    $out = '#';
    foreach (str_split(substr($hex, 1), 2) as $c) {
        $out .= str_pad(dechex((int) round(hexdec($c) + ($alvo - hexdec($c)) * $p)), 2, '0', STR_PAD_LEFT);
    }
    return $out;
}

/** <style> com a cor principal escolhida nas Configurações, para o tema claro e o escuro. */
function theme_style(): string
{
    $c = valid_hex_color((string) Settings::get('tema_cor', '')) ?? '#35874a';
    [$r, $g, $b] = array_map('hexdec', str_split(substr($c, 1), 2));
    return '<style>:root{--primary:' . $c . ';--primary-hover:' . mix_color($c, -0.15) . ';--primary-soft:' . mix_color($c, 0.9)
        . ';--primary-ink:' . mix_color($c, -0.3) . ";--ring:0 0 0 3px rgba($r,$g,$b,.22);--chart-1:$c}"
        . ':root[data-theme="dark"]{--primary:' . mix_color($c, 0.2) . ';--primary-hover:' . mix_color($c, 0.35)
        . ";--primary-soft:rgba($r,$g,$b,.2);--primary-ink:" . mix_color($c, 0.6) . '}</style>';
}

/** Favicon na cor principal. */
function favicon_tag(): string
{
    $c = rawurlencode(valid_hex_color((string) Settings::get('tema_cor', '')) ?? '#35874a');
    return '<link rel="icon" href="data:image/svg+xml,<svg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'0 0 32 32\'><rect width=\'32\' height=\'32\' rx=\'6\' fill=\'' . $c . '\'/><path d=\'M16 7l2.4 5 5.6.8-4 3.9.9 5.5-4.9-2.6-4.9 2.6.9-5.5-4-3.9 5.6-.8z\' fill=\'white\'/></svg>">';
}
