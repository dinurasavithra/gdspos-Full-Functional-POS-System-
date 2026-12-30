<?php
require_once __DIR__ . '/includes/init.php';
require_permission('customers');

$pdo = db();
$branchId = current_branch_id();
$userId = (int)current_user()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save_customer') {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $address = trim($_POST['address'] ?? '');
            $disc = max(0, min(100, (float)($_POST['discount_percent'] ?? 0)));
            $credit = max(0, (float)($_POST['credit_limit'] ?? 0));
            $pts = max(0, (int)($_POST['loyalty_points'] ?? 0));
            $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
            if ($name === '') throw new RuntimeException('Name is required.');
            if ($id > 0) {
                $pdo->prepare("UPDATE customers SET name=?, phone=?, email=?, address=?, discount_percent=?, credit_limit=?, loyalty_points=?, status=? WHERE id=?")
                    ->execute([$name, $phone, $email, $address, $disc, $credit, $pts, $status, $id]);
                set_flash('success', __('updated_success'));
            } else {
                $code = generate_code('CUS', 'customers', 'code');
                $pdo->prepare("INSERT INTO customers (code, name, phone, email, address, discount_percent, credit_limit, loyalty_points, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)")
                    ->execute([$code, $name, $phone, $email, $address, $disc, $credit, $pts, $status]);
                set_flash('success', __('saved_success'));
            }
        } elseif ($action === 'receive_payment') {
            $cid = (int)$_POST['customer_id'];
            $amt = max(0.01, (float)$_POST['amount']);
            $method = $_POST['payment_method'] ?? 'cash';
            $ref = trim($_POST['reference_no'] ?? '');
            $notes = trim($_POST['notes'] ?? '');
            $pdo->beginTransaction();
            $pdo->prepare("INSERT INTO customer_payments (customer_id, branch_id, user_id, amount, payment_method, reference_no, notes) VALUES (?, ?, ?, ?, ?, ?, ?)")
                ->execute([$cid, $branchId, $userId, $amt, $method, $ref, $notes]);
            $pdo->prepare("UPDATE customers SET outstanding_balance = GREATEST(0, outstanding_balance - ?) WHERE id = ?")->execute([$amt, $cid]);
            log_activity('customer_payment', 'customers', "Received $amt from customer #$cid");
            $pdo->commit();
            set_flash('success', 'Payment received: ' . money($amt));
        } elseif ($action === 'delete_customer') {
            $cid = (int)$_POST['id'];
            if ($cid === 1) throw new RuntimeException('Cannot delete default Walk-in Customer.');
            $pdo->prepare("DELETE FROM customers WHERE id = ?")->execute([$cid]);
            set_flash('success', __('deleted_success'));
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        set_flash('danger', $e->getMessage());
    }
    redirect('customers.php');
}

$q = trim($_GET['q'] ?? '');
$sql = "
    SELECT c.*,
           (SELECT COUNT(*) FROM sales s WHERE s.customer_id = c.id AND s.status IN ('completed','partial_return')) AS order_count,
           (SELECT COALESCE(SUM(s.total_amount),0) FROM sales s WHERE s.customer_id = c.id AND s.status IN ('completed','partial_return')) AS total_spent
    FROM customers c
    WHERE 1=1
