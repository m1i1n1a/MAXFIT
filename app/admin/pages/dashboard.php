<?php
/* Dashboard: today, pipeline, revenue, 14-day chart, top governorates, latest orders. */
$today = date('Y-m-d');
$byStatus = [];
foreach (q('SELECT status, COUNT(*) c, COALESCE(SUM(total),0) t FROM orders GROUP BY status')->fetchAll() as $r) $byStatus[$r['status']] = $r;
$cnt = fn($s) => (int)($byStatus[$s]['c'] ?? 0);
$sum = fn($s) => (int)($byStatus[$s]['t'] ?? 0);
$all = array_sum(array_map(fn($r) => (int)$r['c'], $byStatus));

$todayRow = q('SELECT COUNT(*) c, COALESCE(SUM(total),0) t FROM orders WHERE created_at >= ?', [$today . ' 00:00:00'])->fetch();
$pending = $cnt('new') + $cnt('no_answer');
$pipeline = $sum('confirmed') + $sum('shipped');
$delivered = $sum('delivered');
$closed = $cnt('delivered') + $cnt('returned');
$deliveryRate = $closed ? round($cnt('delivered') * 100 / $closed) : null;

$from = date('Y-m-d', strtotime('-13 days'));
$days = [];
for ($i = 13; $i >= 0; $i--) $days[date('Y-m-d', strtotime("-$i days"))] = 0;
foreach (q("SELECT SUBSTR(created_at,1,10) d, COUNT(*) c FROM orders WHERE created_at >= ? AND status <> 'cancelled' GROUP BY SUBSTR(created_at,1,10)", [$from . ' 00:00:00'])->fetchAll() as $r) {
    if (isset($days[$r['d']])) $days[$r['d']] = (int)$r['c'];
}
$maxDay = max(1, max($days));
$topGov = q("SELECT governorate, COUNT(*) c FROM orders WHERE status <> 'cancelled' GROUP BY governorate ORDER BY c DESC LIMIT 6")->fetchAll();
$maxGov = max(1, (int)($topGov[0]['c'] ?? 1));
$latest = q('SELECT * FROM orders ORDER BY id DESC LIMIT 8')->fetchAll();

layout_start('الرئيسية', 'dashboard');
?>
<?php if (setting('orders_open', '1') !== '1'): ?>
  <div class="flash flash-warn">استقبال الطلبات متوقف دلوقتي من الإعدادات. العملاء مش هيقدروا يطلبوا.</div>
<?php endif; ?>
<div class="metrics">
  <a class="card metric" href="<?= e(url(['p' => 'orders', 'from' => $today])) ?>"><span>طلبات النهاردة</span><b><?= (int)$todayRow['c'] ?></b><small><?= money($todayRow['t']) ?></small></a>
  <a class="card metric hot" href="<?= e(url(['p' => 'orders', 'status' => 'new'])) ?>"><span>محتاجة تأكيد</span><b><?= $pending ?></b><small><?= $cnt('new') ?> جديد · <?= $cnt('no_answer') ?> لم يرد</small></a>
  <a class="card metric" href="<?= e(url(['p' => 'orders', 'status' => 'shipped'])) ?>"><span>في الطريق</span><b><?= $cnt('confirmed') + $cnt('shipped') ?></b><small><?= money($pipeline) ?> متوقع تحصيلها</small></a>
  <a class="card metric" href="<?= e(url(['p' => 'orders', 'status' => 'delivered'])) ?>"><span>مبيعات اتسلمت</span><b><?= money($delivered) ?></b><small><?= $cnt('delivered') ?> طلب<?= $deliveryRate !== null ? ' · نسبة التسليم ' . $deliveryRate . '%' : '' ?></small></a>
</div>

<div class="grid-2">
  <section class="card">
    <h2 class="card-title">الطلبات آخر 14 يوم</h2>
    <div class="chart" role="img" aria-label="عدد الطلبات يومياً">
      <?php foreach ($days as $d => $c): ?>
        <div class="bar-col" title="<?= e($d) ?>: <?= $c ?> طلب">
          <span class="bar-val"><?= $c ?: '' ?></span>
          <span class="bar" style="height:<?= max(2, (int)round($c * 100 / $maxDay)) ?>%"></span>
          <span class="bar-lbl"><?= e(substr($d, 8, 2)) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
  <section class="card">
    <h2 class="card-title">أكتر المحافظات طلباً</h2>
    <?php if (!$topGov): ?><p class="muted">لسه مفيش طلبات.</p><?php endif; ?>
    <ul class="hbars">
      <?php foreach ($topGov as $g): ?>
        <li><span><?= e($g['governorate']) ?></span><span class="hbar"><i style="width:<?= (int)round($g['c'] * 100 / $maxGov) ?>%"></i></span><b><?= (int)$g['c'] ?></b></li>
      <?php endforeach; ?>
    </ul>
    <div class="status-mini">
      <?php foreach (STATUSES as $k => $s): ?>
        <a href="<?= e(url(['p' => 'orders', 'status' => $k])) ?>"><?= status_badge($k) ?> <b><?= $cnt($k) ?></b></a>
      <?php endforeach; ?>
    </div>
  </section>
</div>

<section class="card">
  <div class="card-head"><h2 class="card-title">أحدث الطلبات</h2><a class="btn btn-ghost btn-sm" href="<?= e(url(['p' => 'orders'])) ?>">كل الطلبات (<?= $all ?>)</a></div>
  <?php if (!$latest): ?>
    <div class="empty-state"><p>لسه مفيش طلبات. أول ما عميل يطلب من الموقع هيظهر هنا.</p></div>
  <?php else: ?>
  <div class="table-wrap"><table class="tbl">
    <thead><tr><th>رقم الطلب</th><th>العميل</th><th>المحافظة</th><th>الإجمالي</th><th>الحالة</th><th>الوقت</th></tr></thead>
    <tbody>
    <?php foreach ($latest as $o): ?>
      <tr class="row-link" data-href="<?= e(url(['p' => 'order', 'id' => $o['id']])) ?>">
        <td><a href="<?= e(url(['p' => 'order', 'id' => $o['id']])) ?>"><b dir="ltr"><?= e($o['code']) ?></b></a></td>
        <td><?= e($o['name']) ?><div class="sub" dir="ltr"><?= e($o['phone']) ?></div></td>
        <td><?= e($o['governorate']) ?></td>
        <td><?= money($o['total']) ?></td>
        <td><?= status_badge($o['status']) ?></td>
        <td class="sub"><?= e(ago($o['created_at'])) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php layout_end();
