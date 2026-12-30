<?php
// OmniPOS One-Click Database Installer
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';

$error = '';
$success = '';
$installed = Database::isInstalled();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'install') {
    try {
        $sqlFile = __DIR__ . '/database/schema.sql';
        if (!file_exists($sqlFile)) {
            throw new RuntimeException('Schema file not found at database/schema.sql');
        }
        $dsn = sprintf('mysql:host=%s;port=%s;charset=%s', DB_HOST, DB_PORT, DB_CHARSET);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
        ]);
        $sql = file_get_contents($sqlFile);
        $pdo->exec($sql);
        $installed = true;
        $success = 'OmniPOS database installed successfully! You can now log in.';
    } catch (Throwable $e) {
        $error = 'Installation failed: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Install OmniPOS</title>
  <link rel="stylesheet" href="assets/css/style.css?v=2.0">
</head>
<body>
<div class="auth-page">
  <div class="auth-card" style="max-width:500px;text-align:center;">
    <img src="assets/images/default-logo.svg" class="auth-logo" alt="OmniPOS">
    <h1 style="margin:0 0 6px;font-size:22px;">OmniPOS Setup Wizard</h1>
    <p class="text-muted mb-3">Multi-Branch · Multi-Language (EN / සිංහල / தமிழ்) · Dark & Light Themes</p>

    <?php if ($error): ?>
      <div class="alert alert-danger" style="text-align:left;"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
      <div class="alert alert-success" style="text-align:left;"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <div style="text-align:left;background:var(--bg-subtle);border:1px solid var(--border);border-radius:10px;padding:14px;margin-bottom:18px;font-size:13px;">
      <div><strong>Database Host:</strong> <?= htmlspecialchars(DB_HOST) ?>:<?= htmlspecialchars(DB_PORT) ?></div>
      <div><strong>Database Name:</strong> <?= htmlspecialchars(DB_NAME) ?></div>
      <div><strong>Database User:</strong> <?= htmlspecialchars(DB_USER) ?></div>
      <div><strong>Status:</strong>
        <?php if ($installed): ?>
          <span class="badge badge-success">Installed & Ready</span>
        <?php else: ?>
          <span class="badge badge-warning">Not Installed</span>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($installed): ?>
      <a href="login.php" class="btn btn-primary btn-lg btn-block">Go to Login Screen</a>
    <?php else: ?>
      <form method="post">
        <input type="hidden" name="action" value="install">
        <button type="submit" class="btn btn-primary btn-lg btn-block">Install Database & Seed Demo Data</button>
      </form>
      <p class="text-muted mt-3" style="font-size:12px;">You can also import <code>database/schema.sql</code> manually via phpMyAdmin.</p>
    <?php endif; ?>
  </div>
</div>
</body>
</html>
