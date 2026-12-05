<?php
/* Shipping prices per governorate, with optional areas as internal reference notes. Admin only. */
require_admin();
$self = url(['p' => 'shipping']);

if ($isPost) {
    $act = post('act', 20);
    $fee = fn($k) => max(0, min(10000, (int)post($k, 6)));
    if ($act === 'save_all') {
        $n = 0;
        foreach ((array)($_POST['g'] ?? []) as $gid => $row) {
            if (!is_array($row)) continue;
            q('UPDATE governorates SET ship = ?, note = ?, active = ? WHERE id = ?',
              [max(0, min(10000, (int)($row['ship'] ?? 0))), clean($row['note'] ?? '', 200), empty($row['active']) ? 0 : 1, (int)$gid]);
            $n++;
        }
        foreach ((array)($_POST['a'] ?? []) as $aid => $row) {
            if (!is_array($row)) continue;
            $nm = clean($row['name'] ?? '', 80);
            if ($nm !== '') q('UPDATE areas SET name = ?, ship = ? WHERE id = ?', [$nm, max(0, min(10000, (int)($row['ship'] ?? 0))), (int)$aid]);
        }
        log_action(uid(), 'shipping_update', $n . ' محافظة');
        flash('أسعار الشحن اتحفظت. الموقع بيستخدمها فوراً.');
    } elseif ($act === 'add_area') {
        $gid = (int)post('gid', 10);
        $nm = post('name', 80);
        if ($nm !== '' && q('SELECT 1 FROM governorates WHERE id = ?', [$gid])->fetchColumn()) {
            $sort = (int)q('SELECT COALESCE(MAX(sort),0)+1 FROM areas WHERE governorate_id = ?', [$gid])->fetchColumn();
            q('INSERT INTO areas (governorate_id, name, ship, sort) VALUES (?, ?, ?, ?)', [$gid, $nm, $fee('ship'), $sort]);
            log_action(uid(), 'area_add', $nm);
            flash('المنطقة «' . $nm . '» اتضافت كمرجع داخلي.');
        }
    } elseif ($act === 'del_area') {
        $aid = (int)post('aid', 10);
        q('DELETE FROM areas WHERE id = ?', [$aid]);
        log_action(uid(), 'area_delete', (string)$aid);
        flash('المنطقة اتشالت.');
    } elseif ($act === 'add_gov') {
        $nm = post('name', 60);
        if ($nm !== '' && !q('SELECT 1 FROM governorates WHERE name = ?', [$nm])->fetchColumn()) {
            $sort = (int)q('SELECT COALESCE(MAX(sort),0)+1 FROM governorates')->fetchColumn();
            q('INSERT INTO governorates (name, ship, note, active, sort) VALUES (?, ?, ?, 1, ?)', [$nm, $fee('ship'), '', $sort]);
            log_action(uid(), 'gov_add', $nm);
            flash('المحافظة اتضافت.');
        } else flash('الاسم فاضي أو موجود قبل كده.', 'bad');
    }
    redirect($self);
}

$govs = shipping_table(false);
$inactive = array_filter($govs, fn($g) => !$g['active']);
layout_start('أسعار الشحن', 'shipping');
?>
<p class="muted">السعر هنا هو اللي العميل بيشوفه ويدفعه، والعميل بيختار المحافظة بس. أسعار المناطق بتتعدّل هنا كمرجع داخلي، ومش بتظهر للعميل في الفورم.</p>
<?php if ($inactive): ?>
  <div class="flash flash-warn">في <?= count($inactive) ?> محافظة مقفولة دلوقتي ومش ظاهرة للعملاء: <?= e(implode('، ', array_column($inactive, 'name'))) ?>.</div>
<?php endif; ?>

<form method="post" action="<?= e($self) ?>">
  <?= csrf_field() ?><input type="hidden" name="act" value="save_all">
  <div class="table-wrap card flush"><table class="tbl ship-tbl">
    <thead><tr><th>المحافظة</th><th>سعر الشحن</th><th>ملاحظة تظهر للعميل</th><th>متاحة</th><th>المناطق (مرجع)</th></tr></thead>
    <tbody>
    <?php foreach ($govs as $g): $k = 'g[' . $g['id'] . ']'; ?>
      <tr class="<?= $g['active'] ? '' : 'off' ?>">
        <td><b><?= e($g['name']) ?></b></td>
        <td><label class="money-in"><input type="number" min="0" max="10000" name="<?= $k ?>[ship]" value="<?= (int)$g['ship'] ?>"><span>ج.م</span></label></td>
        <td><input name="<?= $k ?>[note]" maxlength="200" value="<?= e($g['note']) ?>" placeholder="—"></td>
        <td><label class="switch"><input type="checkbox" name="<?= $k ?>[active]" value="1"<?= checked($g['active']) ?>><span></span></label></td>
        <td>
          <?php if (!$g['areas']): ?><span class="sub">—</span><?php endif; ?>
          <?php foreach ($g['areas'] as $a): ?>
            <div class="area-row">
              <input name="a[<?= $a['id'] ?>][name]" maxlength="80" value="<?= e($a['name']) ?>">
              <label class="money-in"><input type="number" min="0" max="10000" name="a[<?= $a['id'] ?>][ship]" value="<?= $a['ship'] ?>"><span>ج.م</span></label>
              <button class="icon-btn danger" type="submit" form="del-area-<?= $a['id'] ?>" title="شيل المنطقة" data-confirm="تشيل منطقة «<?= e($a['name']) ?>»؟">✕</button>
            </div>
          <?php endforeach; ?>
          <button class="link-btn" type="button" data-open="add-area-<?= $g['id'] ?>">+ منطقة</button>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <div class="sticky-save"><button class="btn btn-primary" type="submit">حفظ كل الأسعار</button></div>
</form>

<?php foreach ($govs as $g): ?>
  <?php foreach ($g['areas'] as $a): ?>
    <form id="del-area-<?= $a['id'] ?>" method="post" action="<?= e($self) ?>" hidden><?= csrf_field() ?><input type="hidden" name="act" value="del_area"><input type="hidden" name="aid" value="<?= $a['id'] ?>"></form>
  <?php endforeach; ?>
  <dialog id="add-area-<?= $g['id'] ?>" class="dlg">
    <form method="post" action="<?= e($self) ?>" class="stack">
      <?= csrf_field() ?><input type="hidden" name="act" value="add_area"><input type="hidden" name="gid" value="<?= $g['id'] ?>">
      <h3>منطقة مرجعية في <?= e($g['name']) ?></h3>
      <p class="muted small">المنطقة دي مرجع داخلي للفريق بس (العميل بيختار المحافظة من الفورم).</p>
      <label class="field"><span>اسم المنطقة</span><input name="name" maxlength="80" required></label>
      <label class="field"><span>سعر الشحن المرجعي</span><input name="ship" type="number" min="0" max="10000" value="<?= (int)$g['ship'] ?>" required></label>
      <div class="dlg-actions"><button class="btn btn-primary" type="submit">إضافة</button><button class="btn btn-ghost" type="button" data-close>إلغاء</button></div>
    </form>
  </dialog>
<?php endforeach; ?>

<details class="card">
  <summary class="card-title">إضافة محافظة</summary>
  <form method="post" action="<?= e($self) ?>" class="note-form">
    <?= csrf_field() ?><input type="hidden" name="act" value="add_gov">
    <input name="name" maxlength="60" placeholder="اسم المحافظة" required>
    <input name="ship" type="number" min="0" max="10000" placeholder="السعر" required>
    <button class="btn btn-ghost btn-sm" type="submit">إضافة</button>
  </form>
</details>
<?php layout_end();
