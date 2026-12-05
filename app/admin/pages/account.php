<?php
/* Change own password. */
$self = url(['p' => 'account']);
$u = current_user();
if ($isPost) {
    $row = q('SELECT password_hash FROM users WHERE id = ?', [$u['id']])->fetch();
    $cur = (string)($_POST['current'] ?? '');
    $new = (string)($_POST['new'] ?? '');
    $rep = (string)($_POST['repeat'] ?? '');
    if (!password_verify($cur, $row['password_hash'])) flash('كلمة المرور الحالية غلط.', 'bad');
    elseif ($new !== $rep) flash('كلمة المرور الجديدة مش متطابقة.', 'bad');
    elseif ($p = password_problem($new, $u['username'])) flash($p, 'bad');
    else {
        $newHash = password_hash($new, PASSWORD_DEFAULT);
        q('UPDATE users SET password_hash = ? WHERE id = ?', [$newHash, $u['id']]);
        $_SESSION['pw'] = hash('sha256', $newHash);
        session_regenerate_id(true);
        log_action((int)$u['id'], 'password_change');
        flash('كلمة المرور اتغيرت.');
    }
    redirect($self);
}
layout_start('تغيير كلمة المرور', 'account');
?>
<section class="card narrow">
  <form method="post" action="<?= e($self) ?>" class="stack">
    <?= csrf_field() ?>
    <input type="text" name="username" value="<?= e($u['username']) ?>" autocomplete="username" hidden>
    <label class="field"><span>كلمة المرور الحالية</span><input name="current" type="password" required autocomplete="current-password"></label>
    <label class="field"><span>كلمة المرور الجديدة</span><input name="new" type="password" minlength="10" required autocomplete="new-password"><small class="sub">10 حروف على الأقل، فيها حروف وأرقام.</small></label>
    <label class="field"><span>كررها</span><input name="repeat" type="password" minlength="10" required autocomplete="new-password"></label>
    <button class="btn btn-primary" type="submit">تغيير</button>
  </form>
</section>
<?php layout_end();
