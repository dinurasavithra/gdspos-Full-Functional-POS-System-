<?php
$pageTitle = $pageTitle ?? get_setting('shop_name', 'OmniPOS');
$activePage = active_page();
$theme = current_theme();
$lang = current_lang();
$user = current_user();
$activeBranch = current_branch();
$navBranches = all_branches(true);
$shopName = get_setting('shop_name', 'OmniPOS Store');
$shopTag = get_setting('shop_tagline', __('app_tagline'));
$logoUrl = get_logo_url();
$flash = get_flash();
$currency = get_setting('currency_symbol', 'Rs.');
$shopCatKey = get_setting('shop_category', 'general');
$shopCatLabel = SHOP_CATEGORIES[$shopCatKey] ?? 'General Retail';

function nav_icon(string $name): string {
    return match($name) {
        'dashboard' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>',
        'pos' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="14" rx="2"/><path d="M8 20h8M12 18v2M6 8h6M6 12h4M15 8h3v4h-3z"/></svg>',
        'sales' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 2h16v20l-4-2-4 2-4-2-4 2V2z"/><path d="M8 7h8M8 11h8M8 15h5"/></svg>',
        'products' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>',
        'inventory' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-6 9 6v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><path d="M9 22V12h6v10"/></svg>',
        'purchases' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>',
        'customers' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
        'suppliers' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>',
        'employees' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/></svg>',
        'expenses' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 1v22M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>',
        'reports' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>',
        'branches' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 21h18M5 21V7l7-4 7 4v14M9 9h1M14 9h1M9 13h1M14 13h1M10 21v-4h4v4"/></svg>',
        'users' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
        'settings' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.604.852.997 1.51 1H21a2 2 0 1 1 0 4h-.09c-.658.003-1.25.396-1.51 1z"/></svg>',
        default => '',
    };
}
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>" data-theme="<?= e($theme) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <title><?= e($pageTitle) ?> — <?= e($shopName) ?></title>
  <script>
    (function(){
      var saved = localStorage.getItem('omnipos_theme');
      if (saved === 'dark' || saved === 'light') {
        document.documentElement.setAttribute('data-theme', saved);
      }
    })();
  </script>
  <link rel="stylesheet" href="assets/css/style.css?v=2.2">
