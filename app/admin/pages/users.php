<?php
/* Team accounts. Admin only. Admins can do everything; staff handle orders only. */
require_admin();
$self = url(['p' => 'users']);
$me = uid();

if ($isPost) {
    $act = post('act', 20);
    if ($act === 'add') {
        $un = mb_strtolower(post('username', 40));
        $name = post('name', 80);
        $role = post('role', 10) === 'admin' ? 'admin' : 'staff';
        $pw = (string)($_POST['password'] ?? '');
        $err = null;
        if (!preg_match('/^[a-z0-9._-]{3,40}$/', $un)) $err = 'اسم المستخدم: حروف إنجليزي صغيرة وأرقام بس (3 حروف على الأقل).';
        elseif (mb_strlen($name) < 2) $err = 'اكتب الاسم.';
        elseif ($p = password_problem($pw, $un)) $err = $p;
        elseif (q('SELECT 1 FROM users WHERE username = ?', [$un])->fetchColumn()) $err = 'اسم المستخدم ده موجود.';
        if ($err) flash($err, 'bad');
        else {
            q('INSERT INTO users (username, name, password_hash, role, active, created_at) VALUES (?, ?, ?, ?, 1, ?)',
              [$un, $name, password_hash($pw, PASSWORD_DEFAULT), $role, now()]);
            log_action($me, 'user_add', $un . ' (' . $role . ')');
            flash('الحساب «' . $un . '» اتعمل. ابعتله رابط اللوحة واسم المستخدم وكلمة المرور.');
        }
    } else {
        $id = (int)post('id', 10);
        $u = q('SELECT * FROM users WHERE id = ?', [$id])->fetch();
        $admins = (int)q("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1")->fetchColumn();
        $lastAdmin = $u && $u['role'] === 'admin' && (int)$u['active'] === 1 && $admins <= 1;
        if (!$u) flash('الحساب مش موجود.', 'bad');
        elseif ($act === 'toggle') {
            if ($id === $me) flash('مينفعش توقف حسابك.', 'bad');
            elseif ($lastAdmin) flash('لازم يفضل مدير واحد شغال على الأقل.', 'bad');
            else { q('UPDATE users SET active = 1 - active WHERE id = ?', [$id]); log_action($me, 'user_toggle', $u['username']); flash('اتحدث.'); }
        } elseif ($act === 'role') {
            $role = post('role', 10) === 'admin' ? 'admin' : 'staff';
            if ($id === $me) flash('مينفعش تغيّر صلاحيتك بنفسك.', 'bad');
            elseif ($lastAdmin && $role !== 'admin') flash('لازم يفضل مدير واحد شغال على الأقل.', 'bad');
            else { q('UPDATE users SET role = ? WHERE id = ?', [$role, $id]); log_action($me, 'user_role', $u['username'] . ' → ' . $role); flash('الصلاحية اتغيرت.'); }
        } elseif ($act === 'reset') {
            $pw = (string)($_POST['password'] ?? '');
            if ($p = password_problem($pw, $u['username'])) flash($p, 'bad');
            else {
                q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $id]);
                log_action($me, 'user_reset_password', $u['username']);
                flash('كلمة مرور «' . $u['username'] . '» اتغيرت.');
            }
        }
    }
    redirect($self);
}

