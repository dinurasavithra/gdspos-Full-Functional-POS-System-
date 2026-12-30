<?php
require_once __DIR__ . '/includes/init.php';
require_permission('reports');

$pdo = db();
$tab = $_GET['tab'] ?? 'daily';
$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-d');
$year = (int)($_GET['year'] ?? date('Y'));
$branchFilter = isset($_GET['branch_id']) && $_GET['branch_id'] !== '' ? (int)$_GET['branch_id'] : (is_admin() ? 0 : current_branch_id());
$bCondSales = $branchFilter > 0 ? " AND s.branch_id = $branchFilter" : '';
$bCondExp = $branchFilter > 0 ? " AND e.branch_id = $branchFilter" : '';
$bCondPur = $branchFilter > 0 ? " AND pu.branch_id = $branchFilter" : '';
$export = ($_GET['export'] ?? '') === 'csv';

$branches = all_branches(false);
$title = '';
$headers = [];
$rows = [];
$summaryCards = [];

switch ($tab) {
    case 'monthly':
        $title = __('monthly_sales_report') . " ($year)";
        $headers = ['Month', 'Invoices', 'Subtotal', 'Discount', 'Tax', 'Total Sales'];
        $data = $pdo->query("
            SELECT DATE_FORMAT(s.created_at,'%Y-%m') AS m, COUNT(*) AS cnt, SUM(s.subtotal) AS sub,
                   SUM(s.discount_amount) AS disc, SUM(s.tax_amount) AS tax, SUM(s.total_amount) AS tot
            FROM sales s WHERE YEAR(s.created_at)=$year AND s.status IN ('completed','partial_return') $bCondSales
            GROUP BY DATE_FORMAT(s.created_at,'%Y-%m') ORDER BY m ASC
        ")->fetchAll();
        foreach ($data as $d) {
            $rows[] = [$d['m'], (int)$d['cnt'], money($d['sub'],false), money($d['disc'],false), money($d['tax'],false), money($d['tot'],false)];
        }
        $sumTot = array_sum(array_column($data, 'tot'));
        $summaryCards = [[__('revenue'), money($sumTot), 'kpi-blue'], ['Invoices', array_sum(array_column($data, 'cnt')), 'kpi-green']];
        break;

    case 'annual':
        $title = __('annual_sales_report');
        $headers = ['Year', 'Invoices', 'Discounts', 'Tax', 'Total Sales'];
        $data = $pdo->query("
            SELECT YEAR(s.created_at) AS y, COUNT(*) AS cnt, SUM(s.discount_amount) AS disc, SUM(s.tax_amount) AS tax, SUM(s.total_amount) AS tot
            FROM sales s WHERE s.status IN ('completed','partial_return') $bCondSales
            GROUP BY YEAR(s.created_at) ORDER BY y DESC
        ")->fetchAll();
        foreach ($data as $d) {
            $rows[] = [$d['y'], (int)$d['cnt'], money($d['disc'],false), money($d['tax'],false), money($d['tot'],false)];
        }
        break;

    case 'pnl':
        $title = __('profit_loss_report') . " ($from → $to)";
        $rev = (float)$pdo->query("SELECT COALESCE(SUM(s.total_amount),0) FROM sales s WHERE DATE(s.created_at) BETWEEN '$from' AND '$to' AND s.status IN ('completed','partial_return') $bCondSales")->fetchColumn();
        $refunds = (float)$pdo->query("SELECT COALESCE(SUM(sr.total_refund),0) FROM sale_returns sr WHERE DATE(sr.created_at) BETWEEN '$from' AND '$to'" . ($branchFilter>0?" AND sr.branch_id=$branchFilter":""))->fetchColumn();
        $cogs = (float)$pdo->query("SELECT COALESCE(SUM((si.quantity - si.returned_qty)*si.cost_price),0) FROM sale_items si JOIN sales s ON s.id=si.sale_id WHERE DATE(s.created_at) BETWEEN '$from' AND '$to' AND s.status IN ('completed','partial_return') $bCondSales")->fetchColumn();
        $exp = (float)$pdo->query("SELECT COALESCE(SUM(e.amount),0) FROM expenses e WHERE e.expense_date BETWEEN '$from' AND '$to' $bCondExp")->fetchColumn();
        $netRev = $rev - $refunds;
        $gross = $netRev - $cogs;
        $net = $gross - $exp;
        $summaryCards = [
            [__('revenue'), money($netRev), 'kpi-blue'],
            [__('cogs'), money($cogs), 'kpi-amber'],
            [__('gross_profit'), money($gross), 'kpi-green'],
            [__('net_profit'), money($net), $net>=0?'kpi-green':'kpi-red'],
        ];
        $headers = ['Line Item', 'Amount'];
        $rows = [
            ['Gross Sales Revenue', money($rev,false)],
            ['Less: Sales Returns & Refunds', '-' . money($refunds,false)],
            ['Net Revenue', money($netRev,false)],
            ['Less: Cost of Goods Sold (COGS)', '-' . money($cogs,false)],
            ['Gross Profit', money($gross,false)],
            ['Less: Operating Expenses', '-' . money($exp,false)],
            ['Net Profit / (Loss)', money($net,false)],
        ];
        break;

    case 'purchases':
        $title = __('purchase_report') . " ($from → $to)";
        $headers = ['PO No', 'Date', 'Supplier', 'Branch', 'Total', 'Paid', 'Due', 'Status'];
        $data = $pdo->query("
            SELECT pu.*, sp.name AS sup_name, b.name AS branch_name
            FROM purchases pu JOIN suppliers sp ON sp.id=pu.supplier_id JOIN branches b ON b.id=pu.branch_id
            WHERE pu.purchase_date BETWEEN '$from' AND '$to' $bCondPur ORDER BY pu.purchase_date DESC
        ")->fetchAll();
        foreach ($data as $d) {
            $rows[] = [$d['po_no'], $d['purchase_date'], $d['sup_name'], $d['branch_name'], money($d['total_amount'],false), money($d['paid_amount'],false), money($d['due_amount'],false), ucfirst($d['order_status'])];
        }
        $summaryCards = [['Total Purchases', money(array_sum(array_column($data,'total_amount'))), 'kpi-blue'], ['Total Due', money(array_sum(array_column($data,'due_amount'))), 'kpi-red']];
        break;

    case 'stock':
        $title = __('stock_report');
        $bid = $branchFilter > 0 ? $branchFilter : current_branch_id();
        $headers = ['SKU', 'Product', 'Category', 'Qty', 'Reorder', 'Cost Value', 'Retail Value'];
        $data = $pdo->query("
            SELECT p.sku, p.name, c.name AS cat_name, COALESCE(pbs.quantity,0) AS qty, p.reorder_level, p.cost_price, p.selling_price
            FROM products p
            LEFT JOIN categories c ON c.id=p.category_id
            LEFT JOIN product_branch_stock pbs ON pbs.product_id=p.id AND pbs.branch_id=$bid
            WHERE p.status='active' ORDER BY p.name ASC
        ")->fetchAll();
        $totCost = 0; $totRetail = 0;
        foreach ($data as $d) {
            $cv = (float)$d['qty'] * (float)$d['cost_price'];
            $rv = (float)$d['qty'] * (float)$d['selling_price'];
            $totCost += $cv; $totRetail += $rv;
            $rows[] = [$d['sku'], $d['name'], $d['cat_name'] ?: '-', qty_fmt($d['qty']), qty_fmt($d['reorder_level']), money($cv,false), money($rv,false)];
        }
        $summaryCards = [['Stock Value (Cost)', money($totCost), 'kpi-blue'], ['Potential Retail Value', money($totRetail), 'kpi-green']];
        break;

    case 'best_selling':
        $title = __('best_selling_report') . " ($from → $to)";
        $headers = ['SKU', 'Product', 'Qty Sold', 'Revenue', 'Est. Profit'];
        $data = $pdo->query("
            SELECT si.sku, si.product_name, SUM(si.quantity - si.returned_qty) AS qty,
                   SUM(si.line_total) AS rev, SUM((si.quantity - si.returned_qty)*(si.unit_price - si.cost_price)) AS profit
            FROM sale_items si JOIN sales s ON s.id=si.sale_id
            WHERE DATE(s.created_at) BETWEEN '$from' AND '$to' AND s.status IN ('completed','partial_return') $bCondSales
            GROUP BY si.product_id, si.sku, si.product_name ORDER BY qty DESC LIMIT 100
        ")->fetchAll();
        foreach ($data as $d) {
            $rows[] = [$d['sku'], $d['product_name'], qty_fmt($d['qty']), money($d['rev'],false), money($d['profit'],false)];
        }
        break;

    case 'expenses':
        $title = __('expense_report') . " ($from → $to)";
        $headers = ['Ref', 'Date', 'Category', 'Title', 'Method', 'Amount'];
        $data = $pdo->query("
            SELECT e.*, c.name AS cat_name FROM expenses e JOIN expense_categories c ON c.id=e.category_id
            WHERE e.expense_date BETWEEN '$from' AND '$to' $bCondExp ORDER BY e.expense_date DESC
        ")->fetchAll();
        foreach ($data as $d) {
            $rows[] = [$d['ref_no'], $d['expense_date'], $d['cat_name'], $d['title'], strtoupper($d['payment_method']), money($d['amount'],false)];
        }
        $summaryCards = [[__('expenses'), money(array_sum(array_column($data,'amount'))), 'kpi-red']];
        break;

    case 'customers':
        $title = __('customer_report');
        $headers = ['Code', 'Customer', 'Phone', 'Invoices', 'Total Spent', 'Loyalty Pts', 'Outstanding'];
        $data = $pdo->query("
            SELECT c.*, COUNT(s.id) AS inv_cnt, COALESCE(SUM(s.total_amount),0) AS spent
            FROM customers c LEFT JOIN sales s ON s.customer_id=c.id AND s.status IN ('completed','partial_return') $bCondSales
            GROUP BY c.id ORDER BY spent DESC
        ")->fetchAll();
        foreach ($data as $d) {
            $rows[] = [$d['code'], $d['name'], $d['phone'] ?: '-', (int)$d['inv_cnt'], money($d['spent'],false), (int)$d['loyalty_points'], money($d['outstanding_balance'],false)];
        }
        break;

    case 'employees':
        $title = __('employee_report') . " ($from → $to)";
        $headers = ['Employee', 'Role', 'Branch', 'Bills', 'Sales Total', 'Base Salary'];
        $data = $pdo->query("
            SELECT e.full_name, e.job_role, b.name AS branch_name, e.base_salary,
                   COUNT(s.id) AS bills, COALESCE(SUM(s.total_amount),0) AS tot
            FROM employees e
            LEFT JOIN branches b ON b.id=e.branch_id
            LEFT JOIN sales s ON s.user_id=e.user_id AND DATE(s.created_at) BETWEEN '$from' AND '$to' AND s.status IN ('completed','partial_return') $bCondSales
            GROUP BY e.id ORDER BY tot DESC
        ")->fetchAll();
        foreach ($data as $d) {
            $rows[] = [$d['full_name'], $d['job_role'], $d['branch_name'], (int)$d['bills'], money($d['tot'],false), money($d['base_salary'],false)];
        }
        break;

    default: // daily
        $tab = 'daily';
        $title = __('daily_sales_report') . " ($from → $to)";
        $headers = ['Date', 'Invoices', 'Subtotal', 'Discount', 'Tax', 'Total Sales'];
        $data = $pdo->query("
            SELECT DATE(s.created_at) AS d, COUNT(*) AS cnt, SUM(s.subtotal) AS sub,
                   SUM(s.discount_amount) AS disc, SUM(s.tax_amount) AS tax, SUM(s.total_amount) AS tot
            FROM sales s WHERE DATE(s.created_at) BETWEEN '$from' AND '$to' AND s.status IN ('completed','partial_return') $bCondSales
            GROUP BY DATE(s.created_at) ORDER BY d DESC
        ")->fetchAll();
        foreach ($data as $d) {
            $rows[] = [$d['d'], (int)$d['cnt'], money($d['sub'],false), money($d['disc'],false), money($d['tax'],false), money($d['tot'],false)];
        }
        $summaryCards = [[__('revenue'), money(array_sum(array_column($data,'tot'))), 'kpi-blue'], ['Invoices', array_sum(array_column($data,'cnt')), 'kpi-green']];
        break;
}

if ($export) {
    csv_export('omnipos_' . $tab . '_report_' . date('Ymd') . '.csv', $headers, $rows);
}

$pageTitle = __('reports');
require_once __DIR__ . '/includes/header.php';
?>

<div class="tabs no-print">
  <?php
  $tabs = [
      'daily' => __('daily_sales_report'),
      'monthly' => __('monthly_sales_report'),
      'annual' => __('annual_sales_report'),
      'pnl' => __('profit_loss_report'),
      'purchases' => __('purchase_report'),
      'stock' => __('stock_report'),
      'best_selling' => __('best_selling_report'),
      'expenses' => __('expense_report'),
      'customers' => __('customer_report'),
      'employees' => __('employee_report'),
  ];
  foreach ($tabs as $tk => $tl): ?>
    <a class="tab-link <?= $tab===$tk?'active':'' ?>" href="reports.php?tab=<?= $tk ?>&from=<?= e($from) ?>&to=<?= e($to) ?>&branch_id=<?= $branchFilter ?>"><?= e($tl) ?></a>
  <?php endforeach; ?>
</div>

<div class="card no-print">
  <div class="card-body">
    <form method="get" class="toolbar mb-0">
      <input type="hidden" name="tab" value="<?= e($tab) ?>">
      <div class="toolbar-group">
        <?php if ($tab === 'monthly'): ?>
          <input type="number" name="year" class="form-control" style="width:110px;" value="<?= $year ?>">
        <?php elseif (!in_array($tab, ['annual','stock','customers'], true)): ?>
          <input type="date" name="from" class="form-control" style="width:150px;" value="<?= e($from) ?>">
          <input type="date" name="to" class="form-control" style="width:150px;" value="<?= e($to) ?>">
        <?php endif; ?>
        <?php if (is_admin()): ?>
          <select name="branch_id" class="form-select" style="width:200px;">
            <option value="0"><?= e(__('all_branches')) ?></option>
            <?php foreach ($branches as $br): ?>
              <option value="<?= (int)$br['id'] ?>" <?= $branchFilter===(int)$br['id']?'selected':'' ?>><?= e($br['name']) ?></option>
            <?php endforeach; ?>
          </select>
        <?php endif; ?>
        <button type="submit" class="btn btn-primary"><?= e(__('filter')) ?></button>
      </div>
      <div class="toolbar-group">
        <a href="reports.php?<?= e(http_build_query(array_merge($_GET, ['export'=>'csv']))) ?>" class="btn btn-outline"><?= e(__('export_csv')) ?></a>
        <button type="button" class="btn btn-outline" onclick="window.print()"><?= e(__('print')) ?></button>
      </div>
    </form>
  </div>
</div>

<?php if ($summaryCards): ?>
<div class="grid grid-<?= min(4, max(2, count($summaryCards))) ?> mb-3">
  <?php foreach ($summaryCards as $sc): ?>
    <div class="kpi-card">
      <div><div class="kpi-label"><?= e($sc[0]) ?></div><div class="kpi-value"><?= e((string)$sc[1]) ?></div></div>
      <div class="kpi-icon <?= e($sc[2]) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg></div>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-header"><h2 class="card-title"><?= e($title) ?></h2><span class="text-muted" style="font-size:12px;"><?= e(get_setting('shop_name')) ?></span></div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><?php foreach ($headers as $h): ?><th><?= e($h) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="<?= count($headers) ?>" class="text-center text-muted" style="padding:26px;"><?= e(__('no_data')) ?></td></tr>
      <?php else: foreach ($rows as $r): ?>
        <tr><?php foreach ($r as $cell): ?><td><?= e((string)$cell) ?></td><?php endforeach; ?></tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
