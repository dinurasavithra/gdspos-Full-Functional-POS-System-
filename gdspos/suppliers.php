<?php
require_once __DIR__ . '/includes/init.php';
require_permission('suppliers');

$pdo = db();
$branchId = current_branch_id();
$userId = (int)current_user()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save_supplier') {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $company = trim($_POST['company_name'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $address = trim($_POST['address'] ?? '');
            $taxNo = trim($_POST['tax_no'] ?? '');
            if ($name === '') throw new RuntimeException('Supplier name is required.');
            if ($id > 0) {
                $pdo->prepare("UPDATE suppliers SET name=?, company_name=?, phone=?, email=?, address=?, tax_no=? WHERE id=?")
                    ->execute([$name, $company, $phone, $email, $address, $taxNo, $id]);
                set_flash('success', __('updated_success'));
            } else {
                $code = generate_code('SUP', 'suppliers', 'code');
                $pdo->prepare("INSERT INTO suppliers (code, name, company_name, phone, email, address, tax_no) VALUES (?, ?, ?, ?, ?, ?, ?)")
                    ->execute([$code, $name, $company, $phone, $email, $address, $taxNo]);
                set_flash('success', __('saved_success'));
            }
        } elseif ($action === 'pay_supplier') {
            $sid = (int)$_POST['supplier_id'];
            $amt = max(0.01, (float)$_POST['amount']);
            $method = $_POST['payment_method'] ?? 'bank_transfer';
            $ref = trim($_POST['reference_no'] ?? '');
            $pdo->beginTransaction();
            $pdo->prepare("INSERT INTO supplier_payments (supplier_id, branch_id, user_id, amount, payment_method, reference_no) VALUES (?, ?, ?, ?, ?, ?)")
                ->execute([$sid, $branchId, $userId, $amt, $method, $ref]);
            $pdo->prepare("UPDATE suppliers SET outstanding_balance = GREATEST(0, outstanding_balance - ?) WHERE id = ?")->execute([$amt, $sid]);
            $pdo->commit();
            set_flash('success', 'Supplier payment recorded: ' . money($amt));
        } elseif ($action === 'delete_supplier') {
            $pdo->prepare("DELETE FROM suppliers WHERE id = ?")->execute([(int)$_POST['id']]);
            set_flash('success', __('deleted_success'));
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        set_flash('danger', $e->getMessage());
    }
    redirect('suppliers.php');
}

