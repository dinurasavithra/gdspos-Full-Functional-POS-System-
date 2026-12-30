<?php
require_once __DIR__ . '/includes/init.php';
require_permission('sales');

$pdo = db();
$branchId = current_branch_id();
$userId = (int)current_user()['id'];

// Handle Cancel Sale & Return/Refund
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'cancel_sale') {
        $saleId = (int)$_POST['sale_id'];
        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT * FROM sales WHERE id = ? FOR UPDATE");
            $st->execute([$saleId]);
            $sale = $st->fetch();
            if (!$sale || $sale['status'] === 'cancelled') {
                throw new RuntimeException('Sale cannot be cancelled.');
            }
            if ($sale['status'] === 'completed' || $sale['status'] === 'partial_return') {
                $items = $pdo->prepare("SELECT * FROM sale_items WHERE sale_id = ?");
                $items->execute([$saleId]);
                foreach ($items->fetchAll() as $it) {
                    $remQty = (float)$it['quantity'] - (float)$it['returned_qty'];
                    if ($remQty > 0 && $it['product_id']) {
                        adjust_branch_stock((int)$sale['branch_id'], (int)$it['product_id'], $remQty, 'sale_return', $userId, (float)$it['cost_price'], 'cancel_sale', $saleId, 'Cancelled ' . $sale['invoice_no']);
                    }
                }
                if ($sale['customer_id'] && (float)$sale['due_amount'] > 0) {
                    $pdo->prepare("UPDATE customers SET outstanding_balance = GREATEST(0, outstanding_balance - ?) WHERE id = ?")
                        ->execute([(float)$sale['due_amount'], (int)$sale['customer_id']]);
                }
            }
            $pdo->prepare("UPDATE sales SET status = 'cancelled' WHERE id = ?")->execute([$saleId]);
            log_activity('cancel_sale', 'sales', 'Cancelled invoice ' . $sale['invoice_no']);
            $pdo->commit();
            set_flash('success', 'Sale cancelled and stock restored.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            set_flash('danger', $e->getMessage());
        }
        redirect('sales.php');
    }

    if ($action === 'process_return') {
        $saleId = (int)$_POST['sale_id'];
        $refundMethod = $_POST['refund_method'] ?? 'cash';
        $reason = trim($_POST['reason'] ?? '');
        $returnQtys = $_POST['return_qty'] ?? [];
        $restocks = $_POST['restock'] ?? [];

        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT * FROM sales WHERE id = ? FOR UPDATE");
            $st->execute([$saleId]);
            $sale = $st->fetch();
            if (!$sale || !in_array($sale['status'], ['completed', 'partial_return'], true)) {
                throw new RuntimeException('Sale is not eligible for return.');
            }

            $totalRefund = 0.0;
            $lines = [];
            foreach ($returnQtys as $saleItemId => $rQtyRaw) {
                $rQty = (float)$rQtyRaw;
                if ($rQty <= 0) continue;
                $is = $pdo->prepare("SELECT * FROM sale_items WHERE id = ? AND sale_id = ?");
                $is->execute([(int)$saleItemId, $saleId]);
                $si = $is->fetch();
                if (!$si) continue;
                $maxQty = (float)$si['quantity'] - (float)$si['returned_qty'];
                if ($rQty > $maxQty) $rQty = $maxQty;
                if ($rQty <= 0) continue;
                $perUnitRefund = (float)$si['line_total'] / max(0.0001, (float)$si['quantity']);
                $refundAmt = round($perUnitRefund * $rQty, 2);
                $totalRefund += $refundAmt;
                $lines[] = [
                    'si' => $si,
                    'qty' => $rQty,
                    'refund' => $refundAmt,
                    'restock' => isset($restocks[$saleItemId]) ? 1 : 0,
                ];
            }

            if (!$lines) {
                throw new RuntimeException('Please specify at least one item quantity to return.');
            }

            $retNo = generate_code('RET', 'sale_returns', 'return_no');
            $pdo->prepare("INSERT INTO sale_returns (return_no, sale_id, branch_id, customer_id, user_id, total_refund, refund_method, reason) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$retNo, $saleId, (int)$sale['branch_id'], $sale['customer_id'], $userId, $totalRefund, $refundMethod, $reason]);
            $retId = (int)$pdo->lastInsertId();

            foreach ($lines as $ln) {
                $si = $ln['si'];
                $pdo->prepare("INSERT INTO sale_return_items (return_id, sale_item_id, product_id, quantity, refund_amount, restock) VALUES (?, ?, ?, ?, ?, ?)")
                    ->execute([$retId, (int)$si['id'], $si['product_id'], $ln['qty'], $ln['refund'], $ln['restock']]);
                $pdo->prepare("UPDATE sale_items SET returned_qty = returned_qty + ? WHERE id = ?")->execute([$ln['qty'], (int)$si['id']]);
                if ($ln['restock'] && $si['product_id']) {
                    adjust_branch_stock((int)$sale['branch_id'], (int)$si['product_id'], $ln['qty'], 'sale_return', $userId, (float)$si['cost_price'], 'sale_return', $retId, 'Return ' . $retNo);
                }
            }

            // Update sale status
            $checkRem = $pdo->prepare("SELECT SUM(quantity - returned_qty) FROM sale_items WHERE sale_id = ?");
            $checkRem->execute([$saleId]);
            $newStatus = ((float)$checkRem->fetchColumn() <= 0.0001) ? 'returned' : 'partial_return';
            $pdo->prepare("UPDATE sales SET status = ? WHERE id = ?")->execute([$newStatus, $saleId]);

            log_activity('sale_return', 'sales', "Processed return $retNo for {$sale['invoice_no']} Refund: $totalRefund");
            $pdo->commit();
            set_flash('success', "Return $retNo processed! Refund: " . money($totalRefund));
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            set_flash('danger', $e->getMessage());
        }
        redirect('sales.php');
    }
}

