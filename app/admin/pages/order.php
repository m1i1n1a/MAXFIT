<?php
/* Single order: contact, status + courier, internal notes, edit details, timeline, customer history. */
require dirname(__DIR__) . '/orders_query.php';

$id = (int)($_GET['id'] ?? 0);
$o = q('SELECT * FROM orders WHERE id = ?', [$id])->fetch();
if (!$o) { flash('الطلب ده مش موجود.', 'bad'); redirect(url(['p' => 'orders'])); }
$self = url(['p' => 'order', 'id' => $id]);

if ($isPost) {
    $act = post('act', 20);
    if ($act === 'status') {
        $to = post('status', 20);
        $note = post('note', 1000);
        $courier = post('courier', 60);
        $track = post('tracking_no', 60);
        if ($courier !== $o['courier'] || $track !== $o['tracking_no']) {
            q('UPDATE orders SET courier = ?, tracking_no = ?, updated_at = ? WHERE id = ?', [$courier, $track, now(), $id]);
            add_event($id, uid(), 'shipping', 'شركة الشحن: ' . ($courier ?: '—') . ' · رقم التتبع: ' . ($track ?: '—'));
        }
        if (change_status($o, $to, $note)) flash('الحالة اتغيرت إلى «' . status_label($to) . '».');
        elseif ($note !== '') { add_event($id, uid(), 'note', $note); flash('الملاحظة اتسجلت.'); }
        else flash('اتحفظ.');
        log_action(uid(), 'order_update', $o['code']);
    } elseif ($act === 'note') {
        $note = post('note', 1000);
        if ($note !== '') { add_event($id, uid(), 'note', $note); flash('الملاحظة اتسجلت.'); }
    } elseif ($act === 'edit') {
        $f = [
            'name' => preg_replace('/\s+/u', ' ', post('name', 100)),
            'phone' => normalize_phone(post('phone', 30)),
            'phone2' => normalize_phone(post('phone2', 30)),
            'governorate' => post('governorate', 60),
            'area' => post('area', 80),
            'address' => post('address', 400),
            'notes' => post('notes', 500),
            'quantity' => max(1, min(99, (int)post('quantity', 3))),
            'shipping' => max(0, min(10000, (int)post('shipping', 6))),
            'discount' => max(0, min(1000000, (int)post('discount', 8))),
        ];
        $bad = [];
        if (mb_strlen($f['name']) < 3) $bad[] = 'الاسم';
        if (!valid_phone($f['phone'])) $bad[] = 'الموبايل';
        if ($f['phone2'] !== '' && !valid_phone($f['phone2'])) $bad[] = 'الموبايل التاني';
        if ($f['governorate'] === '') $bad[] = 'المحافظة';
        if (mb_strlen($f['address']) < 5) $bad[] = 'العنوان';
        if ($bad) { flash('راجع: ' . implode('، ', $bad), 'bad'); redirect($self . '#edit'); }
        $f['subtotal'] = (int)$o['unit_price'] * $f['quantity'];
        $f['discount'] = min($f['discount'], $f['subtotal']);
        $f['total'] = $f['subtotal'] - $f['discount'] + $f['shipping'];
        $changes = [];
        $labels = ['name' => 'الاسم', 'phone' => 'الموبايل', 'phone2' => 'موبايل 2', 'governorate' => 'المحافظة', 'area' => 'المنطقة',
                   'address' => 'العنوان', 'notes' => 'ملاحظات العميل', 'quantity' => 'الكمية', 'shipping' => 'الشحن', 'discount' => 'الخصم', 'total' => 'الإجمالي'];
        foreach ($labels as $k => $lbl) if ((string)$o[$k] !== (string)$f[$k]) $changes[] = $lbl . ': ' . $o[$k] . ' ← ' . $f[$k];
        if ($changes) {
            $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($f)));
            q("UPDATE orders SET $set, updated_at = ? WHERE id = ?", array_merge(array_values($f), [now(), $id]));
            add_event($id, uid(), 'edit', implode(' | ', $changes));
            log_action(uid(), 'order_edit', $o['code']);
            flash('بيانات الطلب اتعدلت.');
        } else flash('مفيش تغيير.', 'warn');
    } elseif ($act === 'delete' && is_admin()) {
        if (post('confirm', 40) !== $o['code']) { flash('اكتب رقم الطلب بالظبط عشان تأكد الحذف.', 'bad'); redirect($self . '#danger'); }
        q('DELETE FROM orders WHERE id = ?', [$id]);
        log_action(uid(), 'order_delete', $o['code'] . ' — ' . $o['name'] . ' — ' . $o['phone']);
        flash('الطلب ' . $o['code'] . ' اتحذف نهائياً.');
        redirect(url(['p' => 'orders']));
    }
    redirect($self);
}

