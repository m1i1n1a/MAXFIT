<?php
/* MaxFit — admin authentication: hardened session, login throttling, CSRF, roles. */
declare(strict_types=1);

const SESSION_IDLE = 4 * 3600;      // log out after 4h idle
const SESSION_MAX  = 24 * 3600;     // hard cap 24h
const LOGIN_MAX_PER_IP   = 5;       // failed attempts / 15 min / IP
const LOGIN_MAX_PER_USER = 10;      // failed attempts / 15 min / username (any IP)
const LOGIN_WINDOW = 900;

function is_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);
}

function admin_session_start(string $basePath): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_name('mf_adm');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string)SESSION_MAX);
    $dir = APP_DIR . '/storage/sessions';
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    if (is_dir($dir) && is_writable($dir)) session_save_path($dir);
    session_set_cookie_params([
        'lifetime' => 0, 'path' => $basePath, 'secure' => is_https(),
        'httponly' => true, 'samesite' => 'Strict',
    ]);
    session_start();
    $t = time();
    if (!empty($_SESSION['uid'])) {
        $idle = $t - (int)($_SESSION['seen'] ?? 0);
        $age  = $t - (int)($_SESSION['born'] ?? 0);
        $uaOk = hash_equals((string)($_SESSION['ua'] ?? ''), ua_hash());
        if ($idle > SESSION_IDLE || $age > SESSION_MAX || !$uaOk) { logout(); session_start(); }
        else $_SESSION['seen'] = $t;
    }
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function ua_hash(): string { return hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? '')); }

function current_user(): ?array {
    static $u = false;
    if ($u !== false) return $u;
    $u = null;
    if (!empty($_SESSION['uid'])) {
        $row = q('SELECT id, username, name, role, active, password_hash FROM users WHERE id = ?', [(int)$_SESSION['uid']])->fetch();
        $pwOk = $row && (empty($_SESSION['pw']) || hash_equals((string)$_SESSION['pw'], hash('sha256', (string)$row['password_hash'])));
        // Deactivated, deleted, or password-reset users are kicked out on their next request.
        if ($row && (int)$row['active'] === 1 && $pwOk) {
            unset($row['password_hash']);
            $u = $row;
        } else {
            logout();
        }
    }
    return $u;
}
function is_admin(): bool { $u = current_user(); return $u && $u['role'] === 'admin'; }
function uid(): ?int { $u = current_user(); return $u ? (int)$u['id'] : null; }

/** Returns null on success or an Arabic error message. */
function attempt_login(string $username, string $password): ?string {
    $ip = client_ip();
    $username = mb_strtolower(trim($username));
    // Hash username for the rate bucket so long inputs never overflow VARCHAR(60).
    $userBucket = 'login_fail:' . substr(hash('sha256', $username), 0, 32);
    if (rate_count('login_fail', LOGIN_WINDOW, $ip) >= LOGIN_MAX_PER_IP
        || rate_count($userBucket, LOGIN_WINDOW, null) >= LOGIN_MAX_PER_USER) {
        return 'محاولات كتير غلط. استنى 15 دقيقة وجرب تاني.';
    }
    $row = q('SELECT id, password_hash, active FROM users WHERE username = ?', [$username])->fetch();
    // Always run a hash check so response time doesn't reveal whether the username exists.
    $hash = $row['password_hash'] ?? '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
    $ok = password_verify($password, $hash) && $row && (int)$row['active'] === 1;
    if (!$ok) {
        rate_hit('login_fail', $ip);
        rate_hit($userBucket, $ip);
        log_action($row ? (int)$row['id'] : null, 'login_failed', 'username=' . mb_substr($username, 0, 100));
        return 'اسم المستخدم أو كلمة المرور غلط.';
    }
    $finalHash = (string)$row['password_hash'];
    if (password_needs_rehash($finalHash, PASSWORD_DEFAULT)) {
        $finalHash = password_hash($password, PASSWORD_DEFAULT);
        q('UPDATE users SET password_hash = ? WHERE id = ?', [$finalHash, $row['id']]);
    }
    session_regenerate_id(true);
    $_SESSION = [
        'uid' => (int)$row['id'],
        'born' => time(),
        'seen' => time(),
        'ua' => ua_hash(),
        'pw' => hash('sha256', $finalHash),
        'csrf' => bin2hex(random_bytes(32)),
    ];
    q('UPDATE users SET last_login_at = ? WHERE id = ?', [now(), $row['id']]);
    log_action((int)$row['id'], 'login');
    return null;
}

function logout(): void {
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'],
                  'httponly' => true, 'samesite' => 'Strict']);
        session_destroy();
    }
}

function csrf_token(): string { return (string)($_SESSION['csrf'] ?? ''); }
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check(): void {
    $want = csrf_token();
    $t = (string)($_POST['_csrf'] ?? '');
    if ($want === '' || !hash_equals($want, $t)) {
        http_response_code(419);
        exit('انتهت صلاحية الصفحة. ارجع وحدّث الصفحة وجرب تاني.');
    }
}

function password_problem(string $p, string $username = ''): ?string {
    if (mb_strlen($p) < 10) return 'كلمة المرور لازم تكون 10 حروف على الأقل.';
    if (!preg_match('/[A-Za-z]/', $p) || !preg_match('/\d/', $p)) return 'كلمة المرور لازم يكون فيها حروف وأرقام.';
    if ($username !== '' && stripos($p, $username) !== false) return 'كلمة المرور مينفعش يكون فيها اسم المستخدم.';
    return null;
}
