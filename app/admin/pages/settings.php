<?php
/* Store settings. Admin only. */
require_admin();
$self = url(['p' => 'settings']);

if ($isPost) {
    $price = (int)post('price', 8);
    $maxQty = (int)post('max_qty', 3);
    $email = post('notify_email', 120);
    $err = null;
    if ($price < 1 || $price > 1000000) $err = 'السعر غير منطقي.';
    elseif ($maxQty < 1 || $maxQty > 99) $err = 'أقصى كمية من 1 لـ 99.';
    elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'الإيميل غير صحيح.';
    if ($err) { flash($err, 'bad'); redirect($self); }
    $old = (int)setting('price', 1450);
    set_setting('price', (string)$price);
    set_setting('max_qty', (string)$maxQty);
    set_setting('orders_open', empty($_POST['orders_open']) ? '0' : '1');
    set_setting('closed_message', post('closed_message', 200));
    set_setting('notify_email', $email);
    set_setting('store_phone', normalize_phone(post('store_phone', 30)));
    set_setting('store_whatsapp', normalize_phone(post('store_whatsapp', 30)));
    // Marketing pixels: raw code is stored as-is and printed into the page head. Only admins reach this page.
    foreach (['pixel_facebook' => 4000, 'pixel_tiktok' => 4000, 'pixel_snapchat' => 4000, 'pixel_google' => 4000, 'head_extra' => 8000] as $k => $max) {
        set_setting($k, clean($_POST[$k] ?? '', $max));
    }
    log_action(uid(), 'settings_update', $old !== $price ? "السعر $old → $price" : '');
    flash('الإعدادات اتحفظت.' . ($old !== $price ? ' السعر الجديد بيتطبق على الموقع والطلبات الجديدة فوراً.' : ''));
    redirect($self);
}

layout_start('الإعدادات', 'settings');
?>
<form method="post" action="<?= e($self) ?>" class="settings">
  <?= csrf_field() ?>
  <section class="card">
    <h2 class="card-title">استقبال الطلبات</h2>
    <label class="switch-row"><span><b>استقبال الطلبات شغال</b><small>لو قفلته، صفحة الطلب هتعرض الرسالة اللي تحت ومحدش هيقدر يطلب.</small></span>
      <span class="switch"><input type="checkbox" name="orders_open" value="1"<?= checked(setting('orders_open', '1') === '1') ?>><span></span></span></label>
    <label class="field"><span>رسالة وقت القفل</span><input name="closed_message" maxlength="200" value="<?= e(setting('closed_message', '')) ?>"></label>
  </section>
  <section class="card">
    <h2 class="card-title">السعر والكمية</h2>
    <div class="row-2">
      <label class="field"><span>سعر الجهاز (ج.م)</span><input name="price" type="number" min="1" required value="<?= (int)setting('price', 1450) ?>"></label>
      <label class="field"><span>أقصى كمية في الطلب الواحد</span><input name="max_qty" type="number" min="1" max="99" required value="<?= (int)setting('max_qty', 10) ?>"></label>
    </div>
    <p class="muted small">ده السعر اللي بيتحسب بيه الطلب فعلاً. الطلبات القديمة بتفضل بسعرها.</p>
  </section>
  <section class="card">
    <h2 class="card-title">التواصل والتنبيهات</h2>
    <label class="field"><span>إيميل استقبال تنبيه الطلبات الجديدة</span><input name="notify_email" type="email" maxlength="120" dir="ltr" value="<?= e(setting('notify_email', '')) ?>" placeholder="orders@maxfit-eg.com"><small class="sub">مع كل طلب جديد هيوصلك إيميل بتفاصيله. فاضي = مفيش تنبيه.</small></label>
    <div class="row-2">
      <label class="field"><span>رقم المتجر (بيظهر على البوليصة)</span><input name="store_phone" maxlength="20" dir="ltr" value="<?= e(setting('store_phone', '')) ?>"></label>
      <label class="field"><span>رقم واتساب المتجر</span><input name="store_whatsapp" maxlength="20" dir="ltr" value="<?= e(setting('store_whatsapp', '')) ?>"><small class="sub">بيظهر للعميل بعد الطلب كزرار «كلمنا على واتساب».</small></label>
    </div>
  </section>
  <section class="card">
    <h2 class="card-title">بكسل التتبع والإعلانات</h2>
    <p class="muted small">حِط كود البكسل بتاع كل منصة هنا وهيشتغل على صفحات الموقع كلها تلقائياً. الصق الكود الكامل زي ما المنصة تديهولك (بيبدأ بـ &lt;script&gt;). السيبيس فاير أو جوجل تاج مخصوص مش محتاجينهم غير لو عايز تحدث بتحويلات الشراء — ساعتها الصق الكود اللي بيحتوي على حدث Purchase بس.</p>
    <label class="field"><span>Facebook / Instagram Pixel</span><textarea name="pixel_facebook" rows="4" dir="ltr" placeholder="<script>... fbq('init','...') ...</script>"><?= e(setting('pixel_facebook', '')) ?></textarea></label>
    <label class="field"><span>TikTok Pixel</span><textarea name="pixel_tiktok" rows="4" dir="ltr" placeholder="<script>... ttq.load('...') ...</script>"><?= e(setting('pixel_tiktok', '')) ?></textarea></label>
    <label class="field"><span>Snapchat Pixel</span><textarea name="pixel_snapchat" rows="4" dir="ltr" placeholder="<script>... snaptr('init','...') ...</script>"><?= e(setting('pixel_snapchat', '')) ?></textarea></label>
    <label class="field"><span>Google (gtag.js / Google Ads)</span><textarea name="pixel_google" rows="4" dir="ltr" placeholder="<script async src="https://www.googletagmanager.com/gtag/js?id=G-...">...</script>"><?= e(setting('pixel_google', '')) ?></textarea></label>
    <label class="field"><span>أكواد إضافية في الـ head (أي حاجة تانية)</span><textarea name="head_extra" rows="3" dir="ltr" placeholder="Meta tags، Google Search Console، أكواد تحقق..."><?= e(setting('head_extra', '')) ?></textarea></label>
    <p class="muted small">الكود بيتحط في كل صفحات الموقع. لو حطيت كود غلط الصفحة ممكن تتلخبط — راجعه من المنصة قبل الحفظ.</p>
  </section>
  <div class="sticky-save"><button class="btn btn-primary" type="submit">حفظ الإعدادات</button></div>
</form>
<?php layout_end();
