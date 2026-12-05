<?php
/* Discount coupons. Admin only. */
require_admin();
$self = url(['p' => 'coupons']);

if ($isPost) {
    $act = post('act', 20);
    if ($act === 'add') {
        $code = mb_strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', post('code', 30)));
        $type = post('type', 10) === 'percent' ? 'percent' : 'fixed';
        $value = (int)post('value', 8);
        $exp = post('expires_at', 10);
        $err = null;
        if (strlen($code) < 3) $err = 'الكود لازم يكون 3 حروف أو أرقام إنجليزي على الأقل.';
        elseif ($value < 1 || ($type === 'percent' && $value > 90)) $err = 'قيمة الخصم غير منطقية.';
        elseif (q('SELECT 1 FROM coupons WHERE code = ?', [$code])->fetchColumn()) $err = 'الكود ده موجود قبل كده.';
        elseif ($exp !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $exp)) $err = 'تاريخ الانتهاء غلط.';
        if ($err) flash($err, 'bad');
        else {
            q('INSERT INTO coupons (code, type, value, min_qty, max_uses, used, expires_at, active, created_at) VALUES (?, ?, ?, ?, ?, 0, ?, 1, ?)',
              [$code, $type, $value, max(1, (int)post('min_qty', 3)), max(0, (int)post('max_uses', 8)), $exp !== '' ? $exp . ' 23:59:59' : null, now()]);
            log_action(uid(), 'coupon_add', $code);
            flash('الكوبون ' . $code . ' اتعمل. خانة الكوبون هتظهر في صفحة الطلب.');
        }
    } elseif ($act === 'toggle') {
        q('UPDATE coupons SET active = 1 - active WHERE id = ?', [(int)post('id', 10)]);
        log_action(uid(), 'coupon_toggle', post('id', 10));
    } elseif ($act === 'delete') {
        q('DELETE FROM coupons WHERE id = ?', [(int)post('id', 10)]);
        log_action(uid(), 'coupon_delete', post('id', 10));
        flash('الكوبون اتحذف.');
    }
    redirect($self);
}

$rows = q('SELECT * FROM coupons ORDER BY id DESC')->fetchAll();
layout_start('كوبونات الخصم', 'coupons');
?>
<div class="grid-2">
  <section class="card">
    <h2 class="card-title">كوبون جديد</h2>
    <form method="post" action="<?= e($self) ?>" class="edit-grid">
      <?= csrf_field() ?><input type="hidden" name="act" value="add">
      <label class="field"><span>الكود</span><input name="code" maxlength="30" required dir="ltr" placeholder="RAMADAN" pattern="[A-Za-z0-9_\-]{3,30}"></label>
      <label class="field"><span>النوع</span><select name="type"><option value="fixed">مبلغ ثابت (ج.م)</option><option value="percent">نسبة %</option></select></label>
      <label class="field"><span>القيمة</span><input name="value" type="number" min="1" required></label>
      <label class="field"><span>أقل كمية</span><input name="min_qty" type="number" min="1" value="1"></label>
      <label class="field"><span>أقصى عدد استخدامات</span><input name="max_uses" type="number" min="0" value="0"><small class="sub">0 = مفتوح</small></label>
      <label class="field"><span>ينتهي يوم</span><input name="expires_at" type="date"><small class="sub">فاضي = مفيش انتهاء</small></label>
      <div class="span-2"><button class="btn btn-primary" type="submit">إنشاء الكوبون</button></div>
    </form>
  </section>
  <section class="card">
    <h2 class="card-title">إزاي بيشتغل</h2>
    <ul class="plain muted">
      <li>خانة «كود الخصم» بتظهر في صفحة الطلب بس لما يكون في كوبون شغال.</li>
      <li>الخصم بيتحسب على سعر الجهاز بس، مش على الشحن.</li>
      <li>السيرفر بيحسب الخصم بنفسه، ومحدش يقدر يغيّره من المتصفح.</li>
      <li>تخمين الأكواد متقفل: 30 محاولة في الساعة لكل جهاز.</li>
    </ul>
  </section>
</div>

<?php if ($rows): ?>
<div class="table-wrap card flush"><table class="tbl">
  <thead><tr><th>الكود</th><th>الخصم</th><th>أقل كمية</th><th>الاستخدام</th><th>ينتهي</th><th>الحالة</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $c):
    $expired = $c['expires_at'] && strtotime($c['expires_at']) < time();
    $full = (int)$c['max_uses'] > 0 && (int)$c['used'] >= (int)$c['max_uses']; ?>
    <tr class="<?= (int)$c['active'] && !$expired && !$full ? '' : 'off' ?>">
      <td><b dir="ltr"><?= e($c['code']) ?></b></td>
      <td><?= $c['type'] === 'percent' ? (int)$c['value'] . '%' : money($c['value']) ?></td>
      <td><?= (int)$c['min_qty'] ?></td>
      <td><?= (int)$c['used'] ?><?= (int)$c['max_uses'] ? ' / ' . (int)$c['max_uses'] : '' ?></td>
      <td><?= $c['expires_at'] ? e(substr($c['expires_at'], 0, 10)) : '—' ?></td>
      <td><?= $expired ? '<span class="badge st-cancelled">منتهي</span>' : ($full ? '<span class="badge st-returned">خلص</span>' : ((int)$c['active'] ? '<span class="badge st-delivered">شغال</span>' : '<span class="badge st-noanswer">موقوف</span>')) ?></td>
      <td class="acts">
        <form method="post" action="<?= e($self) ?>"><?= csrf_field() ?><input type="hidden" name="act" value="toggle"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn btn-ghost btn-xs" type="submit"><?= (int)$c['active'] ? 'إيقاف' : 'تشغيل' ?></button></form>
        <form method="post" action="<?= e($self) ?>"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn btn-ghost btn-xs danger" type="submit" data-confirm="تحذف الكوبون <?= e($c['code']) ?>؟">حذف</button></form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
<?php layout_end();
