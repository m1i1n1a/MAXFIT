<?php
/* POST /api/order.php — create an order. All prices are recomputed server-side; client totals are ignored. */
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
require APP_DIR . '/orders.php';
api_boot();
require_method('POST');
same_origin_or_die();

$in = json_input();

if (setting('orders_open', '1') !== '1') json_out(['ok' => false, 'error' => (string)setting('closed_message', 'استقبال الطلبات متوقف مؤقتاً.')]);

/* ---- bot checks ---- */
// Honeypot: real users never see this field. Pretend success so bots don't adapt.
if (clean($in['website'] ?? '', 100) !== '') json_out(['ok' => true, 'code' => 'MF-' . date('ymd') . '-' . substr(strtoupper(bin2hex(random_bytes(3))), 0, 5), 'total' => 0]);
$age = form_token_age(clean($in['form_token'] ?? '', 80));
if ($age === null || $age > 86400) json_out(['ok' => false, 'error' => 'الصفحة قديمة. حدّث الصفحة وجرب تاني.', 'reload' => true]);
if ($age < 4) json_out(['ok' => false, 'error' => 'استنى ثانية وجرب تاني.']);

/* ---- rate limits ---- */
$ip = client_ip();
if (rate_count('order', 3600, $ip) >= 5 || rate_count('order', 86400, $ip) >= 15) {
    json_out(['ok' => false, 'error' => 'عدد طلبات كبير من نفس الجهاز. لو محتاج تطلب أكتر كلمنا مباشرة.'], 429);
}

/* ---- validate ---- */
$errors = [];
$name = preg_replace('/\s+/u', ' ', clean($in['name'] ?? '', 100));
if (mb_strlen($name) < 3 || !preg_match('/^[\p{L}\s.\'-]+$/u', $name)) $errors['name'] = 'اكتب اسمك بالكامل (حروف بس)';
$phone = normalize_phone(clean($in['phone'] ?? '', 30));
if (!valid_phone($phone)) $errors['phone'] = 'رقم موبايل مصري غير صحيح (01xxxxxxxxx)';
$phone2 = normalize_phone(clean($in['phone2'] ?? '', 30));
if ($phone2 !== '' && (!valid_phone($phone2) || $phone2 === $phone)) $errors['phone2'] = 'الرقم التاني غير صحيح أو نفس الرقم الأول';
$govId = (int)($in['governorate_id'] ?? 0);
$ship = resolve_shipping($govId);
if (!$ship) {
    $govActive = $govId && q('SELECT 1 FROM governorates WHERE id = ? AND active = 1', [$govId])->fetchColumn();
    if (!$govId) $errors['governorate'] = 'اختر المحافظة';
    elseif (!$govActive) $errors['governorate'] = 'التوصيل للمحافظة دي مش متاح دلوقتي. كلمنا وهنرتبلك.';
    else $errors['governorate'] = 'اختر المحافظة';
}
$address = preg_replace('/\s+/u', ' ', clean($in['address'] ?? '', 400));
if (mb_strlen($address) < 10) $errors['address'] = 'العنوان قصير — اكتب الحي والشارع ورقم العمارة';
$notes = clean($in['notes'] ?? '', 500);
$maxQty = max(1, (int)setting('max_qty', 10));
$qty = (int)($in['quantity'] ?? 1);
if ($qty < 1 || $qty > $maxQty) $errors['quantity'] = 'الكمية من 1 لـ ' . $maxQty;
$token = preg_replace('/[^a-f0-9]/', '', strtolower(clean($in['client_token'] ?? '', 64)));
if ($errors) json_out(['ok' => false, 'errors' => $errors]);

/* ---- idempotency: same submit retried (double click / flaky network) ---- */
if ($token !== '') {
    $prev = q('SELECT code, total FROM orders WHERE client_token = ?', [$token])->fetch();
    if ($prev) json_out(['ok' => true, 'code' => $prev['code'], 'total' => (int)$prev['total'], 'repeat' => true]);
}
/* Same phone ordered in the last 10 minutes: block duplicate without exposing the previous order code. */
$dupe = q("SELECT 1 FROM orders WHERE phone = ? AND created_at >= ? AND status <> 'cancelled' LIMIT 1",
          [$phone, date('Y-m-d H:i:s', time() - 600)])->fetchColumn();
if ($dupe) json_out(['ok' => false, 'error' => 'في طلب متسجل بالرقم ده من شوية. لو محتاج تعدّل أو تستفسر عنه كلمنا مباشرة أو استخدم صفحة تتبع الطلبات.']);
if (rate_count('order_phone:' . $phone, 86400, null) >= 5) json_out(['ok' => false, 'error' => 'الرقم ده عليه طلبات كتير النهاردة. كلمنا مباشرة.'], 429);

/* ---- price ---- */
[$gov, $shipFee] = $ship;
$price = pricing($qty, $shipFee);
$couponCode = clean($in['coupon'] ?? '', 30);
$coupon = null;
if ($couponCode !== '') {
    $r = check_coupon($couponCode, $qty, $price['subtotal']);
    if (!is_array($r)) json_out(['ok' => false, 'errors' => ['coupon' => $r === 'empty' ? 'اكتب الكود' : $r]]);
    [$coupon, $disc] = $r;
    $price = pricing($qty, $shipFee, $disc);
}

/* ---- save ---- */
$pdo = db();
$pdo->beginTransaction();
try {
    if ($coupon) {
        $st = q('UPDATE coupons SET used = used + 1 WHERE id = ? AND active = 1 AND (max_uses = 0 OR used < max_uses) AND (expires_at IS NULL OR expires_at > ?)', [$coupon['id'], now()]);
        if ($st->rowCount() !== 1) { $pdo->rollBack(); json_out(['ok' => false, 'errors' => ['coupon' => 'الكود ده خلص أو انتهت صلاحيته']]); }
    }
    $code = new_order_code();
    $ts = now();
    $o = [
        'code' => $code, 'client_token' => $token ?: null, 'status' => 'new',
        'name' => $name, 'phone' => $phone, 'phone2' => $phone2,
        'governorate' => $gov['name'], 'area' => '', 'address' => $address, 'notes' => $notes,
        'quantity' => $qty, 'unit_price' => $price['unit_price'], 'subtotal' => $price['subtotal'],
        'discount' => $price['discount'], 'coupon_code' => $coupon['code'] ?? '', 'shipping' => $price['shipping'],
        'total' => $price['total'], 'ip' => $ip,
        'user_agent' => clean($_SERVER['HTTP_USER_AGENT'] ?? '', 255),
        'created_at' => $ts, 'updated_at' => $ts,
    ];
    $cols = array_keys($o);
    q('INSERT INTO orders (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')', array_values($o));
    $id = (int)$pdo->lastInsertId();
    add_event($id, null, 'created', '', '', 'new');
    $pdo->commit();
} catch (Throwable $t) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $t;
}

rate_hit('order', $ip);
rate_hit('order_phone:' . $phone, $ip);
notify_new_order($o);

json_out(['ok' => true, 'code' => $code, 'total' => $price['total']]);
