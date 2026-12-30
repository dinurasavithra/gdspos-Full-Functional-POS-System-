<?php
// OmniPOS Helper Functions

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function get_setting(string $key, $default = '')
{
    global $SETTINGS;
    return $SETTINGS[$key] ?? $default;
}

function load_all_settings(): array
{
    try {
        $stmt = db()->query("SELECT setting_key, setting_value FROM settings");
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[$row['setting_key']] = $row['setting_value'];
        }
        return $out;
    } catch (Throwable $e) {
        return [];
    }
}

function save_setting(string $key, ?string $value): void
{
    $stmt = db()->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    $stmt->execute([$key, $value]);
    global $SETTINGS;
    $SETTINGS[$key] = $value;
}

function money($amount, bool $withSymbol = true): string
{
    $num = number_format((float)$amount, 2, '.', ',');
    if (!$withSymbol) {
        return $num;
    }
    $sym = get_setting('currency_symbol', 'Rs.');
    return $sym . ' ' . $num;
}

function qty_fmt($qty): string
{
    $f = (float)$qty;
    if (floor($f) == $f) {
        return number_format($f, 0);
    }
    return rtrim(rtrim(number_format($f, 3, '.', ''), '0'), '.');
}

function generate_code(string $prefix, string $table, string $column): string
{
    $date = date('ymd');
    $like = $prefix . '-' . $date . '-%';
    $stmt = db()->prepare("SELECT COUNT(*) FROM `$table` WHERE `$column` LIKE ?");
    $stmt->execute([$like]);
    $count = (int)$stmt->fetchColumn() + 1;
    do {
        $code = sprintf('%s-%s-%04d', $prefix, $date, $count);
        $chk = db()->prepare("SELECT COUNT(*) FROM `$table` WHERE `$column` = ?");
        $chk->execute([$code]);
        $exists = (int)$chk->fetchColumn() > 0;
        $count++;
    } while ($exists);
    return $code;
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): bool
{
    $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return !empty($token) && hash_equals($_SESSION['csrf_token'] ?? '', $token);
}

function require_csrf(): void
{
    if (!verify_csrf()) {
        http_response_code(403);
        if (is_ajax()) {
            json_response(['ok' => false, 'error' => 'Invalid security token (CSRF). Please refresh the page.'], 403);
        }
        set_flash('danger', 'Invalid security token. Please try again.');
        redirect($_SERVER['HTTP_REFERER'] ?? 'index.php');
    }
}

function is_ajax(): bool
{
    return (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        || (isset($_SERVER['CONTENT_TYPE']) && str_contains($_SERVER['CONTENT_TYPE'], 'application/json'));
}

function json_response(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function upload_image(string $inputName, string $targetDir, string $urlPrefix): ?string
{
    if (empty($_FILES[$inputName]['name']) || $_FILES[$inputName]['error'] !== UPLOAD_ERR_OK) {
        return null;
    }
    $file = $_FILES[$inputName];
    if ($file['size'] > MAX_UPLOAD_SIZE) {
        throw new RuntimeException('File size exceeds maximum limit (5MB).');
    }
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp',
        'image/svg+xml' => 'svg',
    ];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Invalid image format. Allowed: JPG, PNG, GIF, WEBP, SVG.');
    }
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0775, true);
    }
    $ext = $allowed[$mime];
    $filename = bin2hex(random_bytes(8)) . '_' . time() . '.' . $ext;
    $dest = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        throw new RuntimeException('Failed to save uploaded image.');
    }
    return rtrim($urlPrefix, '/') . '/' . $filename;
}

function get_logo_url(): string
{
    $logo = get_setting('shop_logo', '');
    if ($logo && file_exists(ROOT_PATH . '/' . ltrim($logo, '/'))) {
        return $logo;
    }
    return 'assets/images/default-logo.svg';
}

