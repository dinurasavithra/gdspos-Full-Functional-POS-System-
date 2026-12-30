<?php
require_once __DIR__ . '/includes/init.php';
require_permission('users');

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'save_user') {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim($_POST['full_name'] ?? '');
            $username = trim($_POST['username'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $roleId = (int)$_POST['role_id'];
            $branchId = (int)$_POST['branch_id'];
            $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
            $password = $_POST['password'] ?? '';

            if ($id > 0) {
                $sql = "UPDATE users SET full_name=?, username=?, email=?, phone=?, role_id=?, branch_id=?, status=?";
                $params = [$name, $username, $email, $phone, $roleId, $branchId, $status];
                if ($password !== '') {
                    if (strlen($password) < 6) throw new RuntimeException('Password must be at least 6 characters.');
                    $sql .= ", password_hash=?";
                    $params[] = password_hash($password, PASSWORD_BCRYPT);
                }
                $sql .= " WHERE id=?";
                $params[] = $id;
                $pdo->prepare($sql)->execute($params);
                log_activity('update', 'users', "Updated user $username");
                set_flash('success', __('updated_success'));
            } else {
                if (strlen($password) < 6) throw new RuntimeException('Password must be at least 6 characters.');
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $pdo->prepare("INSERT INTO users (branch_id, role_id, full_name, username, email, phone, password_hash, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
                    ->execute([$branchId, $roleId, $name, $username, $email, $phone, $hash, $status]);
                log_activity('create', 'users', "Created user $username");
                set_flash('success', __('saved_success'));
            }
        } elseif ($action === 'delete_user') {
            $id = (int)$_POST['id'];
            if ($id === (int)current_user()['id']) throw new RuntimeException('Cannot delete your own logged-in account.');
            $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
            set_flash('success', __('deleted_success'));
        } elseif ($action === 'save_role') {
            $roleId = (int)($_POST['role_id'] ?? 0);
            $perms = array_values($_POST['perms'] ?? []);
            if ($roleId > 0) {
                $pdo->prepare("UPDATE roles SET permissions_json = ? WHERE id = ? AND is_system = 0 OR (id = ? AND slug != 'admin')")
                    ->execute([json_encode($perms), $roleId, $roleId]);
                set_flash('success', 'Role permissions updated.');
            } else {
                $rName = trim($_POST['name'] ?? '');
                $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '_', $rName));
                $pdo->prepare("INSERT INTO roles (name, slug, description, permissions_json) VALUES (?, ?, ?, ?)")
                    ->execute([$rName, $slug, trim($_POST['description'] ?? ''), json_encode($perms)]);
                set_flash('success', 'Role created.');
            }
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
    redirect('users.php?tab=' . urlencode($_POST['redirect_tab'] ?? 'users'));
}

$tab = $_GET['tab'] ?? 'users';
$branches = all_branches(true);
$roles = $pdo->query("SELECT * FROM roles ORDER BY id ASC")->fetchAll();
$users = $pdo->query("
    SELECT u.*, r.name AS role_name, b.name AS branch_name
    FROM users u JOIN roles r ON r.id=u.role_id LEFT JOIN branches b ON b.id=u.branch_id ORDER BY u.id ASC
")->fetchAll();
$logs = $pdo->query("
    SELECT l.*, u.username, b.name AS branch_name
    FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id LEFT JOIN branches b ON b.id=l.branch_id
    ORDER BY l.id DESC LIMIT 120
")->fetchAll();

$pageTitle = __('users');
require_once __DIR__ . '/includes/header.php';
?>

<div class="toolbar">
  <div class="tabs mb-0" style="border:none;">
    <button type="button" class="tab-link <?= $tab==='users'?'active':'' ?>" onclick="switchTab('usr','t-users',this)">Users</button>
    <button type="button" class="tab-link <?= $tab==='roles'?'active':'' ?>" onclick="switchTab('usr','t-roles',this)"><?= e(__('role_permissions')) ?></button>
    <button type="button" class="tab-link <?= $tab==='logs'?'active':'' ?>" onclick="switchTab('usr','t-logs',this)"><?= e(__('activity_logs')) ?></button>
  </div>
  <button type="button" class="btn btn-primary" onclick="openUserModal(null)">+ Add User</button>
</div>

<div id="t-users" data-tab-group="usr" style="display:<?= $tab==='users'?'block':'none' ?>;">
  <div class="card">
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th><?= e(__('full_name')) ?></th><th>Username</th><th>Role</th><th><?= e(__('branch')) ?></th><th>Last Login</th><th><?= e(__('status')) ?></th><th class="text-right"><?= e(__('actions')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($users as $u): ?>
          <tr>
            <td class="fw-bold"><?= e($u['full_name']) ?><div class="text-muted" style="font-size:11px;"><?= e($u['email']) ?></div></td>
            <td><code><?= e($u['username']) ?></code></td>
            <td><span class="badge badge-primary"><?= e($u['role_name']) ?></span></td>
            <td><?= e($u['branch_name'] ?: 'All') ?></td>
            <td class="text-muted"><?= e($u['last_login'] ?: 'Never') ?></td>
            <td><span class="badge <?= $u['status']==='active'?'badge-success':'badge-secondary' ?>"><?= e(__($u['status'])) ?></span></td>
            <td class="text-right">
              <button type="button" class="btn btn-outline btn-sm" onclick='openUserModal(<?= json_encode($u, JSON_HEX_APOS|JSON_UNESCAPED_UNICODE) ?>)'><?= e(__('edit')) ?></button>
              <?php if ((int)$u['id'] !== (int)current_user()['id']): ?>
              <form method="post" style="display:inline;" onsubmit="return confirmBox(event, this, '<?= e(__('confirm_delete')) ?>', 'Delete User', 'delete')">
                <?= csrf_field() ?><input type="hidden" name="action" value="delete_user"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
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
</div>

<div id="t-roles" data-tab-group="usr" style="display:<?= $tab==='roles'?'block':'none' ?>;">
  <div class="grid grid-2">
  <?php foreach ($roles as $r): $rp = json_decode($r['permissions_json'], true) ?: []; $isAll = in_array('*', $rp, true); ?>
    <div class="card">
      <div class="card-header"><h3 class="card-title"><?= e($r['name']) ?></h3><span class="badge badge-secondary"><?= e($r['slug']) ?></span></div>
      <div class="card-body">
        <form method="post">
          <?= csrf_field() ?><input type="hidden" name="action" value="save_role"><input type="hidden" name="redirect_tab" value="roles"><input type="hidden" name="role_id" value="<?= (int)$r['id'] ?>">
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin-bottom:12px;">
            <?php foreach (ALL_PERMISSIONS as $pk => $pl): ?>
              <label style="font-size:12.5px;display:flex;align-items:center;gap:6px;">
                <input type="checkbox" name="perms[]" value="<?= e($pk) ?>" <?= ($isAll || in_array($pk, $rp, true))?'checked':'' ?> <?= $r['slug']==='admin'?'disabled':'' ?>>
                <?= e($pl) ?>
              </label>
            <?php endforeach; ?>
          </div>
          <?php if ($r['slug'] !== 'admin'): ?>
            <button type="submit" class="btn btn-primary btn-sm">Update Permissions</button>
          <?php else: ?>
            <span class="text-muted" style="font-size:12px;">Admin always has full access.</span>
          <?php endif; ?>
        </form>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
</div>

<div id="t-logs" data-tab-group="usr" style="display:<?= $tab==='logs'?'block':'none' ?>;">
  <div class="card">
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Time</th><th>User</th><th>Branch</th><th>Module</th><th>Action</th><th>Details</th><th>IP</th></tr></thead>
        <tbody>
        <?php foreach ($logs as $lg): ?>
          <tr>
            <td style="white-space:nowrap;"><?= e($lg['created_at']) ?></td>
            <td class="fw-bold"><?= e($lg['username'] ?: 'system') ?></td>
            <td><?= e($lg['branch_name'] ?: '-') ?></td>
            <td><span class="badge badge-secondary"><?= e($lg['module']) ?></span></td>
            <td><code><?= e($lg['action']) ?></code></td>
            <td><?= e($lg['details']) ?></td>
            <td class="text-muted"><?= e($lg['ip_address']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="modal-backdrop" id="modal-user">
  <div class="modal">
    <div class="modal-header"><h3 class="modal-title" id="u-title">Add User</h3><button type="button" class="btn btn-ghost btn-sm" onclick="closeModal('modal-user')">&times;</button></div>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="save_user"><input type="hidden" name="id" id="u-id" value="0">
      <div class="modal-body">
        <div class="form-row">
          <div class="form-group"><label class="form-label"><?= e(__('full_name')) ?> *</label><input type="text" name="full_name" id="u-name" class="form-control" required></div>
          <div class="form-group"><label class="form-label">Username *</label><input type="text" name="username" id="u-username" class="form-control" required></div>
        </div>
        <div class="form-row">
          <div class="form-group"><label class="form-label"><?= e(__('email')) ?> *</label><input type="email" name="email" id="u-email" class="form-control" required></div>
          <div class="form-group"><label class="form-label"><?= e(__('phone')) ?></label><input type="text" name="phone" id="u-phone" class="form-control"></div>
        </div>
        <div class="form-row-3">
          <div class="form-group"><label class="form-label">Role</label>
            <select name="role_id" id="u-role" class="form-select"><?php foreach ($roles as $r): ?><option value="<?= (int)$r['id'] ?>"><?= e($r['name']) ?></option><?php endforeach; ?></select>
          </div>
          <div class="form-group"><label class="form-label"><?= e(__('branch')) ?></label>
            <select name="branch_id" id="u-branch" class="form-select"><?php foreach ($branches as $br): ?><option value="<?= (int)$br['id'] ?>"><?= e($br['name']) ?></option><?php endforeach; ?></select>
          </div>
          <div class="form-group"><label class="form-label"><?= e(__('status')) ?></label><select name="status" id="u-status" class="form-select"><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
        </div>
        <div class="form-group mb-0"><label class="form-label"><?= e(__('password')) ?> <span class="text-muted">(leave blank to keep existing when editing)</span></label><input type="password" name="password" class="form-control" minlength="6"></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline" onclick="closeModal('modal-user')"><?= e(__('cancel')) ?></button><button type="submit" class="btn btn-primary"><?= e(__('save')) ?></button></div>
    </form>
  </div>
</div>

<script>
function openUserModal(u) {
  document.getElementById('u-title').textContent = u ? 'Edit User' : 'Add User';
  document.getElementById('u-id').value = u ? u.id : 0;
  document.getElementById('u-name').value = u ? u.full_name : '';
  document.getElementById('u-username').value = u ? u.username : '';
  document.getElementById('u-email').value = u ? u.email : '';
  document.getElementById('u-phone').value = u ? (u.phone || '') : '';
  document.getElementById('u-role').value = u ? u.role_id : 3;
  document.getElementById('u-branch').value = u ? (u.branch_id || 1) : 1;
  document.getElementById('u-status').value = u ? u.status : 'active';
  openModal('modal-user');
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
