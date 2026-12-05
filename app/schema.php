<?php
/* MaxFit — database schema, seed data, installer. Works on MySQL (production) and SQLite (local testing). */
declare(strict_types=1);

function schema_sql(bool $mysql): array {
    $id  = $mysql ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $ref = $mysql ? 'INT UNSIGNED' : 'INTEGER';
    $tail = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $dt = $mysql ? 'DATETIME' : 'TEXT';
    return [
        "CREATE TABLE IF NOT EXISTS users (
            id $id,
            username VARCHAR(40) NOT NULL UNIQUE,
            name VARCHAR(80) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            role VARCHAR(10) NOT NULL DEFAULT 'staff',
            active TINYINT NOT NULL DEFAULT 1,
            last_login_at $dt NULL,
            created_at $dt NOT NULL
        )$tail",
        "CREATE TABLE IF NOT EXISTS governorates (
            id $id,
            name VARCHAR(60) NOT NULL UNIQUE,
            ship INT NOT NULL DEFAULT 0,
            note VARCHAR(200) NOT NULL DEFAULT '',
            active TINYINT NOT NULL DEFAULT 1,
            sort INT NOT NULL DEFAULT 0
        )$tail",
        "CREATE TABLE IF NOT EXISTS areas (
            id $id,
            governorate_id $ref NOT NULL,
            name VARCHAR(80) NOT NULL,
            ship INT NOT NULL DEFAULT 0,
            sort INT NOT NULL DEFAULT 0,
            FOREIGN KEY (governorate_id) REFERENCES governorates(id) ON DELETE CASCADE
        )$tail",
        "CREATE TABLE IF NOT EXISTS orders (
            id $id,
            code VARCHAR(20) NOT NULL UNIQUE,
            client_token VARCHAR(64) NULL UNIQUE,
            status VARCHAR(20) NOT NULL DEFAULT 'new',
            name VARCHAR(100) NOT NULL,
            phone VARCHAR(20) NOT NULL,
            phone2 VARCHAR(20) NOT NULL DEFAULT '',
            governorate VARCHAR(60) NOT NULL,
            area VARCHAR(80) NOT NULL DEFAULT '',
            address VARCHAR(400) NOT NULL,
            notes VARCHAR(500) NOT NULL DEFAULT '',
            quantity INT NOT NULL DEFAULT 1,
            unit_price INT NOT NULL,
            subtotal INT NOT NULL,
            discount INT NOT NULL DEFAULT 0,
            coupon_code VARCHAR(30) NOT NULL DEFAULT '',
            shipping INT NOT NULL DEFAULT 0,
            total INT NOT NULL,
            courier VARCHAR(60) NOT NULL DEFAULT '',
            tracking_no VARCHAR(60) NOT NULL DEFAULT '',
            ip VARCHAR(45) NOT NULL DEFAULT '',
            user_agent VARCHAR(255) NOT NULL DEFAULT '',
            created_at $dt NOT NULL,
            updated_at $dt NOT NULL
        )$tail",
        "CREATE INDEX idx_orders_status ON orders (status)",
        "CREATE INDEX idx_orders_phone ON orders (phone)",
        "CREATE INDEX idx_orders_created ON orders (created_at)",
        "CREATE TABLE IF NOT EXISTS order_events (
            id $id,
            order_id $ref NOT NULL,
            user_id $ref NULL,
            type VARCHAR(20) NOT NULL,
            from_status VARCHAR(20) NOT NULL DEFAULT '',
            to_status VARCHAR(20) NOT NULL DEFAULT '',
            note VARCHAR(1000) NOT NULL DEFAULT '',
            created_at $dt NOT NULL,
            FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
        )$tail",
        "CREATE INDEX idx_events_order ON order_events (order_id)",
        "CREATE TABLE IF NOT EXISTS coupons (
            id $id,
            code VARCHAR(30) NOT NULL UNIQUE,
            type VARCHAR(10) NOT NULL DEFAULT 'fixed',
            value INT NOT NULL,
            min_qty INT NOT NULL DEFAULT 1,
            max_uses INT NOT NULL DEFAULT 0,
            used INT NOT NULL DEFAULT 0,
            expires_at $dt NULL,
            active TINYINT NOT NULL DEFAULT 1,
            created_at $dt NOT NULL
        )$tail",
        "CREATE TABLE IF NOT EXISTS settings (
            k VARCHAR(50) NOT NULL PRIMARY KEY,
            v TEXT NOT NULL
        )$tail",
        "CREATE TABLE IF NOT EXISTS rate_hits (
            id $id,
            bucket VARCHAR(60) NOT NULL,
            ip VARCHAR(45) NOT NULL,
            created_at $dt NOT NULL
        )$tail",
        "CREATE INDEX idx_rate ON rate_hits (bucket, created_at)",
        "CREATE TABLE IF NOT EXISTS activity_log (
            id $id,
            user_id $ref NULL,
            action VARCHAR(40) NOT NULL,
            details VARCHAR(500) NOT NULL DEFAULT '',
            ip VARCHAR(45) NOT NULL DEFAULT '',
            created_at $dt NOT NULL
        )$tail",
        "CREATE INDEX idx_log_created ON activity_log (created_at)",
    ];
}