$events = q('SELECT * FROM order_events WHERE order_id = ? ORDER BY id DESC', [$id])->fetchAll();
$history = $o['phone2'] !== ''
    ? q('SELECT id, code, status, total, created_at FROM orders WHERE (phone IN (?, ?) OR phone2 IN (?, ?)) AND id <> ? ORDER BY id DESC LIMIT 10',
        [$o['phone'], $o['phone2'], $o['phone'], $o['phone2'], $id])->fetchAll()
    : q('SELECT id, code, status, total, created_at FROM orders WHERE (phone = ? OR phone2 = ?) AND id <> ? ORDER BY id DESC LIMIT 10',
        [$o['phone'], $o['phone'], $id])->fetchAll();
$govNames = q('SELECT name FROM governorates ORDER BY sort, id')->fetchAll(PDO::FETCH_COLUMN);
$names = user_names();
$waText = 'أهلاً ' . explode(' ', $o['name'])[0] . '، معاك فريق MaxFit بخصوص طلبك رقم ' . $o['code'] . ' بإجمالي ' . number_format((int)$o['total']) . ' جنيه. ممكن نأكد العنوان: ' . $o['governorate'] . ($o['area'] ? ' — ' . $o['area'] : '') . ' — ' . $o['address'] . '؟';
$evLabels = ['created' => 'الطلب اتعمل من الموقع', 'status' => 'تغيير الحالة', 'note' => 'ملاحظة', 'edit' => 'تعديل البيانات', 'shipping' => 'بيانات الشحن'];

layout_start('طلب ' . $o['code'], 'orders');
?>
<div class="order-top">
  <a class="btn btn-ghost btn-sm" href="<?= e(url(['p' => 'orders'])) ?>">→ كل الطلبات</a>
  <div class="order-id"><b dir="ltr"><?= e($o['code']) ?></b> <?= status_badge($o['status']) ?> <span class="sub"><?= fmt_dt($o['created_at']) ?> · <?= e(ago($o['created_at'])) ?></span></div>
  <a class="btn btn-ghost btn-sm" href="<?= e(url(['p' => 'labels', 'ids' => $id])) ?>" target="_blank" rel="noopener">طباعة البوليصة</a>
</div>

<?php if ($history): ?>
  <div class="flash flash-warn">العميل ده عنده <?= count($history) ?> طلب تاني بنفس الرقم — راجع تحت قبل التأكيد عشان متشحنش مرتين.</div>
<?php endif; ?>

