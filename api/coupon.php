<?php
/* POST /api/coupon.php — preview a coupon discount. Throttled to stop code guessing. */
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
require APP_DIR . '/orders.php';
api_boot();
require_method('POST');
same_origin_or_die();

if (rate_count('coupon', 3600, client_ip()) >= 30) json_out(['ok' => false, 'error' => 'محاولات كتير. جرب بعد شوية.'], 429);
rate_hit('coupon');

$in = json_input();
$qty = max(1, min((int)setting('max_qty', 10), (int)($in['qty'] ?? 1)));
$sub = (int)setting('price', 1450) * $qty;
$r = check_coupon(clean($in['code'] ?? '', 30), $qty, $sub);
if (!is_array($r)) json_out(['ok' => false, 'error' => $r === 'empty' ? 'اكتب الكود' : $r]);
json_out(['ok' => true, 'code' => $r[0]['code'], 'discount' => $r[1],
          'label' => $r[0]['type'] === 'percent' ? ('خصم ' . (int)$r[0]['value'] . '%') : ('خصم ' . (int)$r[0]['value'] . ' ج.م')]);