$rows = q('SELECT * FROM users ORDER BY role, id')->fetchAll();
layout_start('الفريق', 'users');
?>
<div class="grid-2">
  <section class="card">
    <h2 class="card-title">إضافة عضو</h2>
    <form method="post" action="<?= e($self) ?>" class="edit-grid" autocomplete="off">
      <?= csrf_field() ?><input type="hidden" name="act" value="add">
      <label class="field"><span>الاسم</span><input name="name" maxlength="80" required></label>
      <label class="field"><span>اسم المستخدم</span><input name="username" maxlength="40" required dir="ltr" pattern="[a-z0-9._\-]{3,40}" autocapitalize="none"></label>
      <label class="field"><span>كلمة المرور</span><input name="password" type="password" minlength="10" required autocomplete="new-password"></label>
      <label class="field"><span>الصلاحية</span><select name="role"><option value="staff">موظف</option><option value="admin">مدير</option></select></label>
      <div class="span-2"><button class="btn btn-primary" type="submit">إضافة</button></div>
    </form>
  </section>
  <section class="card">
    <h2 class="card-title">الصلاحيات</h2>
    <table class="perm">
      <tr><th></th><th>موظف</th><th>مدير</th></tr>
      <tr><td>يشوف الطلبات ويتصل ويغيّر الحالة</td><td>✓</td><td>✓</td></tr>
      <tr><td>يعدّل بيانات الطلب ويكتب ملاحظات</td><td>✓</td><td>✓</td></tr>
      <tr><td>يطبع بوالص الشحن</td><td>✓</td><td>✓</td></tr>
      <tr><td>يصدّر Excel بكل بيانات العملاء</td><td>—</td><td>✓</td></tr>
      <tr><td>يحذف طلبات</td><td>—</td><td>✓</td></tr>
      <tr><td>الشحن والكوبونات والسعر والإعدادات</td><td>—</td><td>✓</td></tr>
      <tr><td>يدير الفريق ويشوف سجل النشاط</td><td>—</td><td>✓</td></tr>
    </table>
    <p class="muted small">الحساب الموقوف بيخرج من اللوحة فوراً. كل إجراء بيتسجّل باسم اللي عمله.</p>
  </section>
</div>

<div class="table-wrap card flush"><table class="tbl">
  <thead><tr><th>الاسم</th><th>اسم المستخدم</th><th>الصلاحية</th><th>آخر دخول</th><th>الحالة</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $u): $isMe = (int)$u['id'] === $me; ?>
    <tr class="<?= (int)$u['active'] ? '' : 'off' ?>">
      <td><b><?= e($u['name']) ?></b><?= $isMe ? ' <span class="sub">(انت)</span>' : '' ?></td>
      <td dir="ltr"><?= e($u['username']) ?></td>
      <td>
        <?php if ($isMe): ?><?= $u['role'] === 'admin' ? 'مدير' : 'موظف' ?>
        <?php else: ?>
        <form method="post" action="<?= e($self) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="act" value="role"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
          <select name="role" data-autosubmit><option value="staff"<?= selected('staff', $u['role']) ?>>موظف</option><option value="admin"<?= selected('admin', $u['role']) ?>>مدير</option></select>
        </form>
        <?php endif; ?>
      </td>
      <td class="sub"><?= $u['last_login_at'] ? fmt_dt($u['last_login_at']) : 'لسه مدخلش' ?></td>
      <td><?= (int)$u['active'] ? '<span class="badge st-delivered">شغال</span>' : '<span class="badge st-cancelled">موقوف</span>' ?></td>
      <td class="acts">
        <?php if (!$isMe): ?>
        <form method="post" action="<?= e($self) ?>"><?= csrf_field() ?><input type="hidden" name="act" value="toggle"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>"><button class="btn btn-ghost btn-xs" type="submit"<?= (int)$u['active'] ? ' data-confirm="توقف حساب ' . e($u['username']) . '؟ هيخرج من اللوحة فوراً."' : '' ?>><?= (int)$u['active'] ? 'إيقاف' : 'تشغيل' ?></button></form>
        <button class="btn btn-ghost btn-xs" type="button" data-open="reset-<?= (int)$u['id'] ?>">كلمة مرور جديدة</button>
        <dialog id="reset-<?= (int)$u['id'] ?>" class="dlg">
          <form method="post" action="<?= e($self) ?>" class="stack" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="act" value="reset"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <h3>كلمة مرور جديدة لـ <?= e($u['username']) ?></h3>
            <label class="field"><span>كلمة المرور</span><input name="password" type="password" minlength="10" required autocomplete="new-password"></label>
            <div class="dlg-actions"><button class="btn btn-primary" type="submit">حفظ</button><button class="btn btn-ghost" type="button" data-close>إلغاء</button></div>
          </form>
        </dialog>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php layout_end();
