<?php
require_once __DIR__ . '/includes/init.php';
require_permission('purchases');

$pdo = db();
$branchId = current_branch_id();
$userId = (int)current_user()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'create_purchase') {
            $supplierId = (int)$_POST['supplier_id'];
            $invoiceNo = trim($_POST['invoice_no'] ?? '');
            $purchaseDate = $_POST['purchase_date'] ?: date('Y-m-d');
            $orderStatus = in_array($_POST['order_status'] ?? 'received', ['ordered','received'], true) ? $_POST['order_status'] : 'received';
            $discount = max(0, (float)($_POST['discount_amount'] ?? 0));
            $tax = max(0, (float)($_POST['tax_amount'] ?? 0));
            $shipping = max(0, (float)($_POST['shipping_cost'] ?? 0));
            $paidNow = max(0, (float)($_POST['paid_amount'] ?? 0));
            $notes = trim($_POST['notes'] ?? '');
            $pIds = $_POST['product_id'] ?? [];
            $qtys = $_POST['qty'] ?? [];
            $costs = $_POST['unit_cost'] ?? [];

            $pdo->beginTransaction();
            $subtotal = 0;
            $lines = [];
            foreach ($pIds as $i => $pidRaw) {
                $pid = (int)$pidRaw;
                $q = (float)($qtys[$i] ?? 0);
                $c = (float)($costs[$i] ?? 0);
                if ($pid <= 0 || $q <= 0) continue;
                $lt = round($q * $c, 2);
                $subtotal += $lt;
                $lines[] = ['pid' => $pid, 'qty' => $q, 'cost' => $c, 'total' => $lt];
            }
            if (!$lines) throw new RuntimeException('Add at least one product line.');

            $grand = max(0, round($subtotal - $discount + $tax + $shipping, 2));
            $paid = min($grand, $paidNow);
            $due = max(0, round($grand - $paid, 2));
            $payStatus = $due <= 0.01 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid');
            $poNo = generate_code(get_setting('po_prefix', 'PO'), 'purchases', 'po_no');

            $pdo->prepare("
                INSERT INTO purchases (po_no, invoice_no, branch_id, supplier_id, user_id, subtotal, discount_amount, tax_amount, shipping_cost, total_amount, paid_amount, due_amount, payment_status, order_status, notes, purchase_date, received_date)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ")->execute([$poNo, $invoiceNo, $branchId, $supplierId, $userId, $subtotal, $discount, $tax, $shipping, $grand, $paid, $due, $payStatus, $orderStatus, $notes, $purchaseDate, $orderStatus==='received'?$purchaseDate:null]);
            $purId = (int)$pdo->lastInsertId();

            foreach ($lines as $ln) {
                $recQty = $orderStatus === 'received' ? $ln['qty'] : 0;
                $pdo->prepare("INSERT INTO purchase_items (purchase_id, product_id, quantity, received_qty, unit_cost, line_total) VALUES (?, ?, ?, ?, ?, ?)")
                    ->execute([$purId, $ln['pid'], $ln['qty'], $recQty, $ln['cost'], $ln['total']]);
                if ($orderStatus === 'received') {
                    adjust_branch_stock($branchId, $ln['pid'], $ln['qty'], 'purchase', $userId, $ln['cost'], 'purchase', $purId, "Purchase $poNo");
                    $pdo->prepare("UPDATE products SET cost_price = ? WHERE id = ?")->execute([$ln['cost'], $ln['pid']]);
                }
            }

            if ($paid > 0) {
                $pdo->prepare("INSERT INTO supplier_payments (supplier_id, purchase_id, branch_id, user_id, amount, payment_method, notes) VALUES (?, ?, ?, ?, ?, ?, ?)")
                    ->execute([$supplierId, $purId, $branchId, $userId, $paid, $_POST['payment_method'] ?? 'bank_transfer', "Initial payment for $poNo"]);
            }
            if ($due > 0) {
                $pdo->prepare("UPDATE suppliers SET outstanding_balance = outstanding_balance + ? WHERE id = ?")->execute([$due, $supplierId]);
            }

            log_activity('create', 'purchases', "Created purchase $poNo Total: $grand");
            $pdo->commit();
            set_flash('success', "Purchase $poNo created successfully!");
        } elseif ($action === 'receive_po') {
            $purId = (int)$_POST['purchase_id'];
            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT * FROM purchases WHERE id = ? FOR UPDATE");
            $st->execute([$purId]);
            $pur = $st->fetch();
            if (!$pur || $pur['order_status'] === 'received') throw new RuntimeException('Already received.');
            $items = $pdo->prepare("SELECT * FROM purchase_items WHERE purchase_id = ?");
            $items->execute([$purId]);
            foreach ($items->fetchAll() as $it) {
                $rem = (float)$it['quantity'] - (float)$it['received_qty'];
                if ($rem > 0) {
                    adjust_branch_stock((int)$pur['branch_id'], (int)$it['product_id'], $rem, 'purchase', $userId, (float)$it['unit_cost'], 'purchase', $purId, "Received {$pur['po_no']}");
                    $pdo->prepare("UPDATE purchase_items SET received_qty = quantity WHERE id = ?")->execute([(int)$it['id']]);
                }
            }
            $pdo->prepare("UPDATE purchases SET order_status = 'received', received_date = CURDATE() WHERE id = ?")->execute([$purId]);
            log_activity('receive_po', 'purchases', "Received PO {$pur['po_no']}");
            $pdo->commit();
            set_flash('success', "Stock received for {$pur['po_no']}!");
        } elseif ($action === 'add_payment') {
            $purId = (int)$_POST['purchase_id'];
            $amt = max(0.01, (float)$_POST['amount']);
            $method = $_POST['payment_method'] ?? 'bank_transfer';
            $ref = trim($_POST['reference_no'] ?? '');
            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT * FROM purchases WHERE id = ? FOR UPDATE");
            $st->execute([$purId]);
            $pur = $st->fetch();
            if (!$pur) throw new RuntimeException('Purchase not found.');
            $pay = min($amt, (float)$pur['due_amount']);
            $newPaid = (float)$pur['paid_amount'] + $pay;
            $newDue = max(0, (float)$pur['total_amount'] - $newPaid);
            $ps = $newDue <= 0.01 ? 'paid' : 'partial';
            $pdo->prepare("UPDATE purchases SET paid_amount=?, due_amount=?, payment_status=? WHERE id=?")->execute([$newPaid, $newDue, $ps, $purId]);
            $pdo->prepare("INSERT INTO supplier_payments (supplier_id, purchase_id, branch_id, user_id, amount, payment_method, reference_no) VALUES (?, ?, ?, ?, ?, ?, ?)")
                ->execute([(int)$pur['supplier_id'], $purId, (int)$pur['branch_id'], $userId, $pay, $method, $ref]);
            $pdo->prepare("UPDATE suppliers SET outstanding_balance = GREATEST(0, outstanding_balance - ?) WHERE id = ?")->execute([$pay, (int)$pur['supplier_id']]);
            $pdo->commit();
            set_flash('success', 'Payment recorded: ' . money($pay));
        } elseif ($action === 'return_purchase') {
            $purId = (int)$_POST['purchase_id'];
            $pid = (int)$_POST['product_id'];
            $qty = max(0.001, (float)$_POST['quantity']);
            $reason = trim($_POST['reason'] ?? '');
            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT * FROM purchases WHERE id = ? FOR UPDATE");
            $st->execute([$purId]);
            $pur = $st->fetch();
            $pi = $pdo->prepare("SELECT * FROM purchase_items WHERE purchase_id=? AND product_id=? LIMIT 1");
            $pi->execute([$purId, $pid]);
            $item = $pi->fetch();
            if (!$pur || !$item) throw new RuntimeException('Item not found on this purchase.');
            $unitCost = (float)$item['unit_cost'];
            $amt = round($qty * $unitCost, 2);
            $retNo = generate_code('PRT', 'purchase_returns', 'return_no');
            $pdo->prepare("INSERT INTO purchase_returns (return_no, purchase_id, branch_id, supplier_id, user_id, total_amount, reason) VALUES (?, ?, ?, ?, ?, ?, ?)")
                ->execute([$retNo, $purId, (int)$pur['branch_id'], (int)$pur['supplier_id'], $userId, $amt, $reason]);
            $retId = (int)$pdo->lastInsertId();
            $pdo->prepare("INSERT INTO purchase_return_items (return_id, purchase_item_id, product_id, quantity, unit_cost, line_total) VALUES (?, ?, ?, ?, ?, ?)")
                ->execute([$retId, (int)$item['id'], $pid, $qty, $unitCost, $amt]);
            $pdo->prepare("UPDATE purchase_items SET returned_qty = returned_qty + ? WHERE id = ?")->execute([$qty, (int)$item['id']]);
            adjust_branch_stock((int)$pur['branch_id'], $pid, -$qty, 'purchase_return', $userId, $unitCost, 'purchase_return', $retId, "Purchase return $retNo");
            $pdo->commit();
            set_flash('success', "Purchase return $retNo saved.");
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        set_flash('danger', $e->getMessage());
    }
    redirect('purchases.php');
}

