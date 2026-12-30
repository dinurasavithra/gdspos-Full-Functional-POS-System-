<?php
require_once __DIR__ . '/includes/init.php';

if (is_logged_in()) {
    redirect('index.php');
}

$error = '';
$mode = ($_GET['mode'] ?? 'login') === 'register' ? 'register' : 'login';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? 'login';

    if ($action === 'login') {
        $identity = trim($_POST['identity'] ?? '');
        $password = $_POST['password'] ?? '';
        if ($identity === '' || $password === '') {
            $error = __('invalid_credentials');
        } elseif (attempt_login($identity, $password)) {
            set_flash('success', __('welcome') . ', ' . current_user()['full_name'] . '!');
            redirect(has_permission('dashboard') ? 'index.php' : 'pos.php');
        } else {
            $error = __('invalid_credentials');
        }
    } elseif ($action === 'register') {
        $mode = 'register';
        $fullName = trim($_POST['full_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if ($fullName === '' || $username === '' || $email === '' || strlen($password) < 6) {
            $error = 'Please fill all fields. Password must be at least 6 characters.';
        } elseif ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            $chk = db()->prepare("SELECT COUNT(*) FROM users WHERE username = ? OR email = ?");
            $chk->execute([$username, $email]);
            if ((int)$chk->fetchColumn() > 0) {
                $error = 'Username or email is already registered.';
            } else {
                // Default self-registration role is Cashier (3)
                $roleId = (int)db()->query("SELECT id FROM roles WHERE slug = 'cashier' LIMIT 1")->fetchColumn() ?: 3;
                $branchId = (int)db()->query("SELECT id FROM branches WHERE is_main = 1 LIMIT 1")->fetchColumn() ?: 1;
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $stmt = db()->prepare("INSERT INTO users (branch_id, role_id, full_name, username, email, phone, password_hash, preferred_lang, preferred_theme) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$branchId, $roleId, $fullName, $username, $email, $phone, $hash, current_lang(), current_theme()]);
                log_activity('register', 'auth', 'New user registered: ' . $username);
                attempt_login($username, $password);
                set_flash('success', 'Account created successfully!');
                redirect('pos.php');
            }
        }
    }
}

$theme = current_theme();
$lang = current_lang();
$shopName = get_setting('shop_name', 'OmniPOS Store');
$shopTag = get_setting('shop_tagline', __('app_tagline'));
$logoUrl = get_logo_url();
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" data-theme="<?= e($theme) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e(__('login')) ?> — <?= e($shopName) ?></title>
  <script>
    (function(){
      var saved = localStorage.getItem('omnipos_theme');
      if (saved === 'dark' || saved === 'light') document.documentElement.setAttribute('data-theme', saved);
    })();
  </script>
  <link rel="stylesheet" href="assets/css/style.css?v=2.2">
</head>
<body>
<div class="auth-page">
  <div class="auth-card">
    <div style="display:flex;justify-content:flex-end;gap:6px;margin-bottom:10px;">
      <select class="topbar-select" onchange="location.href='login.php?mode=<?= e($mode) ?>&set_lang='+this.value" style="height:30px;font-size:12px;">
        <option value="en" <?= $lang==='en'?'selected':'' ?>>English</option>
        <option value="si" <?= $lang==='si'?'selected':'' ?>>සිංහල</option>
        <option value="ta" <?= $lang==='ta'?'selected':'' ?>>தமிழ்</option>
      </select>
      <button type="button" class="icon-btn" style="width:30px;height:30px;" onclick="toggleTheme()" title="<?= e(__('theme')) ?>">
        <svg id="theme-icon-sun" style="display:none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/></svg>
        <svg id="theme-icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
      </button>
    </div>

    <div style="text-align:center;margin-bottom:20px;">
      <img src="<?= e($logoUrl) ?>" alt="Logo" class="auth-logo">
      <h1 style="margin:0;font-size:22px;font-weight:800;"><?= e($shopName) ?></h1>
      <p class="text-muted" style="margin:4px 0 0;font-size:12.5px;"><?= e($shopTag) ?></p>
    </div>

    <div class="tabs" style="justify-content:center;margin-bottom:16px;">
      <a href="login.php?mode=login" class="tab-link <?= $mode==='login'?'active':'' ?>"><?= e(__('login')) ?></a>
      <a href="login.php?mode=register" class="tab-link <?= $mode==='register'?'active':'' ?>"><?= e(__('register')) ?></a>
    </div>

    <?php if ($error): ?>
      <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($mode === 'login'): ?>
      <form method="post" autocomplete="on">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="login">
        <div class="form-group">
          <label class="form-label"><?= e(__('username_or_email')) ?></label>
          <input type="text" name="identity" class="form-control" required autofocus placeholder="Username or Email">
        </div>
        <div class="form-group">
          <label class="form-label"><?= e(__('password')) ?></label>
          <input type="password" name="password" class="form-control" required placeholder="Password">
        </div>
        <button type="submit" class="btn btn-primary btn-lg btn-block"><?= e(__('login')) ?></button>
      </form>
    <?php else: ?>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="register">
        <div class="form-group">
          <label class="form-label"><?= e(__('full_name')) ?></label>
          <input type="text" name="full_name" class="form-control" placeholder="<?= e(__('full_name')) ?>" required>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Username</label>
            <input type="text" name="username" class="form-control" placeholder="Username" required>
          </div>
          <div class="form-group">
            <label class="form-label"><?= e(__('phone')) ?></label>
            <input type="text" name="phone" class="form-control" placeholder="<?= e(__('phone')) ?>">
          </div>
        </div>
        <div class="form-group">
          <label class="form-label"><?= e(__('email')) ?></label>
          <input type="email" name="email" class="form-control" placeholder="<?= e(__('email')) ?>" required>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label"><?= e(__('password')) ?></label>
            <input type="password" name="password" class="form-control" placeholder="<?= e(__('password')) ?>" minlength="6" required>
          </div>
          <div class="form-group">
            <label class="form-label"><?= e(__('confirm_password')) ?></label>
            <input type="password" name="confirm_password" class="form-control" placeholder="<?= e(__('confirm_password')) ?>" minlength="6" required>
          </div>
        </div>
        <button type="submit" class="btn btn-primary btn-lg btn-block"><?= e(__('create_account')) ?></button>
      </form>
    <?php endif; ?>
  </div>
</div>
<script src="assets/js/app.js?v=2.2"></script>
</body>
</html>
