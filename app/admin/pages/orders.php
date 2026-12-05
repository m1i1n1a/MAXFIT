<?php
/* Orders list: search, filters, status tabs, pagination, bulk status change, print labels, export. */
require dirname(__DIR__) . '/orders_query.php';

if ($isPost) {
    $ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))));
    $back = (string)($_POST['back'] ?? url(['p' => 'orders']));
    if (!str_starts_with($back, 'index.php')) $back = url(['p' => 'orders']);
    $action = post('action', 30);
    if (!$ids) { flash('اختار طلب واحد على الأقل.', 'warn'); redirect($back); }
    if ($action === 'labels') redirect(url(['p' => 'labels', 'ids' => implode(',', $ids)]));
    if (str_starts_with($action, 'status:')) {
        $to = substr($action, 7);
        $n = 0;
        foreach ($ids as $id) {
            $o = q('SELECT id, status FROM orders WHERE id = ?', [$id])->fetch();
            if ($o && change_status($o, $to, 'تغيير جماعي')) $n++;
        }
        log_action(uid(), 'bulk_status', $n . ' طلب → ' . $to);
        flash("اتغيرت حالة $n طلب إلى «" . status_label($to) . '».');
    }
    redirect($back);
}

$f = order_filters();
[$where, $params] = order_where($f);
$perPage = 25;
$total = (int)q('SELECT COUNT(*) FROM orders' . $where, $params)->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page = max(1, min($pages, (int)($_GET['page'] ?? 1)));
$rows = q('SELECT * FROM orders' . $where . ' ORDER BY id DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage), $params)->fetchAll();

// Status tab counts respect the other filters.
[$w2, $p2] = order_where($f, false);
$tabCounts = [];
foreach (q('SELECT status, COUNT(*) c FROM orders' . $w2 . ' GROUP BY status', $p2)->fetchAll() as $r) $tabCounts[$r['status']] = (int)$r['c'];
$govs = q('SELECT DISTINCT governorate FROM orders ORDER BY governorate')->fetchAll(PDO::FETCH_COLUMN);

$keep = array_filter($f, fn($v) => $v !== '');
$self = url(array_merge(['p' => 'orders'], $keep, $page > 1 ? ['page' => $page] : []));

layout_start('الطلبات', 'orders');
?>
<nav class="tabs">
  <a class="<?= $f['status'] === '' ? 'on' : '' ?>" href="<?= e(url(array_merge(['p' => 'orders'], array_diff_key($keep, ['status' => 1])))) ?>">الكل <b><?= array_sum($tabCounts) ?></b></a>
  <?php foreach (STATUSES as $k => $s): ?>
    <a class="<?= $f['status'] === $k ? 'on' : '' ?>" href="<?= e(url(array_merge(['p' => 'orders'], $keep, ['status' => $k]))) ?>"><?= e($s['label']) ?> <b><?= $tabCounts[$k] ?? 0 ?></b></a>
  <?php endforeach; ?>
</nav>

<form class="card filters" method="get" action="index.php">
  <input type="hidden" name="p" value="orders">
  <?php if ($f['status']): ?><input type="hidden" name="status" value="<?= e($f['status']) ?>"><?php endif; ?>
  <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="ابحث برقم الطلب أو الاسم أو الموبايل">
  <select name="gov"><option value="">كل المحافظات</option>
    <?php foreach ($govs as $g): ?><option<?= selected($g, $f['gov']) ?>><?= e($g) ?></option><?php endforeach; ?>
  </select>
  <label class="inline">من <input type="date" name="from" value="<?= e($f['from']) ?>"></label>
  <label class="inline">إلى <input type="date" name="to" value="<?= e($f['to']) ?>"></label>
  <button class="btn btn-primary btn-sm" type="submit">بحث</button>
  <?php if ($keep): ?><a class="btn btn-ghost btn-sm" href="<?= e(url(['p' => 'orders'])) ?>">مسح الفلاتر</a><?php endif; ?>
  <?php if (is_admin()): ?><a class="btn btn-ghost btn-sm push" href="<?= e(url(array_merge(['p' => 'export'], $keep))) ?>">تصدير Excel (<?= $total ?>)</a><?php endif; ?>
</form>

<form method="post" action="<?= e(url(['p' => 'orders'])) ?>" id="bulkForm">
  <?= csrf_field() ?>
  <input type="hidden" name="back" value="<?= e($self) ?>">
  <div class="bulk-bar" id="bulkBar" hidden>
    <span><b id="bulkCount">0</b> طلب متحدد</span>
    <select name="action" required>
      <option value="">اختار إجراء…</option>
      <option value="labels">طباعة بوالص الشحن</option>
      <?php foreach (STATUSES as $k => $s): ?><option value="status:<?= e($k) ?>">تغيير الحالة إلى: <?= e($s['label']) ?></option><?php endforeach; ?>
    </select>
    <button class="btn btn-primary btn-sm" type="submit">تنفيذ</button>
  </div>

  <?php if (!$rows): ?>
    <div class="card empty-state"><p><?= $keep ? 'مفيش طلبات مطابقة للبحث ده.' : 'لسه مفيش طلبات.' ?></p></div>
  <?php else: ?>
  <div class="table-wrap card flush"><table class="tbl">
    <thead><tr>
      <th class="chk"><input type="checkbox" data-check-all aria-label="تحديد الكل"></th>
      <th>رقم الطلب</th><th>العميل</th><th>العنوان</th><th>الكمية</th><th>الإجمالي</th><th>الحالة</th><th>التاريخ</th><th></th>
    </tr></thead>
    <tbody>
    <?php foreach ($rows as $o): $link = url(['p' => 'order', 'id' => $o['id']]); ?>
      <tr>
        <td class="chk"><input type="checkbox" name="ids[]" value="<?= (int)$o['id'] ?>" data-check aria-label="تحديد <?= e($o['code']) ?>"></td>
        <td><a href="<?= e($link) ?>"><b dir="ltr"><?= e($o['code']) ?></b></a><?= $o['coupon_code'] ? '<div class="sub">كوبون ' . e($o['coupon_code']) . '</div>' : '' ?></td>
        <td><?= e($o['name']) ?><div class="sub" dir="ltr"><?= e($o['phone']) ?></div></td>
        <td><?= e($o['governorate']) ?><div class="sub clip"><?= e(($o['area'] ? $o['area'] . ' — ' : '') . $o['address']) ?></div></td>
        <td><?= (int)$o['quantity'] ?></td>
        <td><b><?= money($o['total']) ?></b></td>
        <td><?= status_badge($o['status']) ?></td>
        <td class="sub" title="<?= e($o['created_at']) ?>"><?= fmt_dt($o['created_at']) ?></td>
        <td class="acts">
          <a class="icon-btn" href="tel:<?= e($o['phone']) ?>" title="اتصال">☎</a>
          <a class="icon-btn wa" href="<?= e(wa_link($o['phone'])) ?>" target="_blank" rel="noopener" title="واتساب">✆</a>
          <a class="btn btn-ghost btn-xs" href="<?= e($link) ?>">فتح</a>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</form>
<?= pager($page, $pages, array_merge(['p' => 'orders'], $keep)) ?>
<p class="muted small">عرض <?= count($rows) ?> من <?= $total ?> طلب.</p>
<?php layout_end();