// View return modal data if requested
$returnSale = null;
$returnSaleItems = [];
if (isset($_GET['return_id'])) {
    $rs = $pdo->prepare("SELECT * FROM sales WHERE id = ?");
    $rs->execute([(int)$_GET['return_id']]);
    $returnSale = $rs->fetch();
    if ($returnSale) {
        $ri = $pdo->prepare("SELECT * FROM sale_items WHERE sale_id = ?");
        $ri->execute([(int)$returnSale['id']]);
        $returnSaleItems = $ri->fetchAll();
    }
}

// Filters
$q = trim($_GET['q'] ?? '');
$statusFilter = $_GET['status'] ?? '';
$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-d');
$sql = "
    SELECT s.*, c.name AS customer_name, b.name AS branch_name, u.full_name AS cashier_name
    FROM sales s
    LEFT JOIN customers c ON c.id = s.customer_id
    LEFT JOIN branches b ON b.id = s.branch_id
    LEFT JOIN users u ON u.id = s.user_id
    WHERE DATE(s.created_at) BETWEEN ? AND ?
";
$params = [$from, $to];
if (!is_admin()) {
    $sql .= " AND s.branch_id = ?";
    $params[] = $branchId;
}
if ($statusFilter !== '') {
    $sql .= " AND s.status = ?";
    $params[] = $statusFilter;
}
if ($q !== '') {
    $sql .= " AND (s.invoice_no LIKE ? OR c.name LIKE ?)";
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
$sql .= " ORDER BY s.id DESC LIMIT 200";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$sales = $stmt->fetchAll();

// Recent returns
$returns = $pdo->query("
    SELECT sr.*, s.invoice_no, c.name AS customer_name, u.full_name AS user_name
    FROM sale_returns sr
    JOIN sales s ON s.id = sr.sale_id
    LEFT JOIN customers c ON c.id = sr.customer_id
    LEFT JOIN users u ON u.id = sr.user_id
    ORDER BY sr.id DESC LIMIT 50
")->fetchAll();

$pageTitle = __('sales');
require_once __DIR__ . '/includes/header.php';
?>

<div class="tabs">
  <button type="button" class="tab-link active" onclick="switchTab('sales','tab-list',this)"><?= e(__('sales')) ?></button>
  <button type="button" class="tab-link" onclick="switchTab('sales','tab-returns',this)"><?= e(__('sales_returns')) ?> (<?= count($returns) ?>)</button>
</div>

<div id="tab-list" data-tab-group="sales">
  <div class="card">
    <div class="card-body">
      <form method="get" class="toolbar mb-0">
        <div class="toolbar-group">
          <input type="text" name="q" class="form-control" style="width:200px;" placeholder="<?= e(__('invoice_no')) ?> / <?= e(__('customers')) ?>" value="<?= e($q) ?>">
          <input type="date" name="from" class="form-control" style="width:150px;" value="<?= e($from) ?>">
          <input type="date" name="to" class="form-control" style="width:150px;" value="<?= e($to) ?>">
          <select name="status" class="form-select" style="width:150px;">
            <option value=""><?= e(__('all')) ?> <?= e(__('status')) ?></option>
            <option value="completed" <?= $statusFilter==='completed'?'selected':'' ?>>Completed</option>
            <option value="held" <?= $statusFilter==='held'?'selected':'' ?>>Held</option>
            <option value="partial_return" <?= $statusFilter==='partial_return'?'selected':'' ?>>Partial Return</option>
            <option value="returned" <?= $statusFilter==='returned'?'selected':'' ?>>Returned</option>
            <option value="cancelled" <?= $statusFilter==='cancelled'?'selected':'' ?>>Cancelled</option>
          </select>
          <button type="submit" class="btn btn-primary"><?= e(__('filter')) ?></button>
        </div>
        <a href="pos.php" class="btn btn-success">+ <?= e(__('new_sale')) ?></a>
      </form>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th><?= e(__('invoice_no')) ?></th>
            <th><?= e(__('date')) ?></th>
            <th><?= e(__('branch')) ?></th>
            <th><?= e(__('customers')) ?></th>
            <th><?= e(__('payment_method')) ?></th>
            <th class="text-right"><?= e(__('total')) ?></th>
            <th class="text-right"><?= e(__('due')) ?></th>
            <th><?= e(__('status')) ?></th>
            <th class="text-right"><?= e(__('actions')) ?></th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$sales): ?>
          <tr><td colspan="9" class="text-center text-muted" style="padding:28px;"><?= e(__('no_data')) ?></td></tr>
        <?php else: foreach ($sales as $s): ?>
          <tr>
            <td class="fw-bold"><a href="receipt.php?id=<?= (int)$s['id'] ?>" target="_blank"><?= e($s['invoice_no']) ?></a></td>
            <td><?= e(date('Y-m-d H:i', strtotime($s['created_at']))) ?></td>
            <td><?= e($s['branch_name']) ?></td>
            <td><?= e($s['customer_name'] ?: __('walk_in_customer')) ?></td>
            <td><span class="badge badge-secondary"><?= e(strtoupper(str_replace('_',' ',$s['payment_method']))) ?></span></td>
            <td class="text-right fw-bold"><?= e(money($s['total_amount'])) ?></td>
            <td class="text-right <?= (float)$s['due_amount']>0?'text-danger fw-bold':'text-muted' ?>"><?= e(money($s['due_amount'])) ?></td>
            <td>
              <?php $bc = match($s['status']) { 'completed'=>'badge-success', 'held'=>'badge-warning', 'cancelled'=>'badge-danger', default=>'badge-info' }; ?>
              <span class="badge <?= $bc ?>"><?= e(ucfirst(str_replace('_',' ',$s['status']))) ?></span>
            </td>
            <td class="text-right" style="white-space:nowrap;">
              <a href="receipt.php?id=<?= (int)$s['id'] ?>" target="_blank" class="btn btn-outline btn-sm"><?= e(__('print')) ?></a>
              <?php if (in_array($s['status'], ['completed','partial_return'], true)): ?>
                <a href="sales.php?return_id=<?= (int)$s['id'] ?>" class="btn btn-warning btn-sm"><?= e(__('return_refund')) ?></a>
                <form method="post" style="display:inline;" onsubmit="return confirmBox(event, this, 'Cancel this sale and restore stock to inventory?', 'Cancel Sale', 'warning')">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="cancel_sale">
                  <input type="hidden" name="sale_id" value="<?= (int)$s['id'] ?>">
                  <button type="submit" class="btn btn-outline btn-sm text-danger"><?= e(__('cancel')) ?></button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div id="tab-returns" data-tab-group="sales" style="display:none;">
  <div class="card">
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Return No</th><th><?= e(__('invoice_no')) ?></th><th><?= e(__('customers')) ?></th><th>Method</th><th>Reason</th><th class="text-right">Refund</th><th><?= e(__('date')) ?></th></tr></thead>
        <tbody>
        <?php if (!$returns): ?>
          <tr><td colspan="7" class="text-center text-muted" style="padding:26px;"><?= e(__('no_data')) ?></td></tr>
        <?php else: foreach ($returns as $rt): ?>
          <tr>
            <td class="fw-bold"><?= e($rt['return_no']) ?></td>
            <td><?= e($rt['invoice_no']) ?></td>
            <td><?= e($rt['customer_name'] ?: __('walk_in_customer')) ?></td>
            <td><span class="badge badge-secondary"><?= e(strtoupper($rt['refund_method'])) ?></span></td>
            <td><?= e($rt['reason']) ?></td>
            <td class="text-right text-danger fw-bold"><?= e(money($rt['total_refund'])) ?></td>
            <td><?= e(date('Y-m-d H:i', strtotime($rt['created_at']))) ?></td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php if ($returnSale): ?>
<div class="modal-backdrop open" id="modal-return">
  <div class="modal modal-lg">
    <div class="modal-header">
      <h3 class="modal-title"><?= e(__('return_refund')) ?> — <?= e($returnSale['invoice_no']) ?></h3>
      <a href="sales.php" class="btn btn-ghost btn-sm">&times;</a>
    </div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="process_return">
      <input type="hidden" name="sale_id" value="<?= (int)$returnSale['id'] ?>">
      <div class="modal-body">
        <div class="table-wrap mb-3">
          <table class="table">
            <thead><tr><th>Product</th><th class="text-right">Sold</th><th class="text-right">Returned</th><th class="text-right">Return Qty</th><th class="text-center">Restock?</th></tr></thead>
            <tbody>
            <?php foreach ($returnSaleItems as $it): $rem = max(0, (float)$it['quantity'] - (float)$it['returned_qty']); ?>
              <tr>
                <td><?= e($it['product_name']) ?></td>
                <td class="text-right"><?= e(qty_fmt($it['quantity'])) ?></td>
                <td class="text-right"><?= e(qty_fmt($it['returned_qty'])) ?></td>
                <td class="text-right" style="width:120px;">
                  <input type="number" name="return_qty[<?= (int)$it['id'] ?>]" class="form-control" style="height:32px;" min="0" max="<?= e((string)$rem) ?>" step="any" value="0" <?= $rem<=0?'disabled':'' ?>>
                </td>
                <td class="text-center">
                  <input type="checkbox" name="restock[<?= (int)$it['id'] ?>]" value="1" checked <?= $rem<=0?'disabled':'' ?>>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="form-row">
          <div class="form-group mb-0">
            <label class="form-label">Refund Method</label>
            <select name="refund_method" class="form-select">
              <option value="cash"><?= e(__('cash')) ?></option>
              <option value="card"><?= e(__('card')) ?></option>
              <option value="bank_transfer"><?= e(__('bank_transfer')) ?></option>
              <option value="store_credit">Store Credit</option>
            </select>
          </div>
          <div class="form-group mb-0">
            <label class="form-label">Reason</label>
            <input type="text" name="reason" class="form-control" placeholder="Reason">
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <a href="sales.php" class="btn btn-outline"><?= e(__('cancel')) ?></a>
        <button type="submit" class="btn btn-danger">Confirm Refund</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
