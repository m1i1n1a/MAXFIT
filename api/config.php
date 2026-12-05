<?php
/* GET /api/config.php — public store config for the order form. */
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
require APP_DIR . '/orders.php';
api_boot();

$govs = array_map(function ($g) {
    return ['id' => $g['id'], 'name' => $g['name'], 'ship' => $g['ship'], 'note' => $g['note'],
            'areas' => array_map(fn($a) => ['id' => $a['id'], 'name' => $a['name'], 'ship' => $a['ship']], $g['areas'])];
}, shipping_table(true));

$hasCoupons = (bool)q("SELECT 1 FROM coupons WHERE active = 1 AND (expires_at IS NULL OR expires_at > ?) LIMIT 1", [now()])->fetchColumn();

json_out([
    'ok' => true,
    'price' => (int)setting('price', 1450),
    'max_qty' => max(1, (int)setting('max_qty', 10)),
    'orders_open' => setting('orders_open', '1') === '1',
    'closed_message' => (string)setting('closed_message', ''),
    'whatsapp' => preg_replace('/\D/', '', (string)setting('store_whatsapp', '')),
    'has_coupons' => $hasCoupons,
    'governorates' => $govs,
    'form_token' => form_token(),
]);
