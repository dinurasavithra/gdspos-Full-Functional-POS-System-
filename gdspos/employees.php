<?php
require_once __DIR__ . '/includes/init.php';
require_permission('employees');

$pdo = db();
$branchId = current_branch_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save_employee') {
            $id = (int)($_POST['id'] ?? 0);
            $bid = (int)($_POST['branch_id'] ?? $branchId);
            $uid = (int)($_POST['user_id'] ?? 0) ?: null;
            $name = trim($_POST['full_name'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $nic = trim($_POST['nic_no'] ?? '');
            $role = trim($_POST['job_role'] ?? '');
            $salType = in_array($_POST['salary_type'] ?? 'monthly', ['monthly','daily','hourly'], true) ? $_POST['salary_type'] : 'monthly';
            $salary = max(0, (float)($_POST['base_salary'] ?? 0));
            $joinDate = $_POST['join_date'] ?: date('Y-m-d');
            if ($id > 0) {
                $pdo->prepare("UPDATE employees SET branch_id=?, user_id=?, full_name=?, phone=?, email=?, nic_no=?, job_role=?, salary_type=?, base_salary=?, join_date=? WHERE id=?")
                    ->execute([$bid, $uid, $name, $phone, $email, $nic, $role, $salType, $salary, $joinDate, $id]);
                set_flash('success', __('updated_success'));
            } else {
                $code = generate_code('EMP', 'employees', 'emp_code');
                $pdo->prepare("INSERT INTO employees (emp_code, branch_id, user_id, full_name, phone, email, nic_no, job_role, salary_type, base_salary, join_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                    ->execute([$code, $bid, $uid, $name, $phone, $email, $nic, $role, $salType, $salary, $joinDate]);
                set_flash('success', __('saved_success'));
            }
        } elseif ($action === 'save_attendance') {
            $attDate = $_POST['att_date'] ?: date('Y-m-d');
            $statuses = $_POST['att_status'] ?? [];
            $ins = $_POST['check_in'] ?? [];
            $outs = $_POST['check_out'] ?? [];
            $stmt = $pdo->prepare("
                INSERT INTO attendance (employee_id, branch_id, att_date, check_in, check_out, status)
                VALUES (?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE check_in=VALUES(check_in), check_out=VALUES(check_out), status=VALUES(status)
            ");
            foreach ($statuses as $empId => $st) {
                $eid = (int)$empId;
                $eb = (int)$pdo->query("SELECT branch_id FROM employees WHERE id=$eid")->fetchColumn() ?: $branchId;
                $stmt->execute([$eid, $eb, $attDate, $ins[$empId] ?: null, $outs[$empId] ?: null, $st]);
            }
            set_flash('success', "Attendance saved for $attDate.");
        } elseif ($action === 'delete_employee') {
            $pdo->prepare("DELETE FROM employees WHERE id = ?")->execute([(int)$_POST['id']]);
            set_flash('success', __('deleted_success'));
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
    redirect('employees.php?tab=' . urlencode($_POST['redirect_tab'] ?? 'list'));
}

$tab = $_GET['tab'] ?? 'list';
$attDate = $_GET['att_date'] ?? date('Y-m-d');
$branches = all_branches(true);
$users = $pdo->query("SELECT id, full_name, username FROM users ORDER BY full_name ASC")->fetchAll();
$employees = $pdo->query("
    SELECT e.*, b.name AS branch_name,
           (SELECT COUNT(*) FROM sales s WHERE s.user_id = e.user_id AND s.status IN ('completed','partial_return')) AS sales_count,
           (SELECT COALESCE(SUM(s.total_amount),0) FROM sales s WHERE s.user_id = e.user_id AND s.status IN ('completed','partial_return')) AS sales_total
    FROM employees e
    LEFT JOIN branches b ON b.id = e.branch_id
    ORDER BY e.id ASC
")->fetchAll();

$attRows = $pdo->prepare("SELECT * FROM attendance WHERE att_date = ?");
$attRows->execute([$attDate]);
$attMap = [];
foreach ($attRows->fetchAll() as $r) { $attMap[(int)$r['employee_id']] = $r; }

$pageTitle = __('employees');
require_once __DIR__ . '/includes/header.php';
?>

<div class="toolbar">
  <div class="tabs mb-0" style="border:none;">
    <button type="button" class="tab-link <?= $tab==='list'?'active':'' ?>" onclick="switchTab('emp','t-emp-list',this)"><?= e(__('employees')) ?></button>
    <button type="button" class="tab-link <?= $tab==='attendance'?'active':'' ?>" onclick="switchTab('emp','t-emp-att',this)"><?= e(__('attendance')) ?></button>
    <button type="button" class="tab-link <?= $tab==='perf'?'active':'' ?>" onclick="switchTab('emp','t-emp-perf',this)"><?= e(__('employee_performance')) ?></button>
  </div>
  <button type="button" class="btn btn-primary" onclick="openEmpModal(null)">+ <?= e(__('add_new')) ?></button>
</div>

<div id="t-emp-list" data-tab-group="emp" style="display:<?= $tab==='list'?'block':'none' ?>;">
  <div class="card">
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th><?= e(__('emp_code')) ?></th><th><?= e(__('full_name')) ?></th><th><?= e(__('branch')) ?></th><th><?= e(__('job_role')) ?></th><th><?= e(__('phone')) ?></th><th class="text-right"><?= e(__('salary')) ?></th><th><?= e(__('join_date')) ?></th><th class="text-right"><?= e(__('actions')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($employees as $em): ?>
          <tr>
            <td><code><?= e($em['emp_code']) ?></code></td>
            <td class="fw-bold"><?= e($em['full_name']) ?><div class="text-muted" style="font-size:11px;"><?= e($em['email']) ?></div></td>
            <td><?= e($em['branch_name']) ?></td>
            <td><span class="badge badge-primary"><?= e($em['job_role']) ?></span></td>
            <td><?= e($em['phone']) ?></td>
            <td class="text-right fw-bold"><?= e(money($em['base_salary'])) ?><div class="text-muted" style="font-size:11px;"><?= e(ucfirst($em['salary_type'])) ?></div></td>
            <td><?= e($em['join_date']) ?></td>
            <td class="text-right" style="white-space:nowrap;">
              <button type="button" class="btn btn-outline btn-sm" onclick='openEmpModal(<?= json_encode($em, JSON_HEX_APOS|JSON_UNESCAPED_UNICODE) ?>)'><?= e(__('edit')) ?></button>
              <form method="post" style="display:inline;" onsubmit="return confirmBox(event, this, '<?= e(__('confirm_delete')) ?>', 'Delete Employee', 'delete')">
                <?= csrf_field() ?><input type="hidden" name="action" value="delete_employee"><input type="hidden" name="id" value="<?= (int)$em['id'] ?>">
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

<div id="t-emp-att" data-tab-group="emp" style="display:<?= $tab==='attendance'?'block':'none' ?>;">
  <div class="card">
    <div class="card-header">
      <h3 class="card-title"><?= e(__('attendance')) ?></h3>
      <form method="get" class="flex-center gap-2">
        <input type="hidden" name="tab" value="attendance">
        <input type="date" name="att_date" class="form-control" style="width:160px;" value="<?= e($attDate) ?>">
        <button type="submit" class="btn btn-outline btn-sm">Load</button>
      </form>
    </div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_attendance">
      <input type="hidden" name="redirect_tab" value="attendance">
      <input type="hidden" name="att_date" value="<?= e($attDate) ?>">
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Employee</th><th>Role</th><th>Check In</th><th>Check Out</th><th>Status</th></tr></thead>
          <tbody>
          <?php foreach ($employees as $em): $a = $attMap[(int)$em['id']] ?? null; ?>
            <tr>
              <td class="fw-bold"><?= e($em['full_name']) ?></td>
              <td><?= e($em['job_role']) ?></td>
              <td><input type="time" name="check_in[<?= (int)$em['id'] ?>]" class="form-control" style="width:130px;height:32px;" value="<?= e($a['check_in'] ?? '09:00') ?>"></td>
              <td><input type="time" name="check_out[<?= (int)$em['id'] ?>]" class="form-control" style="width:130px;height:32px;" value="<?= e($a['check_out'] ?? '18:00') ?>"></td>
              <td>
                <select name="att_status[<?= (int)$em['id'] ?>]" class="form-select" style="width:140px;height:32px;">
                  <?php foreach (['present','late','half_day','absent','leave'] as $st): ?>
                    <option value="<?= $st ?>" <?= ($a['status']??'present')===$st?'selected':'' ?>><?= e(__($st)) ?></option>
                  <?php endforeach; ?>
                </select>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="card-body text-right"><button type="submit" class="btn btn-primary">Save Attendance (<?= e($attDate) ?>)</button></div>
    </form>
  </div>
</div>

<div id="t-emp-perf" data-tab-group="emp" style="display:<?= $tab==='perf'?'block':'none' ?>;">
  <div class="card">
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th><?= e(__('full_name')) ?></th><th><?= e(__('job_role')) ?></th><th><?= e(__('branch')) ?></th><th class="text-right">Bills Handled</th><th class="text-right">Total Sales</th></tr></thead>
        <tbody>
        <?php foreach ($employees as $em): ?>
          <tr>
            <td class="fw-bold"><?= e($em['full_name']) ?></td>
            <td><?= e($em['job_role']) ?></td>
            <td><?= e($em['branch_name']) ?></td>
            <td class="text-right"><?= (int)$em['sales_count'] ?></td>
            <td class="text-right fw-bold text-success"><?= e(money($em['sales_total'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="modal-backdrop" id="modal-emp">
  <div class="modal">
    <div class="modal-header"><h3 class="modal-title" id="emp-modal-title">Add Employee</h3><button type="button" class="btn btn-ghost btn-sm" onclick="closeModal('modal-emp')">&times;</button></div>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="save_employee"><input type="hidden" name="id" id="e-id" value="0">
      <div class="modal-body">
        <div class="form-row">
          <div class="form-group"><label class="form-label"><?= e(__('full_name')) ?> *</label><input type="text" name="full_name" id="e-name" class="form-control" required></div>
          <div class="form-group"><label class="form-label"><?= e(__('job_role')) ?> *</label><input type="text" name="job_role" id="e-role" class="form-control" required placeholder="<?= e(__('job_role')) ?>"></div>
        </div>
        <div class="form-row">
          <div class="form-group"><label class="form-label"><?= e(__('phone')) ?></label><input type="text" name="phone" id="e-phone" class="form-control"></div>
          <div class="form-group"><label class="form-label"><?= e(__('email')) ?></label><input type="email" name="email" id="e-email" class="form-control"></div>
        </div>
        <div class="form-row">
          <div class="form-group"><label class="form-label">NIC / ID No</label><input type="text" name="nic_no" id="e-nic" class="form-control"></div>
          <div class="form-group"><label class="form-label"><?= e(__('branch')) ?></label>
            <select name="branch_id" id="e-branch" class="form-select"><?php foreach ($branches as $br): ?><option value="<?= (int)$br['id'] ?>"><?= e($br['name']) ?></option><?php endforeach; ?></select>
          </div>
        </div>
        <div class="form-row-3">
          <div class="form-group"><label class="form-label"><?= e(__('salary_type')) ?></label><select name="salary_type" id="e-stype" class="form-select"><option value="monthly">Monthly</option><option value="daily">Daily</option><option value="hourly">Hourly</option></select></div>
          <div class="form-group"><label class="form-label"><?= e(__('salary')) ?></label><input type="number" step="0.01" name="base_salary" id="e-sal" class="form-control" value="0"></div>
          <div class="form-group"><label class="form-label"><?= e(__('join_date')) ?></label><input type="date" name="join_date" id="e-join" class="form-control" value="<?= date('Y-m-d') ?>"></div>
        </div>
        <div class="form-group mb-0"><label class="form-label">Link Login Account (for sales tracking)</label>
          <select name="user_id" id="e-uid" class="form-select"><option value="0">— None —</option><?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>"><?= e($u['full_name']) ?> (<?= e($u['username']) ?>)</option><?php endforeach; ?></select>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline" onclick="closeModal('modal-emp')"><?= e(__('cancel')) ?></button><button type="submit" class="btn btn-primary"><?= e(__('save')) ?></button></div>
    </form>
  </div>
</div>

<script>
function openEmpModal(e) {
  document.getElementById('emp-modal-title').textContent = e ? 'Edit Employee' : 'Add Employee';
  document.getElementById('e-id').value = e ? e.id : 0;
  document.getElementById('e-name').value = e ? e.full_name : '';
  document.getElementById('e-role').value = e ? e.job_role : '';
  document.getElementById('e-phone').value = e ? (e.phone || '') : '';
  document.getElementById('e-email').value = e ? (e.email || '') : '';
  document.getElementById('e-nic').value = e ? (e.nic_no || '') : '';
  document.getElementById('e-branch').value = e ? e.branch_id : <?= (int)$branchId ?>;
  document.getElementById('e-stype').value = e ? e.salary_type : 'monthly';
  document.getElementById('e-sal').value = e ? e.base_salary : 0;
  document.getElementById('e-join').value = e ? e.join_date : '<?= date('Y-m-d') ?>';
  document.getElementById('e-uid').value = e && e.user_id ? e.user_id : 0;
  openModal('modal-emp');
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