</head>
<body>
<div class="app-layout">
  <div class="sidebar-backdrop" id="sidebar-backdrop" onclick="toggleSidebar(false)"></div>
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
      <img src="<?= e($logoUrl) ?>" alt="Logo">
      <div class="sidebar-brand-text">
        <div class="sidebar-brand-name"><?= e($shopName) ?></div>
        <div class="sidebar-brand-tag"><?= e($shopCatLabel) ?></div>
      </div>
    </div>
    <nav class="sidebar-nav">
      <div class="nav-section-label">Main</div>
      <?php if (has_permission('dashboard')): ?>
      <a class="nav-link <?= $activePage==='index'?'active':'' ?>" href="index.php"><?= nav_icon('dashboard') ?><span><?= e(__('dashboard')) ?></span></a>
      <?php endif; ?>
      <?php if (has_permission('pos')): ?>
      <a class="nav-link <?= $activePage==='pos'?'active':'' ?>" href="pos.php"><?= nav_icon('pos') ?><span><?= e(__('pos')) ?></span></a>
      <?php endif; ?>
      <?php if (has_permission('sales')): ?>
      <a class="nav-link <?= $activePage==='sales'?'active':'' ?>" href="sales.php"><?= nav_icon('sales') ?><span><?= e(__('sales')) ?></span></a>
      <?php endif; ?>

      <div class="nav-section-label">Catalog & Stock</div>
      <?php if (has_permission('products')): ?>
      <a class="nav-link <?= $activePage==='products'?'active':'' ?>" href="products.php"><?= nav_icon('products') ?><span><?= e(__('products')) ?></span></a>
      <?php endif; ?>
      <?php if (has_permission('inventory')): ?>
      <a class="nav-link <?= $activePage==='inventory'?'active':'' ?>" href="inventory.php"><?= nav_icon('inventory') ?><span><?= e(__('inventory')) ?></span></a>
      <?php endif; ?>
      <?php if (has_permission('purchases')): ?>
      <a class="nav-link <?= $activePage==='purchases'?'active':'' ?>" href="purchases.php"><?= nav_icon('purchases') ?><span><?= e(__('purchases')) ?></span></a>
      <?php endif; ?>

      <div class="nav-section-label">People & Finance</div>
      <?php if (has_permission('customers')): ?>
      <a class="nav-link <?= $activePage==='customers'?'active':'' ?>" href="customers.php"><?= nav_icon('customers') ?><span><?= e(__('customers')) ?></span></a>
      <?php endif; ?>
      <?php if (has_permission('suppliers')): ?>
      <a class="nav-link <?= $activePage==='suppliers'?'active':'' ?>" href="suppliers.php"><?= nav_icon('suppliers') ?><span><?= e(__('suppliers')) ?></span></a>
      <?php endif; ?>
      <?php if (has_permission('employees')): ?>
      <a class="nav-link <?= $activePage==='employees'?'active':'' ?>" href="employees.php"><?= nav_icon('employees') ?><span><?= e(__('employees')) ?></span></a>
      <?php endif; ?>
      <?php if (has_permission('expenses')): ?>
      <a class="nav-link <?= $activePage==='expenses'?'active':'' ?>" href="expenses.php"><?= nav_icon('expenses') ?><span><?= e(__('expenses')) ?></span></a>
      <?php endif; ?>

      <div class="nav-section-label">Analytics & System</div>
      <?php if (has_permission('reports')): ?>
      <a class="nav-link <?= $activePage==='reports'?'active':'' ?>" href="reports.php"><?= nav_icon('reports') ?><span><?= e(__('reports')) ?></span></a>
      <?php endif; ?>
      <?php if (has_permission('branches') || has_permission('branches.view')): ?>
      <a class="nav-link <?= $activePage==='branches'?'active':'' ?>" href="branches.php"><?= nav_icon('branches') ?><span><?= e(__('branches')) ?></span></a>
      <?php endif; ?>
      <?php if (has_permission('users')): ?>
      <a class="nav-link <?= $activePage==='users'?'active':'' ?>" href="users.php"><?= nav_icon('users') ?><span><?= e(__('users')) ?></span></a>
      <?php endif; ?>
      <?php if (has_permission('settings')): ?>
      <a class="nav-link <?= $activePage==='settings'?'active':'' ?>" href="settings.php"><?= nav_icon('settings') ?><span><?= e(__('settings')) ?></span></a>
      <?php endif; ?>
    </nav>
    <?php if ($user): ?>
    <div class="sidebar-footer">
      <div class="user-avatar"><?= e(strtoupper(substr($user['full_name'], 0, 1))) ?></div>
      <div class="sidebar-user-info">
        <div class="sidebar-user-name"><?= e($user['full_name']) ?></div>
        <div class="sidebar-user-role"><?= e($user['role_name']) ?></div>
      </div>
      <a href="logout.php" class="icon-btn" title="<?= e(__('logout')) ?>" style="background:rgba(255,255,255,0.08);border-color:transparent;color:#fff;">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
      </a>
    </div>
    <?php endif; ?>
  </aside>

  <div class="main-wrap">
    <header class="topbar">
      <div class="topbar-left">
        <button class="mobile-menu-btn" type="button" onclick="toggleSidebar()" aria-label="Menu">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
        </button>
        <h1 class="topbar-title"><?= e($pageTitle) ?></h1>
        <?php if ($activeBranch): ?>
          <span class="branch-pill">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 21h18M5 21V7l7-4 7 4v14"/></svg>
            <?= e($activeBranch['name']) ?>
          </span>
        <?php endif; ?>
      </div>
      <div class="topbar-right">
        <?php if (count($navBranches) > 1 && (is_admin() || has_permission('branches') || has_permission('pos'))): ?>
        <select class="topbar-select" title="<?= e(__('switch_branch')) ?>" onchange="location.href='?switch_branch='+this.value">
          <?php foreach ($navBranches as $br): ?>
            <option value="<?= (int)$br['id'] ?>" <?= ($activeBranch && (int)$activeBranch['id']===(int)$br['id'])?'selected':'' ?>>
              <?= e($br['code']) ?> — <?= e($br['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php endif; ?>

        <select class="topbar-select" title="<?= e(__('language')) ?>" onchange="location.href='?set_lang='+this.value">
          <option value="en" <?= $lang==='en'?'selected':'' ?>>English</option>
          <option value="si" <?= $lang==='si'?'selected':'' ?>>සිංහල</option>
          <option value="ta" <?= $lang==='ta'?'selected':'' ?>>தமிழ்</option>
        </select>

        <button class="icon-btn" type="button" onclick="toggleTheme()" title="<?= e(__('theme')) ?>">
          <svg id="theme-icon-sun" style="display:none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>
          <svg id="theme-icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
        </button>

        <button class="icon-btn" type="button" onclick="openShortcutsModal()" title="Keyboard Shortcuts (F1)">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="6" width="20" height="12" rx="2"/><path d="M6 10h.01M10 10h.01M14 10h.01M18 10h.01M8 14h8"/></svg>
        </button>

        <?php if (has_permission('pos') && $activePage !== 'pos'): ?>
          <a href="pos.php" class="btn btn-primary btn-sm" title="POS Terminal (F12)">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="14" rx="2"/><path d="M8 20h8M12 18v2"/></svg>
            <?= e(__('pos')) ?> <kbd class="kbd kbd-on-primary">F12</kbd>
          </a>
        <?php endif; ?>
      </div>
    </header>

    <main class="page-content">
      <?php if ($flash):
        $fIcon = match($flash['type']) {
            'success' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><polyline points="9 12 11.5 14.5 16 9.5"/></svg>',
            'danger' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>',
            'warning' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
            default => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>',
        };
      ?>
        <div class="alert alert-<?= e($flash['type']) ?> msg-box-inline">
          <div class="flex-center gap-2"><?= $fIcon ?><span><?= e($flash['message']) ?></span></div>
          <button type="button" class="btn btn-ghost btn-sm" onclick="this.parentElement.remove()" aria-label="Close">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
          </button>
        </div>
      <?php endif; ?>
