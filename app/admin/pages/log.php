<?php
/* Activity log: logins, failed logins, edits, exports, deletes. Admin only. */
require_admin();
$labels = [
    'login' => 'دخول', 'logout' => 'خروج', 'login_failed' => 'محاولة دخول فاشلة', 'password_change' => 'غيّر كلمة المرور',
    'order_update' => 'تحديث طلب', 'order_edit' => 'تعديل بيانات طلب', 'order_delete' => 'حذف طلب', 'bulk_status' => 'تغيير حالة جماعي',
    'print_labels' => 'طباعة بوالص', 'export' => 'تصدير Excel', 'shipping_update' => 'تعديل أسعار الشحن', 'area_add' => 'إضافة منطقة',
    'area_delete' => 'حذف منطقة', 'gov_add' => 'إضافة محافظة', 'coupon_add' => 'إنشاء كوبون', 'coupon_toggle' => 'تشغيل/إيقاف كوبون',
    'coupon_delete' => 'حذف كوبون', 'user_add' => 'إضافة عضو', 'user_toggle' => 'تشغيل/إيقاف عضو', 'user_role' => 'تغيير صلاحية',
    'user_reset_password' => 'تغيير كلمة مرور عضو', 'settings_update' => 'تعديل الإعدادات', 'install' => 'تثبيت اللوحة',
];
$only = (string)($_GET['only'] ?? '');
$where = $only === 'security' ? " WHERE action IN ('login','login_failed','logout','password_change','user_add','user_toggle','user_role','user_reset_password','export','order_delete')" : '';
$perPage = 50;
$total = (int)q('SELECT COUNT(*) FROM activity_log' . $where)->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page = max(1, min($pages, (int)($_GET['page'] ?? 1)));
$rows = q('SELECT * FROM activity_log' . $where . ' ORDER BY id DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage))->fetchAll();
$fails = (int)q("SELECT COUNT(*) FROM activity_log WHERE action = 'login_failed' AND created_at >= ?", [date('Y-m-d H:i:s', time() - 86400)])->fetchColumn();
$names = user_names();
layout_start('سجل النشاط', 'log');
?>
<?php if ($fails >= 5): ?><div class="flash flash-warn">في <?= $fails ?> محاولة دخول فاشلة آخر 24 ساعة. لو مش انت أو حد من الفريق، غيّر كلمات المرور.</div><?php endif; ?>
<nav class="tabs">
  <a class="<?= $only === '' ? 'on' : '' ?>" href="<?= e(url(['p' => 'log'])) ?>">الكل</a>
  <a class="<?= $only === 'security' ? 'on' : '' ?>" href="<?= e(url(['p' => 'log', 'only' => 'security'])) ?>">الأمان بس</a>
</nav>
<div class="table-wrap card flush"><table class="tbl">
  <thead><tr><th>الوقت</th><th>المستخدم</th><th>الإجراء</th><th>تفاصيل</th><th>IP</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr class="<?= $r['action'] === 'login_failed' ? 'warn-row' : '' ?>">
      <td class="sub"><?= fmt_dt($r['created_at']) ?></td>
      <td><?= e($r['user_id'] ? ($names[(int)$r['user_id']] ?? '#' . $r['user_id']) : '—') ?></td>
      <td><?= e($labels[$r['action']] ?? $r['action']) ?></td>
      <td class="clip"><?= e($r['details']) ?></td>
      <td class="sub" dir="ltr"><?= e($r['ip']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?= pager($page, $pages, array_filter(['p' => 'log', 'only' => $only])) ?>
<?php layout_end();