$suppliers = $pdo->query("
    SELECT s.*,
           (SELECT COUNT(*) FROM purchases p WHERE p.supplier_id = s.id) AS po_count,
           (SELECT COALESCE(SUM(p.total_amount),0) FROM purchases p WHERE p.supplier_id = s.id) AS total_purchased
    FROM suppliers s ORDER BY s.id DESC
")->fetchAll();

$payments = $pdo->query("
    SELECT sp.*, s.name AS supplier_name, s.company_name
    FROM supplier_payments sp
    JOIN suppliers s ON s.id = sp.supplier_id
    ORDER BY sp.id DESC LIMIT 50
")->fetchAll();

$pageTitle = __('suppliers');
require_once __DIR__ . '/includes/header.php';
?>

<div class="toolbar">
  <div class="tabs mb-0" style="border:none;">
    <button type="button" class="tab-link active" onclick="switchTab('sup','t-sup-list',this)"><?= e(__('suppliers')) ?></button>
    <button type="button" class="tab-link" onclick="switchTab('sup','t-sup-pay',this)"><?= e(__('payment_history')) ?></button>
  </div>
  <button type="button" class="btn btn-primary" onclick="openSupModal(null)">+ <?= e(__('add_new')) ?></button>
</div>

<div id="t-sup-list" data-tab-group="sup">
  <div class="card">
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th><?= e(__('code')) ?></th><th><?= e(__('name')) ?></th><th><?= e(__('company_name')) ?></th><th><?= e(__('phone')) ?></th><th class="text-right">Orders</th><th class="text-right">Total Purchased</th><th class="text-right"><?= e(__('outstanding_balance')) ?></th><th class="text-right"><?= e(__('actions')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($suppliers as $s): ?>
          <tr>
            <td><code><?= e($s['code']) ?></code></td>
            <td class="fw-bold"><?= e($s['name']) ?><div class="text-muted" style="font-size:11px;"><?= e($s['email']) ?></div></td>
            <td><?= e($s['company_name']) ?></td>
            <td><?= e($s['phone']) ?></td>
            <td class="text-right"><?= (int)$s['po_count'] ?></td>
            <td class="text-right"><?= e(money($s['total_purchased'])) ?></td>
            <td class="text-right <?= (float)$s['outstanding_balance']>0?'text-danger fw-bold':'text-muted' ?>"><?= e(money($s['outstanding_balance'])) ?></td>
            <td class="text-right" style="white-space:nowrap;">
              <?php if ((float)$s['outstanding_balance'] > 0): ?>
                <button type="button" class="btn btn-success btn-sm" onclick="openSupPay(<?= (int)$s['id'] ?>,'<?= e(addslashes($s['name'])) ?>',<?= (float)$s['outstanding_balance'] ?>)">Pay</button>
              <?php endif; ?>
              <button type="button" class="btn btn-outline btn-sm" onclick='openSupModal(<?= json_encode($s, JSON_HEX_APOS|JSON_UNESCAPED_UNICODE) ?>)'><?= e(__('edit')) ?></button>
              <form method="post" style="display:inline;" onsubmit="return confirmBox(event, this, '<?= e(__('confirm_delete')) ?>', 'Delete Supplier', 'delete')">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete_supplier">
                <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                <button type="submit" class="btn btn-ghost btn-sm text-danger">&times;</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div id="t-sup-pay" data-tab-group="sup" style="display:none;">
  <div class="card">
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Date</th><th><?= e(__('supplier')) ?></th><th>Method</th><th>Reference</th><th class="text-right"><?= e(__('amount')) ?></th></tr></thead>
        <tbody>
        <?php if (!$payments): ?><tr><td colspan="5" class="text-center text-muted" style="padding:24px;"><?= e(__('no_data')) ?></td></tr>
        <?php else: foreach ($payments as $sp): ?>
          <tr><td><?= e(date('Y-m-d H:i', strtotime($sp['paid_at']))) ?></td><td class="fw-bold"><?= e($sp['supplier_name']) ?></td><td><?= e(strtoupper(str_replace('_',' ',$sp['payment_method']))) ?></td><td><?= e($sp['reference_no']) ?></td><td class="text-right fw-bold text-success"><?= e(money($sp['amount'])) ?></td></tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="modal-backdrop" id="modal-sup">
  <div class="modal">
    <div class="modal-header"><h3 class="modal-title" id="sup-modal-title">Add Supplier</h3><button type="button" class="btn btn-ghost btn-sm" onclick="closeModal('modal-sup')">&times;</button></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_supplier">
      <input type="hidden" name="id" id="s-id" value="0">
      <div class="modal-body">
        <div class="form-row">
          <div class="form-group"><label class="form-label">Contact Name *</label><input type="text" name="name" id="s-name" class="form-control" required></div>
          <div class="form-group"><label class="form-label"><?= e(__('company_name')) ?></label><input type="text" name="company_name" id="s-company" class="form-control"></div>
        </div>
        <div class="form-row">
          <div class="form-group"><label class="form-label"><?= e(__('phone')) ?></label><input type="text" name="phone" id="s-phone" class="form-control"></div>
          <div class="form-group"><label class="form-label"><?= e(__('email')) ?></label><input type="email" name="email" id="s-email" class="form-control"></div>
        </div>
        <div class="form-row">
          <div class="form-group"><label class="form-label">Tax / VAT No</label><input type="text" name="tax_no" id="s-tax" class="form-control"></div>
          <div class="form-group"><label class="form-label"><?= e(__('address')) ?></label><input type="text" name="address" id="s-addr" class="form-control"></div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline" onclick="closeModal('modal-sup')"><?= e(__('cancel')) ?></button><button type="submit" class="btn btn-primary"><?= e(__('save')) ?></button></div>
    </form>
  </div>
</div>

<div class="modal-backdrop" id="modal-sup-pay">
  <div class="modal modal-sm">
    <div class="modal-header"><h3 class="modal-title" id="sp-title">Pay Supplier</h3><button type="button" class="btn btn-ghost btn-sm" onclick="closeModal('modal-sup-pay')">&times;</button></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="pay_supplier">
      <input type="hidden" name="supplier_id" id="sp-sid">
      <div class="modal-body">
        <div class="form-group"><label class="form-label"><?= e(__('amount')) ?></label><input type="number" step="0.01" name="amount" id="sp-amt" class="form-control" required></div>
        <div class="form-group"><label class="form-label"><?= e(__('payment_method')) ?></label><select name="payment_method" class="form-select"><option value="bank_transfer">Bank Transfer</option><option value="cash">Cash</option><option value="cheque">Cheque</option></select></div>
        <div class="form-group mb-0"><label class="form-label">Reference No</label><input type="text" name="reference_no" class="form-control"></div>
      </div>
      <div class="modal-footer"><button type="submit" class="btn btn-success"><?= e(__('save')) ?></button></div>
    </form>
  </div>
</div>

<script>
function openSupModal(s) {
  document.getElementById('sup-modal-title').textContent = s ? 'Edit Supplier' : 'Add Supplier';
  document.getElementById('s-id').value = s ? s.id : 0;
  document.getElementById('s-name').value = s ? s.name : '';
  document.getElementById('s-company').value = s ? (s.company_name || '') : '';
  document.getElementById('s-phone').value = s ? (s.phone || '') : '';
  document.getElementById('s-email').value = s ? (s.email || '') : '';
  document.getElementById('s-addr').value = s ? (s.address || '') : '';
  document.getElementById('s-tax').value = s ? (s.tax_no || '') : '';
  openModal('modal-sup');
}
function openSupPay(id, name, due) {
  document.getElementById('sp-sid').value = id;
  document.getElementById('sp-title').textContent = 'Pay ' + name;
  document.getElementById('sp-amt').value = due.toFixed(2);
  openModal('modal-sup-pay');
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
