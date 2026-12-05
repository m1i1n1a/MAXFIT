<?php
/* POST /api/track.php — customer order tracking. Needs order code AND the phone used on the order. */
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
require APP_DIR . '/orders.php';
api_boot();
require_method('POST');
same_origin_or_die();

if (rate_count('track', 3600, client_ip()) >= 20) json_out(['ok' => false, 'error' => 'محاولات كتير. جرب بعد ساعة.'], 429);
rate_hit('track');

$in = json_input();
$code = mb_strtoupper(preg_replace('/\s+/', '', clean($in['code'] ?? '', 30)));
$phone = normalize_phone(clean($in['phone'] ?? '', 30));
if ($code === '' || !valid_phone($phone)) json_out(['ok' => false, 'error' => 'اكتب رقم الطلب ورقم الموبايل صح.']);

$o = q('SELECT * FROM orders WHERE code = ? AND phone = ?', [$code, $phone])->fetch();
if (!$o) json_out(['ok' => false, 'error' => 'مفيش طلب بالرقم ده والموبايل ده. اتأكد من البيانات.']);

$steps = [];
foreach (q("SELECT to_status, created_at FROM order_events WHERE order_id = ? AND type IN ('created','status') ORDER BY id", [$o['id']])->fetchAll() as $ev) {
    $s = $ev['to_status'] ?: 'new';
    $steps[] = ['status' => $s, 'label' => status_label($s), 'at' => substr($ev['created_at'], 0, 16)];
}

$first = explode(' ', trim($o['name']))[0];
json_out([
    'ok' => true,
    'code' => $o['code'],
    'first_name' => $first,
    'status' => $o['status'],
    'status_label' => status_label($o['status']),
    'message' => PUBLIC_STATUS[$o['status']] ?? '',
    'created_at' => substr($o['created_at'], 0, 16),
    'governorate' => $o['governorate'],
    'quantity' => (int)$o['quantity'],
    'total' => (int)$o['total'],
    'courier' => in_array($o['status'], ['shipped', 'delivered'], true) ? $o['courier'] : '',
    'tracking_no' => in_array($o['status'], ['shipped', 'delivered'], true) ? $o['tracking_no'] : '',
    'steps' => $steps,
]);
