<?php
/* MaxFit — one-time installer. Disables itself once app/config.php exists. Delete this file after installing. */
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
require APP_DIR . '/auth.php';
require APP_DIR . '/schema.php';
security_headers(true);

if (is_installed()) {
    http_response_code(404);
    exit('<!DOCTYPE html><meta charset="utf-8"><body style="font-family:sans-serif;padding:40px;direction:rtl">التثبيت اتعمل قبل كده. امسح ملف install.php من السيرفر.</body>');
}

$err = null;
$done = false;
$v = fn($k, $d = '') => htmlspecialchars((string)($_POST[$k] ?? $d), ENT_QUOTES, 'UTF-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $host = clean($_POST['db_host'] ?? 'localhost', 100);
    $name = clean($_POST['db_name'] ?? '', 100);
    $user = clean($_POST['db_user'] ?? '', 100);
    $pass = (string)($_POST['db_pass'] ?? '');
    $au = mb_strtolower(clean($_POST['admin_user'] ?? '', 40));
    $an = clean($_POST['admin_name'] ?? '', 80);
    $ap = (string)($_POST['admin_pass'] ?? '');
    $ap2 = (string)($_POST['admin_pass2'] ?? '');
    if ($name === '' || $user === '') $err = 'اكتب بيانات قاعدة البيانات.';
    elseif (!preg_match('/^[a-z0-9._-]{3,40}$/', $au)) $err = 'اسم المستخدم: حروف إنجليزي صغيرة وأرقام.';
    elseif ($pwErr = password_problem($ap, $au)) $err = $pwErr;
    elseif ($ap !== $ap2) $err = 'كلمتين المرور مش متطابقين.';
    else {
        try {
            $pdo = new PDO("mysql:host=$host;dbname=$name;charset=utf8mb4", $user, $pass,
                           [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
            install_run($pdo, true, $au, $an ?: $au, $ap);
            write_config(['db_driver' => 'mysql', 'db_host' => $host, 'db_name' => $name, 'db_user' => $user, 'db_pass' => $pass]);
            $pdo->prepare('INSERT INTO activity_log (user_id, action, details, ip, created_at) VALUES (NULL, ?, ?, ?, ?)')
                ->execute(['install', 'admin=' . $au, client_ip(), date('Y-m-d H:i:s')]);
            $done = true;
        } catch (PDOException $e) {
            error_log('[install] ' . $e->getMessage());
            $err = 'مقدرتش أتصل بقاعدة البيانات. راجع الاسم واليوزر والباسورد. (' . htmlspecialchars($e->getCode() . '', ENT_QUOTES) . ')';
        } catch (Throwable $e) {
            error_log('[install] ' . $e->getMessage());
            $err = $e->getMessage() === 'config_write' ? 'مقدرتش أكتب ملف app/config.php. اتأكد إن فولدر app قابل للكتابة.' : 'حصل خطأ أثناء التثبيت.';
        }
    }
}
?><!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex"><title>تثبيت لوحة MaxFit</title>
<link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="panel.css?v=2"></head>
<body class="bare"><main class="bare-main">
<div class="login-card card wide">
  <div class="login-logo"><img src="../assets/img/logo.png" alt="MaxFit"></div>
  <?php if ($done): ?>
    <h1>التثبيت تم ✓</h1>
    <p>قاعدة البيانات اتعملت، وأسعار الشحن اتضافت، وحساب المدير جاهز.</p>
    <div class="flash flash-warn"><b>مهم:</b> امسح ملف <code>install.php</code> من فولدر اللوحة على السيرفر دلوقتي.</div>
    <a class="btn btn-primary w-full" href="index.php">ادخل على اللوحة</a>
  <?php else: ?>
    <h1>تثبيت لوحة التحكم</h1>
    <p class="muted">اعمل قاعدة بيانات MySQL من hPanel ← قواعد البيانات، وحط بياناتها هنا.</p>
    <?php if ($err): ?><div class="flash flash-bad"><?= htmlspecialchars($err, ENT_QUOTES) ?></div><?php endif; ?>
    <form method="post" class="stack" autocomplete="off">
      <h3>قاعدة البيانات</h3>
      <label class="field"><span>الهوست</span><input name="db_host" dir="ltr" value="<?= $v('db_host', 'localhost') ?>" required></label>
      <label class="field"><span>اسم قاعدة البيانات</span><input name="db_name" dir="ltr" value="<?= $v('db_name') ?>" placeholder="db_name" required></label>
      <label class="field"><span>اسم المستخدم</span><input name="db_user" dir="ltr" value="<?= $v('db_user') ?>" placeholder="db_user" required></label>
      <label class="field"><span>كلمة المرور</span><input name="db_pass" type="password" dir="ltr"></label>
      <h3>حساب المدير</h3>
      <label class="field"><span>الاسم</span><input name="admin_name" value="<?= $v('admin_name') ?>"></label>
      <label class="field"><span>اسم المستخدم</span><input name="admin_user" dir="ltr" value="<?= $v('admin_user') ?>" required></label>
      <label class="field"><span>كلمة المرور</span><input name="admin_pass" type="password" dir="ltr" minlength="10" required autocomplete="new-password"></label>
      <label class="field"><span>كررها</span><input name="admin_pass2" type="password" dir="ltr" minlength="10" required autocomplete="new-password"></label>
      <button class="btn btn-primary w-full" type="submit">تثبيت</button>
    </form>
  <?php endif; ?>
</div>
</main></body></html>
