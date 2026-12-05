<?php
/* CSV export (opens in Excel with Arabic intact). Admin only — contains customer personal data. */
require dirname(__DIR__) . '/orders_query.php';
require_admin();

$f = order_filters();
[$where, $params] = order_where($f);
$st = q('SELECT * FROM orders' . $where . ' ORDER BY id DESC', $params);

/* Neutralise spreadsheet formulas, including cells with leading whitespace/control bytes. */
function csv_cell($v): string {
    $v = (string)$v;
    if ($v !== '' && preg_match('/^(?:[\x00-\x20\x7F]|\xEF\xBB\xBF|\xC2\xA0|\xE2\x80[\x80-\x8A]|\xE2\x80\xAF|\xE2\x81\x9F|\xE3\x80\x80)*[=+\-@]/', $v)) {
        $v = "'" . $v;
    }
    return '"' . str_replace('"', '""', $v) . '"';
}

$name = 'maxfit-orders-' . date('Y-m-d-His') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $name . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, private');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");
$head = ['رقم الطلب', 'الحالة', 'الاسم', 'الموبايل', 'موبايل 2', 'المحافظة', 'المنطقة', 'العنوان', 'ملاحظات', 'الكمية',
         'سعر القطعة', 'الخصم', 'الكوبون', 'الشحن', 'الإجمالي', 'شركة الشحن', 'رقم التتبع', 'تاريخ الطلب'];
fwrite($out, implode(',', array_map('csv_cell', $head)) . "\r\n");
$n = 0;
while ($o = $st->fetch()) {
    // These are ASCII digits validated when the order is stored; the fixed formula preserves leading zeroes in Excel.
    $ph = fn($p) => preg_match('/^[0-9]+$/', (string)$p) ? '"=""' . $p . '"""' : csv_cell($p);
    $cells = array_map('csv_cell', [$o['code'], status_label($o['status']), $o['name']]);
    $cells[] = $ph($o['phone']);
    $cells[] = $ph($o['phone2']);
    foreach ([$o['governorate'], $o['area'], $o['address'], $o['notes'], $o['quantity'], $o['unit_price'], $o['discount'],
              $o['coupon_code'], $o['shipping'], $o['total'], $o['courier'], $o['tracking_no'], $o['created_at']] as $v) $cells[] = csv_cell($v);
    fwrite($out, implode(',', $cells) . "\r\n");
    $n++;
}
fclose($out);
log_action(uid(), 'export', $n . ' طلب');
exit;
