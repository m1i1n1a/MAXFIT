<?php
/* MaxFit admin — front controller. Included by the hidden panel folder's index.php. */
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';
require APP_DIR . '/orders.php';
require APP_DIR . '/auth.php';
require __DIR__ . '/ui.php';

security_headers(true);
if (!is_installed()) { header('Location: install.php'); exit; }

set_exception_handler(function (Throwable $t) {
    error_log('[admin] ' . $t->getMessage() . ' @ ' . $t->getFile() . ':' . $t->getLine());
    http_response_code(500);
    echo '<!DOCTYPE html><meta charset="utf-8"><body style="font-family:sans-serif;padding:40px;direction:rtl">حصل خطأ في السيرفر. اتسجّل في ملف الأخطاء.</body>';
});

admin_session_start(panel_base());
$p = preg_replace('/[^a-z_]/', '', (string)($_GET['p'] ?? 'dashboard'));
$isPost = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';

/* ---------- login (public) ---------- */
if (!current_user()) {
    $err = null;
    if ($isPost && $p === 'login') {
        csrf_check();
        $err = attempt_login(post('username', 40), (string)($_POST['password'] ?? ''));
        if ($err === null) redirect(url());
    }
    require __DIR__ . '/pages/login.php';
    exit;
}

if ($isPost) csrf_check();

if ($p === 'logout' && $isPost) { log_action(uid(), 'logout'); logout(); redirect(url()); }

$pages = ['dashboard', 'orders', 'order', 'labels', 'export', 'shipping', 'coupons', 'users', 'settings', 'account', 'log'];
if (!in_array($p, $pages, true)) $p = 'dashboard';
require __DIR__ . '/pages/' . $p . '.php';