$suppliers = $pdo->query("SELECT * FROM suppliers WHERE status='active' ORDER BY name ASC")->fetchAll();
$products = $pdo->query("SELECT id, sku, name, cost_price FROM products WHERE status='active' ORDER BY name ASC")->fetchAll();
$purchases = $pdo->query("
    SELECT pu.*, s.name AS supplier_name, s.company_name, b.name AS branch_name
    FROM purchases pu
    JOIN suppliers s ON s.id = pu.supplier_id
    JOIN branches b ON b.id = pu.branch_id
    ORDER BY pu.id DESC LIMIT 100
")->fetchAll();

$purReturns = $pdo->query("
    SELECT pr.*, pu.po_no, s.name AS supplier_name
    FROM purchase_returns pr
    JOIN purchases pu ON pu.id = pr.purchase_id
    JOIN suppliers s ON s.id = pr.supplier_id
    ORDER BY pr.id DESC LIMIT 50
")->fetchAll();

$pageTitle = __('purchases');
require_once __DIR__ . '/includes/header.php';
?>

<div class="toolbar">
  <div class="tabs mb-0" style="border:none;">
    <button type="button" class="tab-link active" onclick="switchTab('pur','t-pur-list',this)"><?= e(__('purchase_orders')) ?></button>
    <button type="button" class="tab-link" onclick="switchTab('pur','t-pur-ret',this)"><?= e(__('purchase_return')) ?></button>
  </div>
  <button type="button" class="btn btn-primary" onclick="openModal('modal-new-po')">+ <?= e(__('new_purchase')) ?></button>
</div>

<div id="t-pur-list" data-tab-group="pur">
  <div class="card">
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th><?= e(__('po_no')) ?></th><th>Invoice</th><th><?= e(__('supplier')) ?></th><th><?= e(__('branch')) ?></th><th><?= e(__('date')) ?></th><th class="text-right"><?= e(__('total')) ?></th><th class="text-right"><?= e(__('due')) ?></th><th>Stock</th><th>Payment</th><th class="text-right"><?= e(__('actions')) ?></th></tr></thead>
        <tbody>
        <?php if (!$purchases): ?>
          <tr><td colspan="10" class="text-center text-muted" style="padding:26px;"><?= e(__('no_data')) ?></td></tr>
        <?php else: foreach ($purchases as $pu): ?>
          <tr>
            <td class="fw-bold"><?= e($pu['po_no']) ?></td>
            <td><?= e($pu['invoice_no'] ?: '-') ?></td>
            <td><?= e($pu['supplier_name']) ?><div class="text-muted" style="font-size:11px;"><?= e($pu['company_name']) ?></div></td>
            <td><?= e($pu['branch_name']) ?></td>
            <td><?= e($pu['purchase_date']) ?></td>
            <td class="text-right fw-bold"><?= e(money($pu['total_amount'])) ?></td>
            <td class="text-right <?= (float)$pu['due_amount']>0?'text-danger fw-bold':'text-muted' ?>"><?= e(money($pu['due_amount'])) ?></td>
            <td><span class="badge <?= $pu['order_status']==='received'?'badge-success':'badge-warning' ?>"><?= e(ucfirst($pu['order_status'])) ?></span></td>
            <td><span class="badge <?= $pu['payment_status']==='paid'?'badge-success':($pu['payment_status']==='partial'?'badge-warning':'badge-danger') ?>"><?= e(ucfirst($pu['payment_status'])) ?></span></td>
            <td class="text-right" style="white-space:nowrap;">
              <?php if ($pu['order_status'] !== 'received'): ?>
                <form method="post" style="display:inline;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="receive_po">
                  <input type="hidden" name="purchase_id" value="<?= (int)$pu['id'] ?>">
                  <button type="submit" class="btn btn-success btn-sm"><?= e(__('receive_stock')) ?></button>
                </form>
              <?php endif; ?>
              <?php if ((float)$pu['due_amount'] > 0): ?>
                <button type="button" class="btn btn-outline btn-sm" onclick="openPayPo(<?= (int)$pu['id'] ?>, '<?= e($pu['po_no']) ?>', <?= (float)$pu['due_amount'] ?>)">Pay</button>
              <?php endif; ?>
              <button type="button" class="btn btn-outline btn-sm" onclick="openReturnPo(<?= (int)$pu['id'] ?>, '<?= e($pu['po_no']) ?>')">Return</button>
            </td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div id="t-pur-ret" data-tab-group="pur" style="display:none;">
  <div class="card">
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Return No</th><th><?= e(__('po_no')) ?></th><th><?= e(__('supplier')) ?></th><th>Reason</th><th class="text-right"><?= e(__('amount')) ?></th><th><?= e(__('date')) ?></th></tr></thead>
        <tbody>
        <?php if (!$purReturns): ?>
          <tr><td colspan="6" class="text-center text-muted" style="padding:26px;"><?= e(__('no_data')) ?></td></tr>
        <?php else: foreach ($purReturns as $pr): ?>
          <tr>
            <td class="fw-bold"><?= e($pr['return_no']) ?></td>
            <td><?= e($pr['po_no']) ?></td>
            <td><?= e($pr['supplier_name']) ?></td>
            <td><?= e($pr['reason']) ?></td>
            <td class="text-right fw-bold"><?= e(money($pr['total_amount'])) ?></td>
            <td><?= e(date('Y-m-d', strtotime($pr['created_at']))) ?></td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- New Purchase Modal -->
<div class="modal-backdrop" id="modal-new-po">
  <div class="modal modal-lg">
    <div class="modal-header">
      <h3 class="modal-title"><?= e(__('new_purchase')) ?></h3>
      <button type="button" class="btn btn-ghost btn-sm" onclick="closeModal('modal-new-po')">&times;</button>
    </div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create_purchase">
      <div class="modal-body">
        <div class="form-row-3">
          <div class="form-group"><label class="form-label"><?= e(__('supplier')) ?> *</label>
            <select name="supplier_id" class="form-select" required>
              <?php foreach ($suppliers as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?> — <?= e($s['company_name']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="form-group"><label class="form-label">Supplier Invoice No</label><input type="text" name="invoice_no" class="form-control"></div>
          <div class="form-group"><label class="form-label"><?= e(__('date')) ?></label><input type="date" name="purchase_date" class="form-control" value="<?= date('Y-m-d') ?>"></div>
        </div>
        <div id="po-lines">
          <div class="form-row-3 po-line mb-2">
            <select name="product_id[]" class="form-select" onchange="setLineCost(this)">
              <?php foreach ($products as $p): ?><option value="<?= (int)$p['id'] ?>" data-cost="<?= (float)$p['cost_price'] ?>"><?= e($p['sku']) ?> — <?= e($p['name']) ?></option><?php endforeach; ?>
            </select>
            <input type="number" name="qty[]" class="form-control" step="0.001" min="0.001" value="10" placeholder="Qty">
            <input type="number" name="unit_cost[]" class="form-control" step="0.01" min="0" value="<?= (float)($products[0]['cost_price'] ?? 0) ?>" placeholder="Unit Cost">
          </div>
        </div>
        <button type="button" class="btn btn-outline btn-sm mb-3" onclick="addPoLine()">+ Add Item Row</button>
        <div class="form-row-3">
          <div class="form-group"><label class="form-label"><?= e(__('discount')) ?></label><input type="number" step="0.01" name="discount_amount" class="form-control" value="0"></div>
          <div class="form-group"><label class="form-label"><?= e(__('tax')) ?></label><input type="number" step="0.01" name="tax_amount" class="form-control" value="0"></div>
          <div class="form-group"><label class="form-label"><?= e(__('shipping_cost')) ?></label><input type="number" step="0.01" name="shipping_cost" class="form-control" value="0"></div>
        </div>
        <div class="form-row-3">
          <div class="form-group"><label class="form-label"><?= e(__('order_status')) ?></label>
            <select name="order_status" class="form-select"><option value="received">Received (Add Stock Now)</option><option value="ordered">Ordered (Pending Delivery)</option></select>
          </div>
          <div class="form-group"><label class="form-label"><?= e(__('paid')) ?> Now</label><input type="number" step="0.01" name="paid_amount" class="form-control" value="0"></div>
          <div class="form-group"><label class="form-label"><?= e(__('payment_method')) ?></label>
            <select name="payment_method" class="form-select"><option value="bank_transfer"><?= e(__('bank_transfer')) ?></option><option value="cash"><?= e(__('cash')) ?></option><option value="card"><?= e(__('card')) ?></option></select>
          </div>
        </div>
        <div class="form-group mb-0"><label class="form-label"><?= e(__('notes')) ?></label><input type="text" name="notes" class="form-control"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" onclick="closeModal('modal-new-po')"><?= e(__('cancel')) ?></button>
        <button type="submit" class="btn btn-primary"><?= e(__('save')) ?></button>
      </div>
    </form>
  </div>
</div>

<!-- PO Payment Modal -->
<div class="modal-backdrop" id="modal-po-pay">
  <div class="modal modal-sm">
    <div class="modal-header"><h3 class="modal-title" id="po-pay-title">Record Payment</h3><button type="button" class="btn btn-ghost btn-sm" onclick="closeModal('modal-po-pay')">&times;</button></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_payment">
      <input type="hidden" name="purchase_id" id="po-pay-id">
      <div class="modal-body">
        <div class="form-group"><label class="form-label"><?= e(__('amount')) ?></label><input type="number" step="0.01" name="amount" id="po-pay-amt" class="form-control" required></div>
        <div class="form-group"><label class="form-label"><?= e(__('payment_method')) ?></label><select name="payment_method" class="form-select"><option value="bank_transfer">Bank Transfer</option><option value="cash">Cash</option><option value="cheque">Cheque</option></select></div>
        <div class="form-group mb-0"><label class="form-label">Reference No</label><input type="text" name="reference_no" class="form-control"></div>
      </div>
      <div class="modal-footer"><button type="submit" class="btn btn-success"><?= e(__('save')) ?></button></div>
    </form>
  </div>
</div>

<!-- PO Return Modal -->
<div class="modal-backdrop" id="modal-po-ret">
  <div class="modal modal-sm">
    <div class="modal-header"><h3 class="modal-title" id="po-ret-title">Purchase Return</h3><button type="button" class="btn btn-ghost btn-sm" onclick="closeModal('modal-po-ret')">&times;</button></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="return_purchase">
      <input type="hidden" name="purchase_id" id="po-ret-id">
      <div class="modal-body">
        <div class="form-group"><label class="form-label"><?= e(__('products')) ?></label>
          <select name="product_id" class="form-select">
            <?php foreach ($products as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['sku']) ?> — <?= e($p['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="form-group"><label class="form-label"><?= e(__('quantity')) ?></label><input type="number" step="0.001" min="0.001" name="quantity" class="form-control" value="1" required></div>
        <div class="form-group mb-0"><label class="form-label">Reason</label><input type="text" name="reason" class="form-control"></div>
      </div>
      <div class="modal-footer"><button type="submit" class="btn btn-danger">Submit Return</button></div>
    </form>
  </div>
</div>

<script>
function setLineCost(sel) {
  const cost = sel.options[sel.selectedIndex].getAttribute('data-cost') || 0;
  sel.parentElement.querySelector('input[name="unit_cost[]"]').value = cost;
}
function addPoLine() {
  const wrap = document.getElementById('po-lines');
  const clone = wrap.querySelector('.po-line').cloneNode(true);
  clone.querySelector('input[name="qty[]"]').value = 1;
  wrap.appendChild(clone);
}
function openPayPo(id, poNo, due) {
  document.getElementById('po-pay-id').value = id;
  document.getElementById('po-pay-title').textContent = 'Pay ' + poNo;
  document.getElementById('po-pay-amt').value = due.toFixed(2);
  openModal('modal-po-pay');
}
function openReturnPo(id, poNo) {
  document.getElementById('po-ret-id').value = id;
  document.getElementById('po-ret-title').textContent = 'Return ' + poNo;
  openModal('modal-po-ret');
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
