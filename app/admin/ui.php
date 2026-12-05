<?php
/* MaxFit admin — shared UI helpers and page layout. */
declare(strict_types=1);

function panel_base(): string {
    $d = rtrim(str_replace('\\', '/', dirname((string)$_SERVER['SCRIPT_NAME'])), '/');
    return $d . '/';
}
function url(array $params = []): string { return 'index.php' . ($params ? '?' . http_build_query($params) : ''); }
function redirect(string $to): void { header('Location: ' . $to, true, 303); exit; }
function flash(?string $msg = null, string $type = 'ok'): array {
    if ($msg !== null) { $_SESSION['flash'][] = [$type, $msg]; return []; }
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}
function post(string $k, int $max = 500): string { return clean($_POST[$k] ?? '', $max); }
function money($n): string { return number_format((int)$n) . ' ج.م'; }
function status_badge(string $s): string {
    return '<span class="badge ' . e(STATUSES[$s]['cls'] ?? '') . '">' . e(status_label($s)) . '</span>';
}
function wa_link(string $phone, string $text = ''): string {
    $intl = '2' . ltrim($phone, '+');
    return 'https://wa.me/' . $intl . ($text !== '' ? '?text=' . rawurlencode($text) : '');
}
function fmt_dt(?string $dt): string { return $dt ? e(substr($dt, 0, 16)) : '—'; }
function ago(?string $dt): string {
    if (!$dt) return '';
    $s = time() - strtotime($dt);
    if ($s < 60) return 'دلوقتي';
    if ($s < 3600) return 'من ' . intdiv($s, 60) . ' دقيقة';
    if ($s < 86400) return 'من ' . intdiv($s, 3600) . ' ساعة';
    return 'من ' . intdiv($s, 86400) . ' يوم';
}
function selected($a, $b): string { return (string)$a === (string)$b ? ' selected' : ''; }
function checked($v): string { return $v ? ' checked' : ''; }

function require_admin(): void {
    if (is_admin()) return;
    http_response_code(403);
    layout_start('غير مسموح', '');
    echo '<div class="card empty-state"><h2>الصفحة دي للمدير بس</h2><p>لو محتاج تدخلها كلم مدير الحساب.</p></div>';
    layout_end();
    exit;
}

function nav_items(): array {
    $new = (int)q("SELECT COUNT(*) FROM orders WHERE status = 'new'")->fetchColumn();
    $items = [
        ['dashboard', 'الرئيسية', '◧', 0, false],
        ['orders', 'الطلبات', '☰', $new, false],
        ['shipping', 'أسعار الشحن', '⛟', 0, true],
        ['coupons', 'كوبونات الخصم', '%', 0, true],
        ['users', 'الفريق', '☺', 0, true],
        ['settings', 'الإعدادات', '⚙', 0, true],
        ['log', 'سجل النشاط', '⌚', 0, true],
    ];
    return array_values(array_filter($items, fn($i) => !$i[4] || is_admin()));
}

function layout_start(string $title, string $active, bool $bare = false): void {
    $u = current_user();
    $GLOBALS['__bare'] = $bare;
    echo '<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="UTF-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">'
       . '<meta name="robots" content="noindex, nofollow">'
       . '<title>' . e($title) . ' — لوحة MaxFit</title>'
       . '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
       . '<link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;500;700;800&display=swap" rel="stylesheet">'
       . '<link rel="stylesheet" href="panel.css?v=2"><link rel="icon" href="../assets/img/logo.png">'
       . '<script src="panel.js?v=2" defer></script></head>'
       . '<body class="' . ($bare ? 'bare' : 'has-side') . '">';
    if ($bare) { echo '<main class="bare-main">'; render_flash(); return; }
    echo '<aside class="side" id="side"><a class="brand" href="' . url() . '"><span class="brand-mark"><img src="../assets/img/logo.png" alt=""></span><span>MAX<em>FIT</em> <small>لوحة التحكم</small></span></a><nav>';
    foreach (nav_items() as [$key, $label, $ico, $count]) {
        echo '<a href="' . url(['p' => $key]) . '" class="' . ($active === $key ? 'on' : '') . '"><span class="ico">' . $ico . '</span>' . e($label)
           . ($count ? '<span class="count">' . $count . '</span>' : '') . '</a>';
    }
    echo '</nav><div class="side-foot"><div class="me"><b>' . e($u['name'] ?? '') . '</b><span>' . (($u['role'] ?? '') === 'admin' ? 'مدير' : 'موظف') . ' · ' . e($u['username'] ?? '') . '</span></div>'
       . '<a class="side-link" href="' . url(['p' => 'account']) . '">تغيير كلمة المرور</a>'
       . '<a class="side-link" href="../" target="_blank" rel="noopener">فتح الموقع ↗</a>'
       . '<form method="post" action="' . url(['p' => 'logout']) . '">' . csrf_field() . '<button class="side-link danger" type="submit">تسجيل الخروج</button></form></div></aside>'
       . '<div class="shell"><header class="top"><button class="menu-btn" data-toggle="side" aria-label="القائمة">☰</button><h1>' . e($title) . '</h1></header><main class="content">';
    render_flash();
}

function layout_end(): void {
    echo '</main>' . (empty($GLOBALS['__bare']) ? '</div>' : '') . '</body></html>';
}

function render_flash(): void {
    foreach (flash() as [$type, $msg]) echo '<div class="flash flash-' . e($type) . '">' . e($msg) . '</div>';
}

function pager(int $page, int $pages, array $params): string {
    if ($pages <= 1) return '';
    $h = '<nav class="pager">';
    $from = max(1, $page - 2); $to = min($pages, $page + 2);
    if ($page > 1) $h .= '<a href="' . url(array_merge($params, ['page' => $page - 1])) . '">‹ السابق</a>';
    for ($i = $from; $i <= $to; $i++) {
        $h .= $i === $page ? '<span class="on">' . $i . '</span>' : '<a href="' . url(array_merge($params, ['page' => $i])) . '">' . $i . '</a>';
    }
    if ($page < $pages) $h .= '<a href="' . url(array_merge($params, ['page' => $page + 1])) . '">التالي ›</a>';
    return $h . '</nav>';
}

function user_names(): array {
    static $m = null;
    if ($m === null) { $m = []; foreach (q('SELECT id, name FROM users')->fetchAll() as $r) $m[(int)$r['id']] = $r['name']; }
    return $m;
}