function localized_field(array $row, string $baseField): string
{
    $lang = current_lang();
    if ($lang === 'si' && !empty($row[$baseField . '_si'])) {
        return $row[$baseField . '_si'];
    }
    if ($lang === 'ta' && !empty($row[$baseField . '_ta'])) {
        return $row[$baseField . '_ta'];
    }
    return $row[$baseField] ?? '';
}

function adjust_branch_stock(
    int $branchId,
    int $productId,
    float $qtyChange,
    string $type,
    ?int $userId = null,
    ?float $unitCost = 0.0,
    ?string $refType = null,
    ?int $refId = null,
    ?string $notes = null,
    float $damagedDelta = 0.0,
    float $expiredDelta = 0.0
): float {
    $pdo = db();
    // Ensure row exists
    $pdo->prepare("INSERT IGNORE INTO product_branch_stock (product_id, branch_id, quantity) VALUES (?, ?, 0)")
        ->execute([$productId, $branchId]);

    $stmt = $pdo->prepare("SELECT quantity FROM product_branch_stock WHERE product_id = ? AND branch_id = ? FOR UPDATE");
    $stmt->execute([$productId, $branchId]);
    $before = (float)$stmt->fetchColumn();
    $after = $before + $qtyChange;

    $upd = $pdo->prepare("UPDATE product_branch_stock SET quantity = ?, damaged_qty = GREATEST(0, damaged_qty + ?), expired_qty = GREATEST(0, expired_qty + ?) WHERE product_id = ? AND branch_id = ?");
    $upd->execute([$after, $damagedDelta, $expiredDelta, $productId, $branchId]);

    $log = $pdo->prepare("INSERT INTO stock_movements (branch_id, product_id, user_id, type, quantity_change, before_qty, after_qty, unit_cost, reference_type, reference_id, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $log->execute([$branchId, $productId, $userId, $type, $qtyChange, $before, $after, $unitCost ?? 0, $refType, $refId, $notes]);

    return $after;
}

function all_branches(bool $activeOnly = true): array
{
    $sql = "SELECT * FROM branches" . ($activeOnly ? " WHERE status = 'active'" : "") . " ORDER BY is_main DESC, name ASC";
    return db()->query($sql)->fetchAll();
}

function current_branch_id(): int
{
    if (!empty($_SESSION['branch_id'])) {
        return (int)$_SESSION['branch_id'];
    }
    $user = current_user();
    if ($user && !empty($user['branch_id'])) {
        $_SESSION['branch_id'] = (int)$user['branch_id'];
        return (int)$user['branch_id'];
    }
    $first = db()->query("SELECT id FROM branches WHERE status = 'active' ORDER BY is_main DESC, id ASC LIMIT 1")->fetchColumn();
    $id = $first ? (int)$first : 1;
    $_SESSION['branch_id'] = $id;
    return $id;
}

function current_branch(): ?array
{
    $id = current_branch_id();
    $stmt = db()->prepare("SELECT * FROM branches WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        $row = db()->query("SELECT * FROM branches ORDER BY is_main DESC, id ASC LIMIT 1")->fetch();
        if ($row) {
            $_SESSION['branch_id'] = (int)$row['id'];
        }
    }
    return $row ?: null;
}

function active_tax_rate(): float
{
    $branch = current_branch();
    if ($branch && $branch['tax_rate_override'] !== null && $branch['tax_rate_override'] !== '') {
        return (float)$branch['tax_rate_override'];
    }
    return (float)get_setting('default_tax_rate', 0);
}

function current_theme(): string
{
    if (!empty($_SESSION['theme']) && in_array($_SESSION['theme'], ['light', 'dark'], true)) {
        return $_SESSION['theme'];
    }
    $user = current_user();
    if ($user && !empty($user['preferred_theme'])) {
        return $user['preferred_theme'];
    }
    return get_setting('default_theme', 'light') === 'dark' ? 'dark' : 'light';
}

function csv_export(string $filename, array $headers, array $rows): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    // UTF-8 BOM for Excel Sinhala/Tamil compatibility
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $headers);
    foreach ($rows as $row) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

function active_page(): string
{
    return basename($_SERVER['PHP_SELF'], '.php');
}