<div class="order-grid">
  <div class="col">
    <section class="card">
      <h2 class="card-title">العميل</h2>
      <div class="kv"><span>الاسم</span><b><?= e($o['name']) ?></b></div>
      <div class="kv"><span>الموبايل</span><b dir="ltr"><?= e($o['phone']) ?></b></div>
      <?php if ($o['phone2']): ?><div class="kv"><span>موبايل تاني</span><b dir="ltr"><?= e($o['phone2']) ?></b></div><?php endif; ?>
      <div class="contact-row">
        <a class="btn btn-primary btn-sm" href="tel:<?= e($o['phone']) ?>">☎ اتصال</a>
        <a class="btn btn-wa btn-sm" href="<?= e(wa_link($o['phone'], $waText)) ?>" target="_blank" rel="noopener">✆ واتساب برسالة تأكيد</a>
        <button class="btn btn-ghost btn-sm" type="button" data-copy="<?= e($o['phone']) ?>">نسخ الرقم</button>
        <?php if ($o['phone2']): ?><a class="btn btn-ghost btn-sm" href="tel:<?= e($o['phone2']) ?>">☎ الرقم التاني</a><?php endif; ?>
      </div>
    </section>

    <section class="card">
      <h2 class="card-title">العنوان</h2>
      <div class="kv"><span>المحافظة</span><b><?= e($o['governorate']) ?></b></div>
      <?php if ($o['area']): ?><div class="kv"><span>المنطقة</span><b><?= e($o['area']) ?></b></div><?php endif; ?>
      <p class="address"><?= e($o['address']) ?></p>
      <button class="btn btn-ghost btn-sm" type="button" data-copy="<?= e($o['name'] . "\n" . $o['phone'] . "\n" . $o['governorate'] . ($o['area'] ? ' — ' . $o['area'] : '') . "\n" . $o['address']) ?>">نسخ بيانات الشحن</button>
      <?php if ($o['notes']): ?><div class="note-box"><span>ملاحظة العميل</span><?= nl2br(e($o['notes'])) ?></div><?php endif; ?>
    </section>

    <section class="card">
      <h2 class="card-title">الحساب</h2>
      <div class="kv"><span>سعر القطعة</span><b><?= money($o['unit_price']) ?></b></div>
      <div class="kv"><span>الكمية</span><b><?= (int)$o['quantity'] ?></b></div>
      <div class="kv"><span>المجموع</span><b><?= money($o['subtotal']) ?></b></div>
      <?php if ((int)$o['discount']): ?><div class="kv"><span>خصم<?= $o['coupon_code'] ? ' (' . e($o['coupon_code']) . ')' : '' ?></span><b class="neg">− <?= money($o['discount']) ?></b></div><?php endif; ?>
      <div class="kv"><span>الشحن</span><b><?= money($o['shipping']) ?></b></div>
      <div class="kv total"><span>المطلوب تحصيله</span><b><?= money($o['total']) ?></b></div>
    </section>
  </div>

  <div class="col">
    <section class="card accent">
      <h2 class="card-title">الحالة والشحن</h2>
      <form method="post" action="<?= e($self) ?>" class="stack">
        <?= csrf_field() ?><input type="hidden" name="act" value="status">
        <div class="status-pick">
          <?php foreach (STATUSES as $k => $s): ?>
            <label class="pick <?= e($s['cls']) ?>"><input type="radio" name="status" value="<?= e($k) ?>"<?= checked($o['status'] === $k) ?>><span><?= e($s['label']) ?></span></label>
          <?php endforeach; ?>
        </div>
        <div class="row-2">
          <label class="field"><span>شركة الشحن</span><input name="courier" maxlength="60" value="<?= e($o['courier']) ?>" placeholder="مثال: بوسطة، أرامكس" list="couriers"></label>
          <label class="field"><span>رقم البوليصة / التتبع</span><input name="tracking_no" maxlength="60" value="<?= e($o['tracking_no']) ?>" dir="ltr"></label>
        </div>
        <datalist id="couriers"><option>بوسطة</option><option>أرامكس</option><option>J&T Express</option><option>مندوب خاص</option><option>البريد المصري</option></datalist>
        <label class="field"><span>ملاحظة (اختياري)</span><textarea name="note" rows="2" maxlength="1000" placeholder="مثال: العميل طلب التوصيل بعد الساعة 5"></textarea></label>
        <button class="btn btn-primary" type="submit">حفظ</button>
      </form>
    </section>

    <section class="card">
      <h2 class="card-title">السجل</h2>
      <form method="post" action="<?= e($self) ?>" class="note-form">
        <?= csrf_field() ?><input type="hidden" name="act" value="note">
        <input name="note" maxlength="1000" placeholder="اكتب ملاحظة داخلية…" required>
        <button class="btn btn-ghost btn-sm" type="submit">إضافة</button>
      </form>
      <ol class="timeline">
        <?php foreach ($events as $ev): ?>
          <li class="ev-<?= e($ev['type']) ?>">
            <div class="ev-head">
              <b><?= e($evLabels[$ev['type']] ?? $ev['type']) ?></b>
              <?php if ($ev['type'] === 'status'): ?><?= status_badge($ev['from_status']) ?> ← <?= status_badge($ev['to_status']) ?><?php endif; ?>
            </div>
            <?php if ($ev['note'] !== ''): ?><p><?= nl2br(e($ev['note'])) ?></p><?php endif; ?>
            <span class="sub"><?= e($ev['user_id'] ? ($names[(int)$ev['user_id']] ?? 'مستخدم محذوف') : 'العميل') ?> · <?= fmt_dt($ev['created_at']) ?></span>
          </li>
        <?php endforeach; ?>
      </ol>
    </section>

    <?php if ($history): ?>
    <section class="card">
      <h2 class="card-title">طلبات تانية لنفس العميل</h2>
      <ul class="plain">
        <?php foreach ($history as $h): ?>
          <li><a href="<?= e(url(['p' => 'order', 'id' => $h['id']])) ?>"><b dir="ltr"><?= e($h['code']) ?></b></a> <?= status_badge($h['status']) ?> <?= money($h['total']) ?> <span class="sub"><?= fmt_dt($h['created_at']) ?></span></li>
        <?php endforeach; ?>
      </ul>
    </section>
    <?php endif; ?>
  </div>
