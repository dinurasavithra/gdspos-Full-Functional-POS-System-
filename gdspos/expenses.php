<?php
require_once __DIR__ . '/includes/init.php';
require_permission('expenses');

$pdo = db();
$branchId = current_branch_id();
$userId = (int)current_user()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'add_expense') {
            $ref = generate_code('EXP', 'expenses', 'ref_no');
            $catId = (int)$_POST['category_id'];
            $title = trim($_POST['title'] ?? '');
            $desc = trim($_POST['description'] ?? '');
            $amount = max(0.01, (float)$_POST['amount']);
            $method = $_POST['payment_method'] ?? 'cash';
            $date = $_POST['expense_date'] ?: date('Y-m-d');
            $pdo->prepare("INSERT INTO expenses (ref_no, branch_id, category_id, user_id, title, description, amount, payment_method, expense_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$ref, $branchId, $catId, $userId, $title, $desc, $amount, $method, $date]);
            log_activity('create', 'expenses', "Added expense $ref: $title ($amount)");
            set_flash('success', __('saved_success'));
        } elseif ($action === 'delete_expense') {
            $pdo->prepare("DELETE FROM expenses WHERE id = ?")->execute([(int)$_POST['id']]);
            set_flash('success', __('deleted_success'));
        } elseif ($action === 'add_category') {
            $name = trim($_POST['name'] ?? '');
            $desc = trim($_POST['description'] ?? '');
            if ($name !== '') {
                $pdo->prepare("INSERT INTO expense_categories (name, description) VALUES (?, ?)")->execute([$name, $desc]);
                set_flash('success', __('saved_success'));
            }
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
    redirect('expenses.php');
}

$month = $_GET['month'] ?? date('Y-m');
$categories = $pdo->query("SELECT * FROM expense_categories WHERE status='active' ORDER BY name ASC")->fetchAll();

$stmt = $pdo->prepare("
    SELECT e.*, c.name AS cat_name, b.name AS branch_name, u.full_name AS user_name
    FROM expenses e
    JOIN expense_categories c ON c.id = e.category_id
    JOIN branches b ON b.id = e.branch_id
    LEFT JOIN users u ON u.id = e.user_id
    WHERE DATE_FORMAT(e.expense_date, '%Y-%m') = ? " . (is_admin() ? "" : "AND e.branch_id = $branchId") . "
    ORDER BY e.expense_date DESC, e.id DESC
");
$stmt->execute([$month]);
$expenses = $stmt->fetchAll();

$totalMonth = array_sum(array_map(fn($x) => (float)$x['amount'], $expenses));
$byCat = [];
foreach ($expenses as $e) {
    $byCat[$e['cat_name']] = ($byCat[$e['cat_name']] ?? 0) + (float)$e['amount'];
}

$pageTitle = __('expenses');
require_once __DIR__ . '/includes/header.php';
?>

<div class="grid grid-3 mb-3">
  <div class="kpi-card">
    <div><div class="kpi-label"><?= e(__('monthly_report')) ?> (<?= e($month) ?>)</div><div class="kpi-value text-danger"><?= e(money($totalMonth)) ?></div><div class="kpi-sub"><?= count($expenses) ?> entries</div></div>
    <div class="kpi-icon kpi-red"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 1v22M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg></div>
  </div>
  <div class="card mb-0" style="grid-column: span 2;">
    <div class="card-body" style="padding:14px 18px;">
      <div class="fw-bold mb-2">Breakdown by Category</div>
      <?php if (!$byCat): ?><div class="text-muted">No expenses this month.</div>
      <?php else: ?>
        <div style="display:flex;flex-wrap:wrap;gap:10px;">
        <?php foreach ($byCat as $cn => $cv): ?>
          <span class="badge badge-secondary" style="font-size:12.5px;padding:6px 12px;"><?= e($cn) ?>: <strong><?= e(money($cv)) ?></strong></span>
        <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="toolbar">
  <form method="get" class="toolbar-group">
    <input type="month" name="month" class="form-control" style="width:170px;" value="<?= e($month) ?>">
    <button type="submit" class="btn btn-outline"><?= e(__('filter')) ?></button>
  </form>
  <div class="toolbar-group">
    <button type="button" class="btn btn-outline" onclick="openModal('modal-exp-cat')">+ <?= e(__('expense_category')) ?></button>
    <button type="button" class="btn btn-primary" onclick="openModal('modal-exp-add')">+ <?= e(__('add_expense')) ?></button>
  </div>
</div>

<div class="card">
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Ref</th><th><?= e(__('date')) ?></th><th><?= e(__('expense_category')) ?></th><th>Title / Description</th><th><?= e(__('branch')) ?></th><th>Method</th><th class="text-right"><?= e(__('amount')) ?></th><th></th></tr></thead>
      <tbody>
      <?php if (!$expenses): ?>
        <tr><td colspan="8" class="text-center text-muted" style="padding:26px;"><?= e(__('no_data')) ?></td></tr>
      <?php else: foreach ($expenses as $ex): ?>
        <tr>
          <td><code><?= e($ex['ref_no']) ?></code></td>
          <td><?= e($ex['expense_date']) ?></td>
          <td><span class="badge badge-secondary"><?= e($ex['cat_name']) ?></span></td>
          <td><div class="fw-bold"><?= e($ex['title']) ?></div><div class="text-muted" style="font-size:11.5px;"><?= e($ex['description']) ?></div></td>
          <td><?= e($ex['branch_name']) ?></td>
          <td><?= e(strtoupper(str_replace('_',' ',$ex['payment_method']))) ?></td>
          <td class="text-right fw-bold text-danger"><?= e(money($ex['amount'])) ?></td>
          <td class="text-right">
            <form method="post" onsubmit="return confirmBox(event, this, '<?= e(__('confirm_delete')) ?>', 'Delete Expense', 'delete')">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete_expense"><input type="hidden" name="id" value="<?= (int)$ex['id'] ?>">
              <button type="submit" class="btn btn-ghost btn-sm text-danger">&times;</button>
            </form>
          </td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="modal-backdrop" id="modal-exp-add">
  <div class="modal">
    <div class="modal-header"><h3 class="modal-title"><?= e(__('add_expense')) ?></h3><button type="button" class="btn btn-ghost btn-sm" onclick="closeModal('modal-exp-add')">&times;</button></div>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="add_expense">
      <div class="modal-body">
        <div class="form-row">
          <div class="form-group"><label class="form-label"><?= e(__('expense_category')) ?> *</label>
            <select name="category_id" class="form-select" required><?php foreach ($categories as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select>
          </div>
          <div class="form-group"><label class="form-label"><?= e(__('date')) ?></label><input type="date" name="expense_date" class="form-control" value="<?= date('Y-m-d') ?>"></div>
        </div>
        <div class="form-group"><label class="form-label">Title *</label><input type="text" name="title" class="form-control" required placeholder="Expense Title"></div>
        <div class="form-row">
          <div class="form-group"><label class="form-label"><?= e(__('amount')) ?> *</label><input type="number" step="0.01" min="0.01" name="amount" class="form-control" required></div>
          <div class="form-group"><label class="form-label"><?= e(__('payment_method')) ?></label>
            <select name="payment_method" class="form-select"><option value="cash">Cash</option><option value="bank_transfer">Bank Transfer</option><option value="card">Card</option><option value="cheque">Cheque</option></select>
          </div>
        </div>
        <div class="form-group mb-0"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="2"></textarea></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline" onclick="closeModal('modal-exp-add')"><?= e(__('cancel')) ?></button><button type="submit" class="btn btn-primary"><?= e(__('save')) ?></button></div>
    </form>
  </div>
</div>

<div class="modal-backdrop" id="modal-exp-cat">
  <div class="modal modal-sm">
    <div class="modal-header"><h3 class="modal-title"><?= e(__('expense_category')) ?></h3><button type="button" class="btn btn-ghost btn-sm" onclick="closeModal('modal-exp-cat')">&times;</button></div>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="add_category">
      <div class="modal-body">
        <div class="form-group"><label class="form-label"><?= e(__('name')) ?> *</label><input type="text" name="name" class="form-control" required></div>
        <div class="form-group mb-0"><label class="form-label">Description</label><input type="text" name="description" class="form-control"></div>
      </div>
      <div class="modal-footer"><button type="submit" class="btn btn-primary"><?= e(__('save')) ?></button></div>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
