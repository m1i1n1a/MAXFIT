<?php
/* MaxFit — core: config, database, helpers, security headers. */
declare(strict_types=1);

define('APP_DIR', __DIR__);
define('ROOT_DIR', dirname(__DIR__));
define('CONFIG_FILE', APP_DIR . '/config.php');

date_default_timezone_set('Africa/Cairo');
ini_set('display_errors', '0');
if (!is_dir(APP_DIR . '/storage')) @mkdir(APP_DIR . '/storage', 0700, true);
ini_set('log_errors', '1');
ini_set('error_log', APP_DIR . '/storage/php-errors.log');
mb_internal_encoding('UTF-8');

function is_installed(): bool { return is_file(CONFIG_FILE); }

function config(string $key, $default = null) {
    static $cfg = null;
    if ($cfg === null) $cfg = is_installed() ? (require CONFIG_FILE) : [];
    return $cfg[$key] ?? $default;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $opts = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
    if (config('db_driver') === 'sqlite') {
        $pdo = new PDO('sqlite:' . config('db_path'), null, null, $opts);
        $pdo->exec('PRAGMA foreign_keys = ON');
    } else {
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', config('db_host', 'localhost'), config('db_name'));
        $pdo = new PDO($dsn, config('db_user'), config('db_pass'), $opts);
        $pdo->exec("SET time_zone = '+00:00'");
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function e($s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function now(): string { return date('Y-m-d H:i:s'); }
function client_ip(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45); }

/* Strip control chars, trim, cap length. */
function clean($v, int $max = 500): string {
    $v = is_scalar($v) ? (string)$v : '';
    $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '';
    return mb_substr(trim($v), 0, $max);
}

/* ---------- settings (key/value) ---------- */
function setting(string $key, $default = null) {
    static $cache = null;
    if ($cache === null || $key === '__reload') {
        $cache = [];
        foreach (q('SELECT k, v FROM settings')->fetchAll() as $r) $cache[$r['k']] = $r['v'];
        if ($key === '__reload') return null;
    }
    return $cache[$key] ?? $default;
}
function set_setting(string $key, string $value): void {
    q('DELETE FROM settings WHERE k = ?', [$key]);
    q('INSERT INTO settings (k, v) VALUES (?, ?)', [$key, $value]);
}

/* ---------- rate limiting ---------- */
function rate_hit(string $bucket, string $ip = ''): void {
    q('INSERT INTO rate_hits (bucket, ip, created_at) VALUES (?, ?, ?)', [$bucket, $ip ?: client_ip(), now()]);
    if (random_int(1, 50) === 1) q('DELETE FROM rate_hits WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
}
function rate_count(string $bucket, int $seconds, ?string $ip = null): int {
    $since = date('Y-m-d H:i:s', time() - $seconds);
    if ($ip === null) return (int)q('SELECT COUNT(*) FROM rate_hits WHERE bucket = ? AND created_at >= ?', [$bucket, $since])->fetchColumn();
    return (int)q('SELECT COUNT(*) FROM rate_hits WHERE bucket = ? AND ip = ? AND created_at >= ?', [$bucket, $ip, $since])->fetchColumn();
}

/* ---------- HTTP ---------- */
function security_headers(bool $admin = false): void {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    if ($admin) {
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('Cache-Control: no-store, private');
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
    }
}

function json_out(array $data, int $code = 200, int $maxAge = 0): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    // maxAge lets the CDN/browser reuse cheap public reads (shipping table); tokens stay valid for a day anyway.
    header($maxAge > 0 ? 'Cache-Control: public, max-age=' . $maxAge : 'Cache-Control: no-store');
    security_headers();
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function json_input(): array {
    $raw = file_get_contents('php://input', false, null, 0, 20000);
    $d = json_decode((string)$raw, true);
    return is_array($d) ? $d : [];
}

function require_method(string $m): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $m) json_out(['ok' => false, 'error' => 'method'], 405);
}

/* Reject cross-site POSTs to the public API (browsers always send Origin on POST fetch). */
function same_origin_or_die(): void {
    $origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($origin === '') return;
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    if (strtolower((string)parse_url($origin, PHP_URL_HOST) . (parse_url($origin, PHP_URL_PORT) ? ':' . parse_url($origin, PHP_URL_PORT) : '')) !== $host) {
        json_out(['ok' => false, 'error' => 'origin'], 403);
    }
}

/* Signed timestamp handed to the order form; proves the form was loaded and filled by a human-paced client. */
function form_token(): string {
    $t = (string)time();
    return $t . '.' . substr(hash_hmac('sha256', $t, (string)config('app_key')), 0, 32);
}
function form_token_age(string $tok): ?int {
    $p = explode('.', $tok, 2);
    if (count($p) !== 2 || !ctype_digit($p[0])) return null;
    $want = substr(hash_hmac('sha256', $p[0], (string)config('app_key')), 0, 32);
    if (!hash_equals($want, $p[1])) return null;
    return time() - (int)$p[0];
}

function api_boot(): void {
    if (!is_installed()) json_out(['ok' => false, 'error' => 'not_installed'], 503);
    set_exception_handler(function (Throwable $t) {
        error_log('[api] ' . $t->getMessage() . ' @ ' . $t->getFile() . ':' . $t->getLine());
        json_out(['ok' => false, 'error' => 'server'], 500);
    });
}
