<?php
/* Shared filter -> SQL builder for the orders list and CSV export. */
declare(strict_types=1);

function order_filters(): array {
    $f = [
        'q' => clean($_GET['q'] ?? '', 60),
        'status' => array_key_exists((string)($_GET['status'] ?? ''), STATUSES) ? (string)$_GET['status'] : '',
        'gov' => clean($_GET['gov'] ?? '', 60),
        'from' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['from'] ?? '')) ? $_GET['from'] : '',
        'to' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_GET['to'] ?? '')) ? $_GET['to'] : '',
    ];
    return $f;
}

/** @return array{0:string,1:array} WHERE clause (with leading WHERE or empty) and params. */
function order_where(array $f, bool $withStatus = true): array {
    $w = []; $p = [];
    if ($f['q'] !== '') {
        $raw = $f['q'];
        $digits = normalize_phone($raw);
        $like = '%' . strtr($raw, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $parts = ["code LIKE ? ESCAPE '!'", "name LIKE ? ESCAPE '!'"];
        array_push($p, mb_strtoupper($like), $like);
        if (strlen($digits) >= 4) { $parts[] = 'phone LIKE ?'; $parts[] = 'phone2 LIKE ?'; array_push($p, "%$digits%", "%$digits%"); }
        $w[] = '(' . implode(' OR ', $parts) . ')';
    }
    if ($withStatus && $f['status'] !== '') { $w[] = 'status = ?'; $p[] = $f['status']; }
    if ($f['gov'] !== '') { $w[] = 'governorate = ?'; $p[] = $f['gov']; }
    if ($f['from'] !== '') { $w[] = 'created_at >= ?'; $p[] = $f['from'] . ' 00:00:00'; }
    if ($f['to'] !== '') { $w[] = 'created_at <= ?'; $p[] = $f['to'] . ' 23:59:59'; }
    return [$w ? ' WHERE ' . implode(' AND ', $w) : '', $p];
}

function change_status(array $o, string $to, string $note = ''): bool {
    if (!array_key_exists($to, STATUSES) || $o['status'] === $to) return false;
    q('UPDATE orders SET status = ?, updated_at = ? WHERE id = ?', [$to, now(), $o['id']]);
    add_event((int)$o['id'], uid(), 'status', $note, $o['status'], $to);
    return true;
}