";
$params = [];
if ($q !== '') {
    $sql .= " AND (c.name LIKE ? OR c.phone LIKE ? OR c.code LIKE ? OR c.email LIKE ?)";
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
$sql .= " ORDER BY c.id ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$customers = $stmt->fetchAll();

$viewCust = null;
$viewSales = [];
$viewPayments = [];
if (isset($_GET['view'])) {
    $vid = (int)$_GET['view'];
    $vs = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
    $vs->execute([$vid]);
    $viewCust = $vs->fetch();
    if ($viewCust) {
        $ss = $pdo->prepare("SELECT * FROM sales WHERE customer_id = ? ORDER BY id DESC LIMIT 30");
        $ss->execute([$vid]);
        $viewSales = $ss->fetchAll();
        $ps = $pdo->prepare("SELECT * FROM customer_payments WHERE customer_id = ? ORDER BY id DESC LIMIT 30");
        $ps->execute([$vid]);
        $viewPayments = $ps->fetchAll();
    }
}

$pageTitle = __('customers');
require_once __DIR__ . '/includes/header.php';
?>

<div class="card">
  <div class="card-body">
    <form method="get" class="toolbar mb-0">
      <div class="toolbar-group">
        <input type="text" name="q" class="form-control" style="width:240px;" placeholder="<?= e(__('search')) ?> name, phone, code..." value="<?= e($q) ?>">
        <button type="submit" class="btn btn-outline"><?= e(__('search')) ?></button>
      </div>
      <button type="button" class="btn btn-primary" onclick="openCustModal(null)">+ <?= e(__('add_new')) ?></button>
    </form>
  </div>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr><th><?= e(__('code')) ?></th><th><?= e(__('name')) ?></th><th><?= e(__('phone')) ?></th><th class="text-right">Discount</th><th class="text-right">Loyalty Pts</th><th class="text-right">Spent</th><th class="text-right"><?= e(__('outstanding_balance')) ?></th><th class="text-right"><?= e(__('actions')) ?></th></tr>
      </thead>
      <tbody>
      <?php foreach ($customers as $c): ?>
        <tr>
          <td><code><?= e($c['code']) ?></code></td>
          <td class="fw-bold"><?= e($c['name']) ?><div class="text-muted" style="font-size:11px;"><?= e($c['email']) ?></div></td>
          <td><?= e($c['phone'] ?: '-') ?></td>
          <td class="text-right"><?= e(qty_fmt($c['discount_percent'])) ?>%</td>
          <td class="text-right"><span class="badge badge-info"><?= (int)$c['loyalty_points'] ?></span></td>
          <td class="text-right"><?= e(money($c['total_spent'])) ?></td>
          <td class="text-right <?= (float)$c['outstanding_balance']>0?'text-danger fw-bold':'text-muted' ?>"><?= e(money($c['outstanding_balance'])) ?></td>
          <td class="text-right" style="white-space:nowrap;">
            <a href="customers.php?view=<?= (int)$c['id'] ?>" class="btn btn-outline btn-sm">History</a>
            <?php if ((float)$c['outstanding_balance'] > 0): ?>
              <button type="button" class="btn btn-success btn-sm" onclick="openCustPay(<?= (int)$c['id'] ?>,'<?= e(addslashes($c['name'])) ?>',<?= (float)$c['outstanding_balance'] ?>)">Pay</button>
            <?php endif; ?>
            <button type="button" class="btn btn-outline btn-sm" onclick='openCustModal(<?= json_encode($c, JSON_HEX_APOS|JSON_UNESCAPED_UNICODE) ?>)'><?= e(__('edit')) ?></button>
            <?php if ((int)$c['id'] > 1): ?>
            <form method="post" style="display:inline;" onsubmit="return confirmBox(event, this, '<?= e(__('confirm_delete')) ?>', 'Delete Customer', 'delete')">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete_customer">
              <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
              <button type="submit" class="btn btn-ghost btn-sm text-danger">&times;</button>
            </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Add/Edit Customer Modal -->
<div class="modal-backdrop" id="modal-cust">
  <div class="modal">
    <div class="modal-header"><h3 class="modal-title" id="cust-modal-title"><?= e(__('add_new')) ?></h3><button type="button" class="btn btn-ghost btn-sm" onclick="closeModal('modal-cust')">&times;</button></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_customer">
      <input type="hidden" name="id" id="c-id" value="0">
      <div class="modal-body">
        <div class="form-row">
          <div class="form-group"><label class="form-label"><?= e(__('name')) ?> *</label><input type="text" name="name" id="c-name" class="form-control" required></div>
          <div class="form-group"><label class="form-label"><?= e(__('phone')) ?></label><input type="text" name="phone" id="c-phone" class="form-control"></div>
        </div>
        <div class="form-row">
          <div class="form-group"><label class="form-label"><?= e(__('email')) ?></label><input type="email" name="email" id="c-email" class="form-control"></div>
          <div class="form-group"><label class="form-label"><?= e(__('status')) ?></label><select name="status" id="c-status" class="form-select"><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
        </div>
        <div class="form-group"><label class="form-label"><?= e(__('address')) ?></label><input type="text" name="address" id="c-addr" class="form-control"></div>
        <div class="form-row-3">
          <div class="form-group"><label class="form-label"><?= e(__('customer_discount')) ?></label><input type="number" step="0.01" min="0" max="100" name="discount_percent" id="c-disc" class="form-control" value="0"></div>
          <div class="form-group"><label class="form-label"><?= e(__('credit_limit')) ?></label><input type="number" step="0.01" min="0" name="credit_limit" id="c-credit" class="form-control" value="0"></div>
          <div class="form-group"><label class="form-label"><?= e(__('loyalty_points')) ?></label><input type="number" min="0" name="loyalty_points" id="c-pts" class="form-control" value="0"></div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline" onclick="closeModal('modal-cust')"><?= e(__('cancel')) ?></button><button type="submit" class="btn btn-primary"><?= e(__('save')) ?></button></div>
    </form>
  </div>
</div>

<!-- Receive Payment Modal -->
<div class="modal-backdrop" id="modal-cust-pay">
  <div class="modal modal-sm">
    <div class="modal-header"><h3 class="modal-title" id="cp-title">Receive Payment</h3><button type="button" class="btn btn-ghost btn-sm" onclick="closeModal('modal-cust-pay')">&times;</button></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="receive_payment">
      <input type="hidden" name="customer_id" id="cp-cid">
      <div class="modal-body">
        <div class="form-group"><label class="form-label"><?= e(__('amount')) ?></label><input type="number" step="0.01" name="amount" id="cp-amt" class="form-control" required></div>
        <div class="form-group"><label class="form-label"><?= e(__('payment_method')) ?></label><select name="payment_method" class="form-select"><option value="cash">Cash</option><option value="card">Card</option><option value="bank_transfer">Bank Transfer</option></select></div>
        <div class="form-group"><label class="form-label">Reference No</label><input type="text" name="reference_no" class="form-control"></div>
        <div class="form-group mb-0"><label class="form-label"><?= e(__('notes')) ?></label><input type="text" name="notes" class="form-control"></div>
      </div>
      <div class="modal-footer"><button type="submit" class="btn btn-success"><?= e(__('save')) ?></button></div>
    </form>
  </div>
</div>

<?php if ($viewCust): ?>
<div class="modal-backdrop open">
  <div class="modal modal-lg">
    <div class="modal-header"><h3 class="modal-title"><?= e($viewCust['name']) ?> — <?= e(__('purchase_history')) ?></h3><a href="customers.php" class="btn btn-ghost btn-sm">&times;</a></div>
    <div class="modal-body">
      <div class="grid grid-3 mb-3">
        <div class="kpi-card"><div><div class="kpi-label">Loyalty Points</div><div class="kpi-value"><?= (int)$viewCust['loyalty_points'] ?></div></div></div>
        <div class="kpi-card"><div><div class="kpi-label">Discount</div><div class="kpi-value"><?= e(qty_fmt($viewCust['discount_percent'])) ?>%</div></div></div>
        <div class="kpi-card"><div><div class="kpi-label">Outstanding</div><div class="kpi-value text-danger"><?= e(money($viewCust['outstanding_balance'])) ?></div></div></div>
      </div>
      <h4>Recent Invoices</h4>
      <table class="table mb-3">
        <thead><tr><th>Invoice</th><th>Date</th><th>Status</th><th class="text-right">Total</th><th class="text-right">Due</th></tr></thead>
        <tbody>
        <?php if (!$viewSales): ?><tr><td colspan="5" class="text-muted text-center">No purchases yet.</td></tr>
        <?php else: foreach ($viewSales as $vs): ?>
          <tr><td><a href="receipt.php?id=<?= (int)$vs['id'] ?>" target="_blank"><?= e($vs['invoice_no']) ?></a></td><td><?= e(date('Y-m-d', strtotime($vs['created_at']))) ?></td><td><?= e($vs['status']) ?></td><td class="text-right fw-bold"><?= e(money($vs['total_amount'])) ?></td><td class="text-right text-danger"><?= e(money($vs['due_amount'])) ?></td></tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
      <h4><?= e(__('payment_history')) ?></h4>
      <table class="table">
        <thead><tr><th>Date</th><th>Method</th><th>Ref</th><th class="text-right">Amount</th></tr></thead>
        <tbody>
        <?php if (!$viewPayments): ?><tr><td colspan="4" class="text-muted text-center">No payments recorded.</td></tr>
        <?php else: foreach ($viewPayments as $vp): ?>
          <tr><td><?= e(date('Y-m-d H:i', strtotime($vp['paid_at']))) ?></td><td><?= e(strtoupper($vp['payment_method'])) ?></td><td><?= e($vp['reference_no']) ?></td><td class="text-right text-success fw-bold"><?= e(money($vp['amount'])) ?></td></tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
function openCustModal(c) {
  document.getElementById('cust-modal-title').textContent = c ? 'Edit Customer' : 'Add Customer';
  document.getElementById('c-id').value = c ? c.id : 0;
  document.getElementById('c-name').value = c ? c.name : '';
  document.getElementById('c-phone').value = c ? (c.phone || '') : '';
  document.getElementById('c-email').value = c ? (c.email || '') : '';
  document.getElementById('c-addr').value = c ? (c.address || '') : '';
  document.getElementById('c-disc').value = c ? c.discount_percent : 0;
  document.getElementById('c-credit').value = c ? c.credit_limit : 0;
  document.getElementById('c-pts').value = c ? c.loyalty_points : 0;
  document.getElementById('c-status').value = c ? c.status : 'active';
  openModal('modal-cust');
}
function openCustPay(id, name, due) {
  document.getElementById('cp-cid').value = id;
  document.getElementById('cp-title').textContent = 'Receive Payment — ' + name;
  document.getElementById('cp-amt').value = due.toFixed(2);
  openModal('modal-cust-pay');
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
