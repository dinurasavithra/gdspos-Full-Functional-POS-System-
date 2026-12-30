<?php
require_once __DIR__ . '/includes/init.php';
if (!has_permission('branches') && !has_permission('branches.view')) {
    require_permission('branches');
}

$pdo = db();
$canManage = has_permission('branches');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save_branch') {
            $id = (int)($_POST['id'] ?? 0);
            $code = trim($_POST['code'] ?? '') ?: generate_code('BR', 'branches', 'code');
            $name = trim($_POST['name'] ?? '');
            $catOv = trim($_POST['category_override'] ?? '') ?: null;
            $phone = trim($_POST['phone'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $address = trim($_POST['address'] ?? '');
            $manager = trim($_POST['manager_name'] ?? '');
            $taxOv = $_POST['tax_rate_override'] !== '' ? (float)$_POST['tax_rate_override'] : null;
            $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
            if ($name === '') throw new RuntimeException('Branch name is required.');

            if ($id > 0) {
                $pdo->prepare("UPDATE branches SET code=?, name=?, category_override=?, phone=?, email=?, address=?, manager_name=?, tax_rate_override=?, status=? WHERE id=?")
                    ->execute([$code, $name, $catOv, $phone, $email, $address, $manager, $taxOv, $status, $id]);
                log_activity('update', 'branches', "Updated branch $name");
                set_flash('success', __('updated_success'));
            } else {
                $pdo->prepare("INSERT INTO branches (code, name, category_override, phone, email, address, manager_name, tax_rate_override, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)")
                    ->execute([$code, $name, $catOv, $phone, $email, $address, $manager, $taxOv, $status]);
                $newBid = (int)$pdo->lastInsertId();
                // Initialize stock records for all existing products in this new branch
                $pids = $pdo->query("SELECT id FROM products")->fetchAll(PDO::FETCH_COLUMN);
                $ins = $pdo->prepare("INSERT IGNORE INTO product_branch_stock (product_id, branch_id, quantity) VALUES (?, ?, 0)");
                foreach ($pids as $pid) { $ins->execute([(int)$pid, $newBid]); }
                log_activity('create', 'branches', "Added new branch $name ($code)");
                set_flash('success', "Branch '$name' created!");
            }
        } elseif ($action === 'set_main') {
            $id = (int)$_POST['id'];
            $pdo->exec("UPDATE branches SET is_main = 0");
            $pdo->prepare("UPDATE branches SET is_main = 1 WHERE id = ?")->execute([$id]);
            set_flash('success', 'Main branch updated.');
        } elseif ($action === 'delete_branch') {
            $id = (int)$_POST['id'];
            $isMain = (int)$pdo->query("SELECT is_main FROM branches WHERE id = $id")->fetchColumn();
            if ($isMain) throw new RuntimeException('Cannot delete the Main Branch.');
            $pdo->prepare("DELETE FROM branches WHERE id = ?")->execute([$id]);
            set_flash('success', __('deleted_success'));
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
    redirect('branches.php');
}

$branchList = $pdo->query("
    SELECT b.*,
           (SELECT COUNT(*) FROM sales s WHERE s.branch_id=b.id AND s.status IN ('completed','partial_return')) AS total_orders,
           (SELECT COALESCE(SUM(s.total_amount),0) FROM sales s WHERE s.branch_id=b.id AND s.status IN ('completed','partial_return')) AS total_sales,
           (SELECT COUNT(*) FROM users u WHERE u.branch_id=b.id) AS staff_count
    FROM branches b ORDER BY b.is_main DESC, b.id ASC
")->fetchAll();

$pageTitle = __('branches');
require_once __DIR__ . '/includes/header.php';
?>

<div class="toolbar">
  <div class="text-muted">Manage multiple branches, branch-level stock, tax overrides, and switch active branch instantly.</div>
  <?php if ($canManage): ?>
    <button type="button" class="btn btn-primary" onclick="openBranchModal(null)">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
      <?= e(__('add_branch')) ?>
    </button>
  <?php endif; ?>
</div>

<div class="grid grid-3">
  <?php foreach ($branchList as $br): $isActive = current_branch_id() === (int)$br['id']; ?>
  <div class="card" style="border-color:<?= $isActive?'var(--primary)':'var(--border)' ?>;">
    <div class="card-header">
      <div class="flex-center gap-2">
        <div class="kpi-icon kpi-blue" style="width:38px;height:38px;border-radius:10px;">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:19px;height:19px;"><path d="M3 21h18M5 21V7l7-4 7 4v14M9 9h1M14 9h1M9 13h1M14 13h1M10 21v-4h4v4"/></svg>
        </div>
        <div>
          <div class="fw-bold" style="font-size:15px;"><?= e($br['name']) ?></div>
          <div class="text-muted" style="font-size:11.5px;"><code><?= e($br['code']) ?></code>
            <?php if (!empty($br['is_main'])): ?><span class="badge badge-primary"><?= e(__('main_branch')) ?></span><?php endif; ?>
            <?php if ($isActive): ?><span class="badge badge-success">Active</span><?php endif; ?>
          </div>
        </div>
      </div>
      <span class="badge <?= ($br['status']??'active')==='active'?'badge-success':'badge-secondary' ?>"><?= e(__($br['status']??'active')) ?></span>
    </div>
    <div class="card-body">
      <div style="font-size:12.5px;color:var(--text-muted);margin-bottom:12px;display:flex;flex-direction:column;gap:4px;">
        <div class="flex-center gap-2"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg><strong><?= e(__('manager')) ?>:</strong> <?= e($br['manager_name'] ?: '-') ?></div>
        <div class="flex-center gap-2"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg><strong><?= e(__('phone')) ?>:</strong> <?= e($br['phone'] ?: '-') ?></div>
        <div class="flex-center gap-2"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg><strong><?= e(__('address')) ?>:</strong> <?= e($br['address'] ?: '-') ?></div>
        <?php if ($br['tax_rate_override'] !== null): ?><div><strong>Tax Override:</strong> <?= e($br['tax_rate_override']) ?>%</div><?php endif; ?>
      </div>
      <div class="grid grid-2 mb-3" style="gap:8px;background:var(--bg-subtle);padding:10px 12px;border-radius:8px;">
        <div><div class="text-muted" style="font-size:11px;">Total Sales</div><div class="fw-bold text-success"><?= e(money($br['total_sales'] ?? 0)) ?></div></div>
        <div><div class="text-muted" style="font-size:11px;">Orders / Staff</div><div class="fw-bold"><?= (int)($br['total_orders'] ?? 0) ?> / <?= (int)($br['staff_count'] ?? 0) ?></div></div>
      </div>
      <div class="flex-between" style="flex-wrap:wrap;gap:6px;">
        <a href="branches.php?switch_branch=<?= (int)$br['id'] ?>" class="btn btn-sm <?= $isActive?'btn-outline':'btn-primary' ?>">
          <?php if ($isActive): ?><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>Current Branch<?php else: ?><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/></svg><?= e(__('switch_branch')) ?><?php endif; ?>
        </a>
        <?php if ($canManage): ?>
        <div class="flex-center gap-2">
          <button type="button" class="btn btn-outline btn-sm" onclick='openBranchModal(<?= json_encode($br, JSON_HEX_APOS|JSON_UNESCAPED_UNICODE) ?>)'>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
            <?= e(__('edit')) ?>
          </button>
          <?php if (empty($br['is_main'])): ?>
            <form method="post" onsubmit="return confirmBox(event, this, 'Delete branch <?= e(addslashes($br['name'])) ?>? This cannot be undone.', 'Delete Branch', 'delete')">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete_branch"><input type="hidden" name="id" value="<?= (int)$br['id'] ?>">
              <button type="submit" class="btn btn-outline btn-sm text-danger" title="<?= e(__('delete')) ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>
              </button>
            </form>
          <?php endif; ?>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<?php if ($canManage): ?>
<div class="modal-backdrop" id="modal-branch">
  <div class="modal">
    <div class="modal-header"><h3 class="modal-title" id="br-title"><?= e(__('add_branch')) ?></h3><button type="button" class="btn btn-ghost btn-sm" onclick="closeModal('modal-branch')">&times;</button></div>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="save_branch"><input type="hidden" name="id" id="b-id" value="0">
      <div class="modal-body">
        <div class="form-row">
          <div class="form-group"><label class="form-label">Branch Code</label><input type="text" name="code" id="b-code" class="form-control" placeholder="Branch Code"></div>
          <div class="form-group"><label class="form-label">Branch Name *</label><input type="text" name="name" id="b-name" class="form-control" required placeholder="Branch Name"></div>
        </div>
        <div class="form-row">
          <div class="form-group"><label class="form-label"><?= e(__('manager')) ?></label><input type="text" name="manager_name" id="b-mgr" class="form-control"></div>
          <div class="form-group"><label class="form-label"><?= e(__('phone')) ?></label><input type="text" name="phone" id="b-phone" class="form-control"></div>
        </div>
        <div class="form-row">
          <div class="form-group"><label class="form-label"><?= e(__('email')) ?></label><input type="email" name="email" id="b-email" class="form-control"></div>
          <div class="form-group"><label class="form-label">Tax Rate Override %</label><input type="number" step="0.01" name="tax_rate_override" id="b-tax" class="form-control" placeholder="Tax Rate (%)"></div>
        </div>
        <div class="form-row">
          <div class="form-group"><label class="form-label">Shop Category Override</label>
            <select name="category_override" id="b-cat" class="form-select"><option value="">Same as Main Shop</option>
              <?php foreach (SHOP_CATEGORIES as $ck=>$cl): ?><option value="<?= e($ck) ?>"><?= e($cl) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="form-group"><label class="form-label"><?= e(__('status')) ?></label><select name="status" id="b-status" class="form-select"><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
        </div>
        <div class="form-group mb-0"><label class="form-label"><?= e(__('address')) ?></label><input type="text" name="address" id="b-addr" class="form-control"></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline" onclick="closeModal('modal-branch')"><?= e(__('cancel')) ?></button><button type="submit" class="btn btn-primary"><?= e(__('save')) ?></button></div>
    </form>
  </div>
</div>
<script>
function openBranchModal(b) {
  document.getElementById('br-title').textContent = b ? 'Edit Branch' : 'Add Branch';
  document.getElementById('b-id').value = b ? b.id : 0;
  document.getElementById('b-code').value = b ? b.code : '';
  document.getElementById('b-name').value = b ? b.name : '';
  document.getElementById('b-mgr').value = b ? (b.manager_name || '') : '';
  document.getElementById('b-phone').value = b ? (b.phone || '') : '';
  document.getElementById('b-email').value = b ? (b.email || '') : '';
  document.getElementById('b-tax').value = b && b.tax_rate_override !== null ? b.tax_rate_override : '';
  document.getElementById('b-cat').value = b && b.category_override ? b.category_override : '';
  document.getElementById('b-status').value = b ? b.status : 'active';
  document.getElementById('b-addr').value = b ? (b.address || '') : '';
  openModal('modal-branch');
}
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
