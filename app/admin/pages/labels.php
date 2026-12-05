<?php
/* Printable shipping labels (A6-ish, 2 per A4 row). Opens the print dialog automatically. */
$ids = array_slice(array_values(array_filter(array_map('intval', explode(',', (string)($_GET['ids'] ?? ''))))), 0, 200);
if (!$ids) { flash('مفيش طلبات متحددة للطباعة.', 'warn'); redirect(url(['p' => 'orders'])); }
$rows = q('SELECT * FROM orders WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id', $ids)->fetchAll();
log_action(uid(), 'print_labels', count($rows) . ' بوليصة');
$phone = (string)setting('store_phone', '');
?><!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="UTF-8"><meta name="robots" content="noindex">
<title>بوالص الشحن (<?= count($rows) ?>)</title>
<link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="panel.css?v=2"><script src="panel.js?v=2" defer></script></head>
<body class="labels-page" data-autoprint="1">
<div class="no-print labels-bar"><b><?= count($rows) ?> بوليصة</b><button class="btn btn-primary btn-sm" type="button" data-print>طباعة</button><a class="btn btn-ghost btn-sm" href="<?= e(url(['p' => 'orders'])) ?>">رجوع</a></div>
<div class="labels">
<?php foreach ($rows as $o): ?>
  <article class="label">
    <header><img src="../assets/img/logo.png" alt=""><div><b>MaxFit</b><?php if ($phone): ?><span dir="ltr"><?= e($phone) ?></span><?php endif; ?></div><span class="lcode" dir="ltr"><?= e($o['code']) ?></span></header>
    <div class="lrow big"><span>المرسل إليه</span><b><?= e($o['name']) ?></b></div>
    <div class="lrow"><span>الموبايل</span><b dir="ltr"><?= e($o['phone']) ?><?= $o['phone2'] ? ' / ' . e($o['phone2']) : '' ?></b></div>
    <div class="lrow"><span>المحافظة</span><b><?= e($o['governorate']) ?><?= $o['area'] ? ' — ' . e($o['area']) : '' ?></b></div>
    <div class="lrow addr"><span>العنوان</span><b><?= e($o['address']) ?></b></div>
    <?php if ($o['notes']): ?><div class="lrow"><span>ملاحظة</span><b><?= e($o['notes']) ?></b></div><?php endif; ?>
    <footer>
      <div><span>المحتوى</span><b>جهاز MaxFit × <?= (int)$o['quantity'] ?></b></div>
      <div class="cod"><span>تحصيل عند الاستلام</span><b><?= number_format((int)$o['total']) ?> ج.م</b></div>
    </footer>
  </article>
<?php endforeach; ?>
</div>
</body></html>