/* Shipping prices supplied by the owner. Areas override the governorate price. */
function seed_shipping(): array {
    return [
        ['القاهرة', 60, '', 1, []],
        ['الجيزة', 60, '', 1, [['مدينة الجيزة والأحياء', 60], ['المراكز والقرى', 75]]],
        ['الإسكندرية', 75, '', 1, []],
        ['القليوبية', 85, '', 1, [['الخانكة', 75], ['باقي مدن القليوبية', 85]]],
        ['الدقهلية', 85, '', 1, []],
        ['الشرقية', 85, '', 1, []],
        ['الغربية', 85, '', 1, []],
        ['المنوفية', 85, '', 1, []],
        ['دمياط', 85, '', 1, []],
        ['كفر الشيخ', 85, '', 1, []],
        ['البحيرة', 85, 'السعر لم يُحدَّد بعد — راجعه قبل التفعيل', 0, []],
        ['بورسعيد', 85, '', 1, []],
        ['الإسماعيلية', 85, '', 1, []],
        ['السويس', 85, '', 1, []],
        ['مطروح', 95, '', 1, []],
        ['الفيوم', 95, '', 1, []],
        ['بني سويف', 95, '', 1, []],
        ['المنيا', 95, '', 1, []],
        ['أسيوط', 95, '', 1, []],
        ['سوهاج', 95, '', 1, []],
        ['قنا', 105, '', 1, []],
        ['الأقصر', 105, '', 1, []],
        ['أسوان', 105, '', 1, []],
        ['البحر الأحمر', 145, 'الغردقة، رأس غارب، القصير، مرسى علم، سفاجا', 1, []],
        ['الوادي الجديد', 145, '', 1, []],
        ['جنوب سيناء', 190, 'شرم الشيخ، دهب، رأس سدر', 1, []],
        ['شمال سيناء', 190, 'العريش، الشيخ زويد', 1, []],
    ];
}

function default_settings(): array {
    return [
        'price' => '1450',
        'max_qty' => '10',
        'orders_open' => '1',
        'closed_message' => 'استقبال الطلبات متوقف مؤقتاً، ارجع لنا قريب.',
        'notify_email' => '',
        'store_phone' => '',
        'store_whatsapp' => '',
    ];
}

/**
 * Creates tables, seeds shipping/settings, creates the first admin.
 * Throws on failure. Safe to call once on an empty database.
 */
function install_run(PDO $pdo, bool $mysql, string $adminUser, string $adminName, string $adminPass): void {
    foreach (schema_sql($mysql) as $sql) {
        try { $pdo->exec($sql); }
        catch (PDOException $e) {
            // Index already exists on re-run: ignore; anything else is fatal.
            if (stripos($sql, 'CREATE INDEX') !== 0) throw $e;
        }
    }
    $ts = date('Y-m-d H:i:s');
    if ((int)$pdo->query('SELECT COUNT(*) FROM governorates')->fetchColumn() === 0) {
        $g = $pdo->prepare('INSERT INTO governorates (name, ship, note, active, sort) VALUES (?, ?, ?, ?, ?)');
        $a = $pdo->prepare('INSERT INTO areas (governorate_id, name, ship, sort) VALUES (?, ?, ?, ?)');
        foreach (seed_shipping() as $i => $row) {
            $g->execute([$row[0], $row[1], $row[2], $row[3], $i + 1]);
            $gid = (int)$pdo->lastInsertId();
            foreach ($row[4] as $j => $ar) $a->execute([$gid, $ar[0], $ar[1], $j + 1]);
        }
    }
    $s = $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?)');
    foreach (default_settings() as $k => $v) {
        $exists = $pdo->prepare('SELECT COUNT(*) FROM settings WHERE k = ?');
        $exists->execute([$k]);
        if (!(int)$exists->fetchColumn()) $s->execute([$k, $v]);
    }
    $u = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
    $u->execute([$adminUser]);
    if (!(int)$u->fetchColumn()) {
        $pdo->prepare('INSERT INTO users (username, name, password_hash, role, active, created_at) VALUES (?, ?, ?, ?, 1, ?)')
            ->execute([$adminUser, $adminName, password_hash($adminPass, PASSWORD_DEFAULT), 'admin', $ts]);
    }
}

function write_config(array $cfg): void {
    $cfg['app_key'] = $cfg['app_key'] ?? bin2hex(random_bytes(32));
    $php = "<?php\n/* Generated by the installer. Keep private. */\nreturn " . var_export($cfg, true) . ";\n";
    if (file_put_contents(CONFIG_FILE, $php, LOCK_EX) === false) throw new RuntimeException('config_write');
    @chmod(CONFIG_FILE, 0600);
}
