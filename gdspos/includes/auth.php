<?php
// OmniPOS Authentication, RBAC Permissions & Activity Logs

function current_user(): ?array
{
    static $cached = false;
    if ($cached !== false) {
        return $cached;
    }
    if (empty($_SESSION['user_id'])) {
        $cached = null;
        return null;
    }
    try {
        $stmt = db()->prepare("
            SELECT u.*, r.name AS role_name, r.slug AS role_slug, r.permissions_json, b.name AS branch_name, b.code AS branch_code
            FROM users u
            JOIN roles r ON r.id = u.role_id
            LEFT JOIN branches b ON b.id = u.branch_id
            WHERE u.id = ? AND u.status = 'active'
            LIMIT 1
        ");
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch();
        if (!$user) {
            unset($_SESSION['user_id']);
            $cached = null;
            return null;
        }
        $user['permissions'] = json_decode($user['permissions_json'] ?? '[]', true) ?: [];
        $cached = $user;
        return $user;
    } catch (Throwable $e) {
        $cached = null;
        return null;
    }
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function has_permission(string $perm): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    $perms = $user['permissions'] ?? [];
    if (in_array('*', $perms, true)) {
        return true;
    }
    if (in_array($perm, $perms, true)) {
        return true;
    }
    // Prefix check e.g. 'branches' allows 'branches.view'
    $parts = explode('.', $perm);
    if (count($parts) > 1 && in_array($parts[0], $perms, true)) {
        return true;
    }
    return false;
}

function is_admin(): bool
{
    $user = current_user();
    return $user && ($user['role_slug'] === 'admin' || in_array('*', $user['permissions'] ?? [], true));
}

function require_login(): void
{
    if (!is_logged_in()) {
        if (is_ajax()) {
            json_response(['ok' => false, 'error' => 'Unauthorized. Please log in.'], 401);
        }
        redirect('login.php');
    }
}

function require_permission(string $perm): void
{
    require_login();
    if (!has_permission($perm)) {
        if (is_ajax()) {
            json_response(['ok' => false, 'error' => __('access_denied')], 403);
        }
        set_flash('danger', __('access_denied'));
        redirect('index.php');
    }
}

function attempt_login(string $usernameOrEmail, string $password): bool
{
    $stmt = db()->prepare("
        SELECT u.*, r.slug AS role_slug
        FROM users u
        JOIN roles r ON r.id = u.role_id
        WHERE (u.username = ? OR u.email = ?) AND u.status = 'active'
        LIMIT 1
    ");
    $stmt->execute([$usernameOrEmail, $usernameOrEmail]);
    $user = $stmt->fetch();
    if ($user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['branch_id'] = (int)($user['branch_id'] ?: 1);
        $_SESSION['lang'] = $user['preferred_lang'] ?: get_setting('default_lang', 'en');
        $_SESSION['theme'] = $user['preferred_theme'] ?: get_setting('default_theme', 'light');
        db()->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")->execute([$user['id']]);
        log_activity('login', 'auth', 'User logged in: ' . $user['username']);
        return true;
    }
    return false;
}

function log_activity(string $action, string $module, string $details = ''): void
{
    try {
        $uid = $_SESSION['user_id'] ?? null;
        $bid = $_SESSION['branch_id'] ?? null;
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
        $stmt = db()->prepare("INSERT INTO activity_logs (user_id, branch_id, action, module, details, ip_address) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$uid, $bid, $action, $module, $details, $ip]);
    } catch (Throwable $e) {
        // Silent fail so logging never breaks transactions
    }
}

const ALL_PERMISSIONS = [
    'dashboard'  => 'Dashboard',
    'pos'        => 'POS Terminal',
    'sales'      => 'Sales & Returns',
    'products'   => 'Products Management',
    'inventory'  => 'Inventory & Stock',
    'purchases'  => 'Purchases & Orders',
    'customers'  => 'Customers (CRM)',
    'suppliers'  => 'Suppliers',
    'employees'  => 'Employees & Attendance',
    'expenses'   => 'Expenses',
    'reports'    => 'Reports & Analytics',
    'branches'   => 'Multi-Branch Management',
    'users'      => 'Users, Roles & Logs',
    'settings'   => 'System Settings & Backup',
];
