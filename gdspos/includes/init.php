<?php
// OmniPOS Application Bootstrap

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name(SESSION_NAME);
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
    ]);
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/i18n.php';

// Redirect to installer if database tables aren't present
$currentScript = basename($_SERVER['PHP_SELF'] ?? '');
if ($currentScript !== 'install.php' && !Database::isInstalled()) {
    if (php_sapi_name() !== 'cli') {
        redirect('install.php');
    }
}

$SETTINGS = load_all_settings();

// Quick global switches via query param (lang, theme, branch)
if (isset($_GET['set_lang']) && in_array($_GET['set_lang'], SUPPORTED_LANGS, true)) {
    set_lang($_GET['set_lang']);
    $redirectUrl = strtok($_SERVER['REQUEST_URI'] ?? 'index.php', '?');
    $params = $_GET;
    unset($params['set_lang']);
    if ($params) {
        $redirectUrl .= '?' . http_build_query($params);
    }
    redirect($redirectUrl);
}

if (isset($_GET['set_theme']) && in_array($_GET['set_theme'], ['light', 'dark'], true)) {
    $_SESSION['theme'] = $_GET['set_theme'];
    if (is_logged_in()) {
        db()->prepare("UPDATE users SET preferred_theme = ? WHERE id = ?")->execute([$_GET['set_theme'], current_user()['id']]);
    }
    $redirectUrl = strtok($_SERVER['REQUEST_URI'] ?? 'index.php', '?');
    $params = $_GET;
    unset($params['set_theme']);
    if ($params) {
        $redirectUrl .= '?' . http_build_query($params);
    }
    redirect($redirectUrl);
}

if (isset($_GET['switch_branch']) && is_logged_in()) {
    $bid = (int)$_GET['switch_branch'];
    $chk = db()->prepare("SELECT id, name FROM branches WHERE id = ? AND status = 'active'");
    $chk->execute([$bid]);
    $branch = $chk->fetch();
    if ($branch && (is_admin() || has_permission('branches') || (int)current_user()['branch_id'] === $bid || has_permission('pos'))) {
        $_SESSION['branch_id'] = (int)$branch['id'];
        log_activity('switch_branch', 'branches', 'Switched active branch to: ' . $branch['name']);
    }
    $redirectUrl = strtok($_SERVER['REQUEST_URI'] ?? 'index.php', '?');
    $params = $_GET;
    unset($params['switch_branch']);
    if ($params) {
        $redirectUrl .= '?' . http_build_query($params);
    }
    redirect($redirectUrl);
}

load_translations();