</div>

<details class="card" id="edit">
  <summary class="card-title">تعديل بيانات الطلب</summary>
  <form method="post" action="<?= e($self) ?>" class="edit-grid">
    <?= csrf_field() ?><input type="hidden" name="act" value="edit">
    <label class="field"><span>الاسم</span><input name="name" maxlength="100" required value="<?= e($o['name']) ?>"></label>
    <label class="field"><span>الموبايل</span><input name="phone" maxlength="20" required dir="ltr" value="<?= e($o['phone']) ?>"></label>
    <label class="field"><span>موبايل تاني</span><input name="phone2" maxlength="20" dir="ltr" value="<?= e($o['phone2']) ?>"></label>
    <label class="field"><span>المحافظة</span><select name="governorate" required>
      <?php foreach (array_unique(array_merge([$o['governorate']], $govNames)) as $g): ?><option<?= selected($g, $o['governorate']) ?>><?= e($g) ?></option><?php endforeach; ?>
    </select></label>
    <label class="field"><span>المنطقة</span><input name="area" maxlength="80" value="<?= e($o['area']) ?>"></label>
    <label class="field span-2"><span>العنوان</span><textarea name="address" rows="2" maxlength="400" required><?= e($o['address']) ?></textarea></label>
    <label class="field span-2"><span>ملاحظات العميل</span><textarea name="notes" rows="2" maxlength="500"><?= e($o['notes']) ?></textarea></label>
    <label class="field"><span>الكمية</span><input name="quantity" type="number" min="1" max="99" value="<?= (int)$o['quantity'] ?>"></label>
    <label class="field"><span>الشحن (ج.م)</span><input name="shipping" type="number" min="0" value="<?= (int)$o['shipping'] ?>"></label>
    <label class="field"><span>الخصم (ج.م)</span><input name="discount" type="number" min="0" value="<?= (int)$o['discount'] ?>"></label>
    <p class="muted small span-2">الإجمالي بيتحسب تلقائي: (سعر القطعة <?= money($o['unit_price']) ?> × الكمية) − الخصم + الشحن. كل تعديل بيتسجّل في السجل.</p>
    <div class="span-2"><button class="btn btn-primary" type="submit">حفظ التعديلات</button></div>
  </form>
</details>

<details class="card muted-card">
  <summary class="card-title">بيانات الجهاز</summary>
  <div class="kv"><span>IP</span><b dir="ltr"><?= e($o['ip']) ?></b></div>
  <div class="kv"><span>المتصفح</span><b dir="ltr" class="small"><?= e($o['user_agent']) ?></b></div>
  <div class="kv"><span>آخر تحديث</span><b><?= fmt_dt($o['updated_at']) ?></b></div>
</details>

<?php if (is_admin()): ?>
<details class="card danger-card" id="danger">
  <summary class="card-title">حذف الطلب</summary>
  <p class="muted">الحذف نهائي ومش بيترجع. لو الطلب اتلغى، الأفضل تغيّر حالته لـ «ملغي» بدل الحذف عشان يفضل في السجل.</p>
  <form method="post" action="<?= e($self) ?>" class="note-form">
    <?= csrf_field() ?><input type="hidden" name="act" value="delete">
    <input name="confirm" maxlength="40" placeholder="اكتب <?= e($o['code']) ?> للتأكيد" dir="ltr" autocomplete="off" required>
    <button class="btn btn-danger btn-sm" type="submit">حذف نهائي</button>
  </form>
</details>
<?php endif; ?>
<?php layout_end();
