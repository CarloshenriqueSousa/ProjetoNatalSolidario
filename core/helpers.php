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
