<?php
require_once __DIR__ . '/includes/init.php';
require_permission('dashboard');

$pdo = db();
$branchId = current_branch_id();
$scope = ($_GET['scope'] ?? 'branch') === 'all' && is_admin() ? 'all' : 'branch';
$branchFilterSales = $scope === 'all' ? '' : ' AND s.branch_id = ' . (int)$branchId;
$branchFilterExp = $scope === 'all' ? '' : ' AND e.branch_id = ' . (int)$branchId;

// KPIs
$todaySales = (float)$pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM sales s WHERE DATE(s.created_at) = CURDATE() AND s.status IN ('completed','partial_return') $branchFilterSales")->fetchColumn();
$todayCount = (int)$pdo->query("SELECT COUNT(*) FROM sales s WHERE DATE(s.created_at) = CURDATE() AND s.status IN ('completed','partial_return') $branchFilterSales")->fetchColumn();
$monthSales = (float)$pdo->query("SELECT COALESCE(SUM(total_amount),0) FROM sales s WHERE YEAR(s.created_at)=YEAR(CURDATE()) AND MONTH(s.created_at)=MONTH(CURDATE()) AND s.status IN ('completed','partial_return') $branchFilterSales")->fetchColumn();
$monthCogs = (float)$pdo->query("
    SELECT COALESCE(SUM((si.quantity - si.returned_qty) * si.cost_price),0)
    FROM sale_items si JOIN sales s ON s.id = si.sale_id
    WHERE YEAR(s.created_at)=YEAR(CURDATE()) AND MONTH(s.created_at)=MONTH(CURDATE()) AND s.status IN ('completed','partial_return') $branchFilterSales
")->fetchColumn();
$todayExp = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM expenses e WHERE e.expense_date = CURDATE() $branchFilterExp")->fetchColumn();
$monthExp = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM expenses e WHERE YEAR(e.expense_date)=YEAR(CURDATE()) AND MONTH(e.expense_date)=MONTH(CURDATE()) $branchFilterExp")->fetchColumn();
$estProfit = $monthSales - $monthCogs - $monthExp;
$totalProducts = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE status='active'")->fetchColumn();
$totalCustomers = (int)$pdo->query("SELECT COUNT(*) FROM customers WHERE status='active'")->fetchColumn();

// Low stock count for active branch
$lowStockStmt = $pdo->prepare("
    SELECT p.id, p.sku, p.name, p.name_si, p.name_ta, p.reorder_level, COALESCE(pbs.quantity,0) AS qty, u.short_name AS unit
    FROM products p
    LEFT JOIN product_branch_stock pbs ON pbs.product_id = p.id AND pbs.branch_id = ?
    LEFT JOIN units u ON u.id = p.unit_id
    WHERE p.status = 'active' AND COALESCE(pbs.quantity,0) <= p.reorder_level
    ORDER BY qty ASC
    LIMIT 8
");
$lowStockStmt->execute([$branchId]);
$lowStockItems = $lowStockStmt->fetchAll();

$lowStockCountStmt = $pdo->prepare("
    SELECT COUNT(*) FROM products p
    LEFT JOIN product_branch_stock pbs ON pbs.product_id = p.id AND pbs.branch_id = ?
    WHERE p.status = 'active' AND COALESCE(pbs.quantity,0) <= p.reorder_level
");
$lowStockCountStmt->execute([$branchId]);
$lowStockCount = (int)$lowStockCountStmt->fetchColumn();

// Last 7 days chart
$trendRows = $pdo->query("
    SELECT DATE(s.created_at) AS d, COALESCE(SUM(s.total_amount),0) AS total
    FROM sales s
    WHERE s.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) AND s.status IN ('completed','partial_return') $branchFilterSales
    GROUP BY DATE(s.created_at)
")->fetchAll(PDO::FETCH_KEY_PAIR);

$chartDays = [];
$maxVal = 1;
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $val = (float)($trendRows[$d] ?? 0);
    if ($val > $maxVal) $maxVal = $val;
    $chartDays[] = ['label' => date('M d', strtotime($d)), 'value' => $val];
}

// Recent sales
$recentSales = $pdo->query("
    SELECT s.*, c.name AS customer_name, b.name AS branch_name, u.full_name AS cashier_name
    FROM sales s
    LEFT JOIN customers c ON c.id = s.customer_id
    LEFT JOIN branches b ON b.id = s.branch_id
    LEFT JOIN users u ON u.id = s.user_id
    WHERE 1=1 $branchFilterSales
    ORDER BY s.id DESC
    LIMIT 8
")->fetchAll();

// Top products
$topProducts = $pdo->query("
    SELECT si.product_name, SUM(si.quantity - si.returned_qty) AS qty_sold, SUM(si.line_total) AS revenue
    FROM sale_items si
    JOIN sales s ON s.id = si.sale_id
    WHERE s.status IN ('completed','partial_return') AND s.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) $branchFilterSales
    GROUP BY si.product_id, si.product_name
    ORDER BY qty_sold DESC
    LIMIT 6
")->fetchAll();

// Branch performance
$branchPerf = $pdo->query("
    SELECT b.id, b.code, b.name,
           COALESCE(SUM(CASE WHEN DATE(s.created_at)=CURDATE() AND s.status IN ('completed','partial_return') THEN s.total_amount ELSE 0 END),0) AS today_total,
           COALESCE(SUM(CASE WHEN YEAR(s.created_at)=YEAR(CURDATE()) AND MONTH(s.created_at)=MONTH(CURDATE()) AND s.status IN ('completed','partial_return') THEN s.total_amount ELSE 0 END),0) AS month_total,
           COUNT(CASE WHEN s.status='completed' AND DATE(s.created_at)=CURDATE() THEN 1 END) AS today_orders
    FROM branches b
    LEFT JOIN sales s ON s.branch_id = b.id
    WHERE b.status = 'active'
    GROUP BY b.id, b.code, b.name
    ORDER BY b.is_main DESC, month_total DESC
")->fetchAll();

$pageTitle = __('dashboard');
require_once __DIR__ . '/includes/header.php';
?>

<div class="toolbar">
  <div class="toolbar-group">
    <?php if (is_admin()): ?>
      <a href="index.php?scope=branch" class="btn btn-sm <?= $scope==='branch'?'btn-primary':'btn-outline' ?>"><?= e(current_branch()['name'] ?? __('branch')) ?></a>
      <a href="index.php?scope=all" class="btn btn-sm <?= $scope==='all'?'btn-primary':'btn-outline' ?>"><?= e(__('all_branches')) ?></a>
    <?php endif; ?>
  </div>
  <div class="toolbar-group">
    <a href="pos.php" class="btn btn-primary btn-sm">+ <?= e(__('new_sale')) ?></a>
    <?php if (has_permission('products')): ?><a href="products.php?open=add" class="btn btn-outline btn-sm">+ <?= e(__('add_product')) ?></a><?php endif; ?>
    <?php if (has_permission('expenses')): ?><a href="expenses.php" class="btn btn-outline btn-sm">+ <?= e(__('add_expense')) ?></a><?php endif; ?>
  </div>
</div>

<div class="grid grid-4 mb-3">
  <div class="kpi-card">
    <div>
      <div class="kpi-label"><?= e(__('today_sales')) ?></div>
      <div class="kpi-value"><?= e(money($todaySales)) ?></div>
      <div class="kpi-sub"><?= $todayCount ?> orders today</div>
    </div>
    <div class="kpi-icon kpi-blue"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 1v22M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg></div>
  </div>
  <div class="kpi-card">
    <div>
      <div class="kpi-label"><?= e(__('month_sales')) ?></div>
      <div class="kpi-value"><?= e(money($monthSales)) ?></div>
      <div class="kpi-sub"><?= e(__('net_profit_est')) ?>: <strong><?= e(money($estProfit)) ?></strong></div>
    </div>
    <div class="kpi-icon kpi-green"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg></div>
  </div>
  <div class="kpi-card">
    <div>
      <div class="kpi-label"><?= e(__('low_stock_alerts')) ?></div>
      <div class="kpi-value <?= $lowStockCount>0?'text-danger':'' ?>"><?= $lowStockCount ?></div>
      <div class="kpi-sub"><?= $totalProducts ?> <?= e(__('total_products')) ?></div>
    </div>
    <div class="kpi-icon kpi-amber"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></div>
  </div>
  <div class="kpi-card">
    <div>
      <div class="kpi-label"><?= e(__('today_expenses')) ?></div>
      <div class="kpi-value"><?= e(money($todayExp)) ?></div>
      <div class="kpi-sub"><?= $totalCustomers ?> <?= e(__('total_customers')) ?></div>
    </div>
    <div class="kpi-icon kpi-red"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg></div>
  </div>
</div>

<div class="grid grid-2">
  <div class="card">
    <div class="card-header">
      <h2 class="card-title"><?= e(__('sales_last_7_days')) ?></h2>
    </div>
    <div class="card-body">
      <svg class="svg-chart" viewBox="0 0 560 220" preserveAspectRatio="xMidYMid meet">
        <?php
        $chartW = 500; $chartH = 160; $ox = 42; $oy = 18;
        for ($g = 0; $g <= 4; $g++) {
            $gy = $oy + ($chartH / 4) * $g;
            echo '<line x1="' . $ox . '" y1="' . $gy . '" x2="' . ($ox + $chartW) . '" y2="' . $gy . '" stroke="var(--border)" stroke-dasharray="3,3"/>';
        }
        $slot = $chartW / count($chartDays);
        foreach ($chartDays as $idx => $pt) {
            $bh = $maxVal > 0 ? ($pt['value'] / $maxVal) * ($chartH - 12) : 0;
            $bx = $ox + $idx * $slot + $slot * 0.22;
            $bw = $slot * 0.56;
            $by = $oy + $chartH - $bh;
            echo '<rect x="' . round($bx, 1) . '" y="' . round($by, 1) . '" width="' . round($bw, 1) . '" height="' . round(max($bh, 2), 1) . '" rx="6" fill="var(--primary)"/>';
            if ($pt['value'] > 0) {
                echo '<text x="' . round($bx + $bw / 2, 1) . '" y="' . round($by - 5, 1) . '" text-anchor="middle" font-size="10" fill="var(--text-muted)">' . number_format($pt['value'] >= 1000 ? $pt['value']/1000 : $pt['value'], $pt['value']>=1000?1:0) . ($pt['value']>=1000?'k':'') . '</text>';
            }
            echo '<text x="' . round($bx + $bw / 2, 1) . '" y="' . ($oy + $chartH + 20) . '" text-anchor="middle" font-size="11" fill="var(--text-muted)">' . e($pt['label']) . '</text>';
        }
        ?>
      </svg>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title"><?= e(__('low_stock_alerts')) ?></h2>
      <?php if (has_permission('inventory')): ?><a href="inventory.php" class="btn btn-outline btn-sm"><?= e(__('view')) ?></a><?php endif; ?>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr><th><?= e(__('sku')) ?></th><th><?= e(__('products')) ?></th><th class="text-right"><?= e(__('current_stock')) ?></th><th class="text-right"><?= e(__('reorder_level')) ?></th></tr>
        </thead>
        <tbody>
        <?php if (!$lowStockItems): ?>
          <tr><td colspan="4" class="text-center text-muted" style="padding:26px;">All products are adequately stocked!</td></tr>
        <?php else: foreach ($lowStockItems as $item): ?>
          <tr>
            <td><code><?= e($item['sku']) ?></code></td>
            <td><?= e(localized_field($item, 'name')) ?></td>
            <td class="text-right"><span class="badge <?= (float)$item['qty']<=0?'badge-danger':'badge-warning' ?>"><?= e(qty_fmt($item['qty'])) ?> <?= e($item['unit']) ?></span></td>
            <td class="text-right text-muted"><?= e(qty_fmt($item['reorder_level'])) ?></td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="grid grid-2">
  <div class="card">
    <div class="card-header">
      <h2 class="card-title"><?= e(__('recent_sales')) ?></h2>
      <a href="sales.php" class="btn btn-outline btn-sm"><?= e(__('view')) ?></a>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th><?= e(__('invoice_no')) ?></th><th><?= e(__('customers')) ?></th><th><?= e(__('status')) ?></th><th class="text-right"><?= e(__('total')) ?></th></tr></thead>
        <tbody>
        <?php if (!$recentSales): ?>
          <tr><td colspan="4" class="text-center text-muted" style="padding:24px;"><?= e(__('no_data')) ?></td></tr>
        <?php else: foreach ($recentSales as $s): ?>
          <tr>
            <td><a href="receipt.php?id=<?= (int)$s['id'] ?>" target="_blank" class="fw-bold"><?= e($s['invoice_no']) ?></a><div class="text-muted" style="font-size:11px;"><?= e(date('M d, H:i', strtotime($s['created_at']))) ?></div></td>
            <td><?= e($s['customer_name'] ?: __('walk_in_customer')) ?></td>
            <td>
              <?php
              $bClass = match($s['status']) {
                  'completed' => 'badge-success',
                  'held' => 'badge-warning',
                  'cancelled' => 'badge-danger',
                  default => 'badge-info',
              };
              ?>
              <span class="badge <?= $bClass ?>"><?= e(ucfirst(str_replace('_',' ',$s['status']))) ?></span>
            </td>
            <td class="text-right fw-bold"><?= e(money($s['total_amount'])) ?></td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title"><?= e(__('best_selling')) ?></h2>
      <a href="reports.php?tab=best_selling" class="btn btn-outline btn-sm"><?= e(__('view')) ?></a>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th><?= e(__('products')) ?></th><th class="text-right"><?= e(__('quantity')) ?></th><th class="text-right"><?= e(__('revenue')) ?></th></tr></thead>
        <tbody>
        <?php if (!$topProducts): ?>
          <tr><td colspan="3" class="text-center text-muted" style="padding:24px;"><?= e(__('no_data')) ?></td></tr>
        <?php else: foreach ($topProducts as $tp): ?>
          <tr>
            <td class="fw-bold"><?= e($tp['product_name']) ?></td>
            <td class="text-right"><?= e(qty_fmt($tp['qty_sold'])) ?></td>
            <td class="text-right"><?= e(money($tp['revenue'])) ?></td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php if (count($branchPerf) > 0): ?>
<div class="card">
  <div class="card-header">
    <h2 class="card-title"><?= e(__('branch_overview')) ?></h2>
    <?php if (has_permission('branches')): ?><a href="branches.php" class="btn btn-outline btn-sm"><?= e(__('branches')) ?></a><?php endif; ?>
  </div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th><?= e(__('code')) ?></th><th><?= e(__('branch')) ?></th><th class="text-right">Orders Today</th><th class="text-right"><?= e(__('today_sales')) ?></th><th class="text-right"><?= e(__('month_sales')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($branchPerf as $bp): ?>
        <tr>
          <td><code><?= e($bp['code']) ?></code></td>
          <td class="fw-bold"><?= e($bp['name']) ?></td>
          <td class="text-right"><?= (int)$bp['today_orders'] ?></td>
          <td class="text-right"><?= e(money($bp['today_total'])) ?></td>
          <td class="text-right fw-bold text-success"><?= e(money($bp['month_total'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
