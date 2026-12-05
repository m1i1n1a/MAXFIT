<?php
/* MaxFit — order domain: statuses, shipping lookup, pricing, coupons, creation. */
declare(strict_types=1);

const STATUSES = [
    'new'       => ['label' => 'جديد',            'cls' => 'st-new'],
    'no_answer' => ['label' => 'لم يتم الرد',      'cls' => 'st-noanswer'],
    'confirmed' => ['label' => 'تم التأكيد',       'cls' => 'st-confirmed'],
    'shipped'   => ['label' => 'مع شركة الشحن',    'cls' => 'st-shipped'],
    'delivered' => ['label' => 'تم التسليم',       'cls' => 'st-delivered'],
    'returned'  => ['label' => 'مرتجع',            'cls' => 'st-returned'],
    'cancelled' => ['label' => 'ملغي',             'cls' => 'st-cancelled'],
];

/* What the customer sees on the tracking page. */
const PUBLIC_STATUS = [
    'new'       => 'طلبك وصلنا وهنكلمك قريب للتأكيد',
    'no_answer' => 'حاولنا نكلمك ومحدش رد — هنحاول تاني',
    'confirmed' => 'طلبك اتأكد وبيتجهز للشحن',
    'shipped'   => 'طلبك مع شركة الشحن وفي الطريق ليك',
    'delivered' => 'طلبك اتسلم — بالهنا والشفا',
    'returned'  => 'الطلب اترجع',
    'cancelled' => 'الطلب اتلغى',
];

function status_label(string $s): string { return STATUSES[$s]['label'] ?? $s; }

/* Arabic-Indic & Persian digits -> ASCII, keep digits only. */
function normalize_phone(string $p): string {
    $p = strtr($p, [
        '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
        '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
    ]);
    $p = preg_replace('/\D+/', '', $p) ?? '';
    if (str_starts_with($p, '0020')) $p = substr($p, 4);
    elseif (str_starts_with($p, '20') && strlen($p) === 12) $p = substr($p, 2);
    return $p;
}
function valid_phone(string $p): bool { return (bool)preg_match('/^01[0125][0-9]{8}$/', $p); }

/* Active governorates with their areas, for the order form. */
function shipping_table(bool $activeOnly = true): array {
    $govs = q('SELECT id, name, ship, note, active FROM governorates' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY sort, id')->fetchAll();
    $areas = [];
    foreach (q('SELECT id, governorate_id, name, ship FROM areas ORDER BY sort, id')->fetchAll() as $a) {
        $areas[(int)$a['governorate_id']][] = ['id' => (int)$a['id'], 'name' => $a['name'], 'ship' => (int)$a['ship']];
    }
    return array_map(function ($g) use ($areas) {
        return ['id' => (int)$g['id'], 'name' => $g['name'], 'ship' => (int)$g['ship'], 'note' => $g['note'],
                'active' => (int)$g['active'], 'areas' => $areas[(int)$g['id']] ?? []];
    }, $govs);
}

/** Returns [governorate row, shipping fee] or null when the governorate is invalid/inactive. */
function resolve_shipping(int $govId): ?array {
    foreach (shipping_table(true) as $g) {
        if ($g['id'] === $govId) return [$g, $g['ship']];
    }
    return null;
}

/** Validates a coupon for a quantity. Returns [coupon row, discount] or an error string. */
function check_coupon(string $code, int $qty, int $subtotal) {
    $code = mb_strtoupper(trim($code));
    if ($code === '') return 'empty';
    $c = q('SELECT * FROM coupons WHERE code = ?', [$code])->fetch();
    if (!$c || !(int)$c['active']) return 'الكود غير صحيح';
    if ($c['expires_at'] && strtotime($c['expires_at']) < time()) return 'الكود ده انتهت صلاحيته';
    if ((int)$c['max_uses'] > 0 && (int)$c['used'] >= (int)$c['max_uses']) return 'الكود ده خلص عدد استخداماته';
    if ($qty < (int)$c['min_qty']) return 'الكود ده محتاج ' . (int)$c['min_qty'] . ' قطع على الأقل';
    $disc = $c['type'] === 'percent' ? (int)floor($subtotal * min(100, (int)$c['value']) / 100) : (int)$c['value'];
    return [$c, max(0, min($disc, $subtotal))];
}

function pricing(int $qty, int $ship, int $discount = 0): array {
    $price = (int)setting('price', 1450);
    $sub = $price * $qty;
    return ['unit_price' => $price, 'subtotal' => $sub, 'discount' => $discount, 'shipping' => $ship,
            'total' => max(0, $sub - $discount) + $ship];
}

function new_order_code(): string {
    $alpha = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
    for ($try = 0; $try < 10; $try++) {
        $s = '';
        for ($i = 0; $i < 5; $i++) $s .= $alpha[random_int(0, strlen($alpha) - 1)];
        $code = 'MF-' . date('ymd') . '-' . $s;
        if (!q('SELECT 1 FROM orders WHERE code = ?', [$code])->fetchColumn()) return $code;
    }
    throw new RuntimeException('code_gen');
}

function add_event(int $orderId, ?int $userId, string $type, string $note = '', string $from = '', string $to = ''): void {
    q('INSERT INTO order_events (order_id, user_id, type, from_status, to_status, note, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
      [$orderId, $userId, $type, $from, $to, mb_substr($note, 0, 1000), now()]);
}

function log_action(?int $userId, string $action, string $details = ''): void {
    q('INSERT INTO activity_log (user_id, action, details, ip, created_at) VALUES (?, ?, ?, ?, ?)',
      [$userId, $action, mb_substr($details, 0, 500), client_ip(), now()]);
}

/** Best-effort email to the owner. Uses PHP mail(), which Hostinger supports. */
function notify_new_order(array $o): void {
    $to = trim((string)setting('notify_email', ''));
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) return;
    $host = preg_replace('/[^a-z0-9.\-]/i', '', (string)($_SERVER['HTTP_HOST'] ?? 'maxfit-eg.com'));
    $subject = '=?UTF-8?B?' . base64_encode('طلب جديد ' . $o['code'] . ' — ' . number_format($o['total']) . ' ج.م') . '?=';
    $area = trim((string)($o['area'] ?? ''));
    $lines = [
        'رقم الطلب: ' . $o['code'],
        'الاسم: ' . $o['name'],
        'الموبايل: ' . $o['phone'] . (!empty($o['phone2']) ? ' / ' . $o['phone2'] : ''),
        'العنوان: ' . $o['governorate'] . ($area !== '' ? ' — ' . $area : '') . ' — ' . $o['address'],
        'الكمية: ' . $o['quantity'],
        'الإجمالي: ' . number_format($o['total']) . ' ج.م (شامل شحن ' . $o['shipping'] . ')',
        !empty($o['coupon_code']) ? 'كوبون: ' . $o['coupon_code'] . ' (خصم ' . $o['discount'] . ')' : '',
        !empty($o['notes']) ? 'ملاحظات: ' . $o['notes'] : '',
    ];
    $body = implode("\r\n", array_filter($lines));
    $headers = "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nFrom: MaxFit <no-reply@$host>";
    @mail($to, $subject, $body, $headers);
}
