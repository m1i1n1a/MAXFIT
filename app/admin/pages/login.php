<?php
layout_start('تسجيل الدخول', '', true);
?>
<div class="login-card card">
  <div class="login-logo"><img src="../assets/img/logo.png" alt="MaxFit"></div>
  <h1>لوحة تحكم MaxFit</h1>
  <p class="muted">سجّل دخولك عشان تتابع الطلبات.</p>
  <?php if ($err): ?><div class="flash flash-bad"><?= e($err) ?></div><?php endif; ?>
  <form method="post" action="<?= e(url(['p' => 'login'])) ?>" autocomplete="on">
    <?= csrf_field() ?>
    <label class="field"><span>اسم المستخدم</span>
      <input name="username" required maxlength="40" autocomplete="username" autocapitalize="none" spellcheck="false" value="<?= e($_POST['username'] ?? '') ?>" autofocus></label>
    <label class="field"><span>كلمة المرور</span>
      <input name="password" type="password" required maxlength="200" autocomplete="current-password"></label>
    <button class="btn btn-primary w-full" type="submit">دخول</button>
  </form>
</div>
<?php layout_end();
