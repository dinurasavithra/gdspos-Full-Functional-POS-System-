<?php
require_once __DIR__ . '/includes/init.php';
require_permission('inventory');

$pdo = db();
$branchId = current_branch_id();
$userId = (int)current_user()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'stock_adjust') {
            $pid = (int)$_POST['product_id'];
            $type = $_POST['type']; // in, out, adjustment, damaged, expired
            $qty = max(0.001, (float)$_POST['quantity']);
            $notes = trim($_POST['notes'] ?? '');
            $prodCost = (float)$pdo->query("SELECT cost_price FROM products WHERE id = $pid")->fetchColumn();

            $delta = match($type) {
                'in' => $qty,
                'out', 'damaged', 'expired' => -$qty,
                'adjustment' => (float)$_POST['signed_qty'],
                default => 0,
            };
            $dmgDelta = $type === 'damaged' ? $qty : 0;
            $expDelta = $type === 'expired' ? $qty : 0;
            $pdo->beginTransaction();
            adjust_branch_stock($branchId, $pid, $delta, $type, $userId, $prodCost, 'manual', null, $notes ?: strtoupper($type), $dmgDelta, $expDelta);
            $pdo->commit();
            log_activity('stock_' . $type, 'inventory', "Product ID $pid delta $delta at branch $branchId");
            set_flash('success', __('updated_success'));
        } elseif ($action === 'transfer') {
            $from = (int)$_POST['from_branch_id'];
            $to = (int)$_POST['to_branch_id'];
            $pid = (int)$_POST['product_id'];
            $qty = max(0.001, (float)$_POST['quantity']);
            $notes = trim($_POST['notes'] ?? '');
            if ($from === $to) throw new RuntimeException('Source and destination branches must be different.');

            $pdo->beginTransaction();
            $avail = (float)$pdo->query("SELECT COALESCE(quantity,0) FROM product_branch_stock WHERE product_id=$pid AND branch_id=$from")->fetchColumn();
            if ($avail < $qty) throw new RuntimeException("Insufficient stock in source branch (Available: $avail).");
            $cost = (float)$pdo->query("SELECT cost_price FROM products WHERE id = $pid")->fetchColumn();
            $trfNo = generate_code(get_setting('transfer_prefix', 'TRF'), 'stock_transfers', 'transfer_no');
            $pdo->prepare("INSERT INTO stock_transfers (transfer_no, from_branch_id, to_branch_id, user_id, status, notes, completed_at) VALUES (?, ?, ?, ?, 'completed', ?, NOW())")
                ->execute([$trfNo, $from, $to, $userId, $notes]);
            $trfId = (int)$pdo->lastInsertId();
            $pdo->prepare("INSERT INTO stock_transfer_items (transfer_id, product_id, quantity, unit_cost) VALUES (?, ?, ?, ?)")
                ->execute([$trfId, $pid, $qty, $cost]);

            adjust_branch_stock($from, $pid, -$qty, 'transfer_out', $userId, $cost, 'transfer', $trfId, "Transfer out $trfNo");
            adjust_branch_stock($to, $pid, $qty, 'transfer_in', $userId, $cost, 'transfer', $trfId, "Transfer in $trfNo");
            log_activity('stock_transfer', 'inventory', "Transferred $qty of product #$pid ($trfNo)");
            $pdo->commit();
            set_flash('success', "Transfer $trfNo completed!");
        } elseif ($action === 'verify') {
            $counts = $_POST['physical_qty'] ?? [];
            $notes = trim($_POST['notes'] ?? '');
            $pdo->beginTransaction();
            $vNo = generate_code('VER', 'stock_verifications', 'verify_no');
            $pdo->prepare("INSERT INTO stock_verifications (verify_no, branch_id, user_id, notes) VALUES (?, ?, ?, ?)")
                ->execute([$vNo, $branchId, $userId, $notes]);
            $vId = (int)$pdo->lastInsertId();
            $totalVar = 0.0;
            foreach ($counts as $pidRaw => $physRaw) {
                if ($physRaw === '') continue;
                $pid = (int)$pidRaw;
                $phys = max(0, (float)$physRaw);
                $sys = (float)$pdo->query("SELECT COALESCE(quantity,0) FROM product_branch_stock WHERE product_id=$pid AND branch_id=$branchId")->fetchColumn();
                $var = $phys - $sys;
                if (abs($var) < 0.0001) continue;
                $totalVar += $var;
                $cost = (float)$pdo->query("SELECT cost_price FROM products WHERE id=$pid")->fetchColumn();
                $pdo->prepare("INSERT INTO stock_verification_items (verification_id, product_id, system_qty, physical_qty, variance) VALUES (?, ?, ?, ?, ?)")
                    ->execute([$vId, $pid, $sys, $phys, $var]);
                adjust_branch_stock($branchId, $pid, $var, 'verification', $userId, $cost, 'verification', $vId, "Physical count $vNo");
            }
            $pdo->prepare("UPDATE stock_verifications SET total_variance = ? WHERE id = ?")->execute([$totalVar, $vId]);
            log_activity('stock_verify', 'inventory', "Physical verification $vNo variance $totalVar");
            $pdo->commit();
            set_flash('success', "Physical verification $vNo saved and stock reconciled.");
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        set_flash('danger', $e->getMessage());
    }
    redirect('inventory.php?tab=' . urlencode($_POST['redirect_tab'] ?? 'balance'));
}

$tab = $_GET['tab'] ?? 'balance';
$branches = all_branches(true);
$products = $pdo->query("
    SELECT p.*, u.short_name AS unit_name, COALESCE(pbs.quantity,0) AS qty,
           COALESCE(pbs.damaged_qty,0) AS damaged_qty, COALESCE(pbs.expired_qty,0) AS expired_qty
    FROM products p
    LEFT JOIN units u ON u.id = p.unit_id
    LEFT JOIN product_branch_stock pbs ON pbs.product_id = p.id AND pbs.branch_id = $branchId
    WHERE p.status = 'active'
    ORDER BY p.name ASC
")->fetchAll();

$movements = $pdo->query("
    SELECT sm.*, p.name AS product_name, p.sku, u.full_name AS user_name, b.name AS branch_name
    FROM stock_movements sm
    JOIN products p ON p.id = sm.product_id
    JOIN branches b ON b.id = sm.branch_id
    LEFT JOIN users u ON u.id = sm.user_id
    WHERE sm.branch_id = $branchId
    ORDER BY sm.id DESC LIMIT 120
")->fetchAll();

$transfers = $pdo->query("
    SELECT st.*, fb.name AS from_name, tb.name AS to_name, u.full_name AS user_name,
           (SELECT COUNT(*) FROM stock_transfer_items ti WHERE ti.transfer_id = st.id) AS item_count
    FROM stock_transfers st
    JOIN branches fb ON fb.id = st.from_branch_id
    JOIN branches tb ON tb.id = st.to_branch_id
    LEFT JOIN users u ON u.id = st.user_id
    ORDER BY st.id DESC LIMIT 50
")->fetchAll();

$pageTitle = __('inventory');
require_once __DIR__ . '/includes/header.php';
?>

<div class="tabs">
  <button type="button" class="tab-link <?= $tab==='balance'?'active':'' ?>" onclick="switchTab('inv','t-balance',this)"><?= e(__('current_stock')) ?></button>
  <button type="button" class="tab-link <?= $tab==='adjust'?'active':'' ?>" onclick="switchTab('inv','t-adjust',this)"><?= e(__('stock_in')) ?> / <?= e(__('stock_out')) ?> / <?= e(__('damaged_stock')) ?></button>
  <button type="button" class="tab-link <?= $tab==='transfer'?'active':'' ?>" onclick="switchTab('inv','t-transfer',this)"><?= e(__('stock_transfer')) ?></button>
  <button type="button" class="tab-link <?= $tab==='verify'?'active':'' ?>" onclick="switchTab('inv','t-verify',this)"><?= e(__('physical_verification')) ?></button>
  <button type="button" class="tab-link <?= $tab==='history'?'active':'' ?>" onclick="switchTab('inv','t-history',this)"><?= e(__('stock_history')) ?></button>
</div>

<!-- Stock Balance -->
<div id="t-balance" data-tab-group="inv" style="display:<?= $tab==='balance'?'block':'none' ?>;">
  <div class="card">
    <div class="card-header"><h3 class="card-title"><?= e(__('current_stock')) ?> — <?= e(current_branch()['name'] ?? '') ?></h3></div>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th><?= e(__('sku')) ?></th><th><?= e(__('products')) ?></th><th class="text-right"><?= e(__('current_stock')) ?></th><th class="text-right"><?= e(__('reorder_level')) ?></th><th class="text-right"><?= e(__('damaged_stock')) ?></th><th class="text-right"><?= e(__('expired_stock')) ?></th><th class="text-right">Value (Cost)</th></tr></thead>
        <tbody>
        <?php foreach ($products as $p): $low = (float)$p['qty'] <= (float)$p['reorder_level']; ?>
          <tr>
            <td><code><?= e($p['sku']) ?></code></td>
            <td class="fw-bold"><?= e(localized_field($p,'name')) ?></td>
            <td class="text-right"><span class="badge <?= $low?((float)$p['qty']<=0?'badge-danger':'badge-warning'):'badge-success' ?>"><?= e(qty_fmt($p['qty'])) ?> <?= e($p['unit_name']) ?></span></td>
            <td class="text-right text-muted"><?= e(qty_fmt($p['reorder_level'])) ?></td>
            <td class="text-right <?= (float)$p['damaged_qty']>0?'text-danger':'' ?>"><?= e(qty_fmt($p['damaged_qty'])) ?></td>
            <td class="text-right <?= (float)$p['expired_qty']>0?'text-warning':'' ?>"><?= e(qty_fmt($p['expired_qty'])) ?></td>
            <td class="text-right fw-bold"><?= e(money((float)$p['qty'] * (float)$p['cost_price'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Stock In/Out/Adjust/Damaged/Expired -->
<div id="t-adjust" data-tab-group="inv" style="display:<?= $tab==='adjust'?'block':'none' ?>;">
  <div class="card" style="max-width:640px;">
    <div class="card-header"><h3 class="card-title"><?= e(__('stock_in')) ?> / <?= e(__('stock_out')) ?> / <?= e(__('stock_adjustment')) ?></h3></div>
    <div class="card-body">
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="stock_adjust">
        <input type="hidden" name="redirect_tab" value="adjust">
        <div class="form-group">
          <label class="form-label"><?= e(__('products')) ?></label>
          <select name="product_id" class="form-select" required>
            <?php foreach ($products as $p): ?>
              <option value="<?= (int)$p['id'] ?>"><?= e($p['sku']) ?> — <?= e(localized_field($p,'name')) ?> (Stock: <?= e(qty_fmt($p['qty'])) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Movement Type</label>
            <select name="type" id="adj-type" class="form-select" onchange="toggleAdjMode()">
              <option value="in"><?= e(__('stock_in')) ?> (+)</option>
              <option value="out"><?= e(__('stock_out')) ?> (−)</option>
              <option value="damaged"><?= e(__('damaged_stock')) ?> (−)</option>
              <option value="expired"><?= e(__('expired_stock')) ?> (−)</option>
              <option value="adjustment"><?= e(__('stock_adjustment')) ?> (+/-)</option>
            </select>
          </div>
          <div class="form-group" id="adj-qty-wrap">
            <label class="form-label"><?= e(__('quantity')) ?></label>
            <input type="number" step="0.001" min="0.001" name="quantity" class="form-control" value="1">
          </div>
          <div class="form-group" id="adj-signed-wrap" style="display:none;">
            <label class="form-label">Adjustment Delta (+ or -)</label>
            <input type="number" step="0.001" name="signed_qty" class="form-control" value="0" placeholder="e.g. -5 or +10">
          </div>
        </div>
        <div class="form-group"><label class="form-label"><?= e(__('notes')) ?></label><input type="text" name="notes" class="form-control" placeholder="Reason / reference note..."></div>
        <button type="submit" class="btn btn-primary"><?= e(__('save')) ?></button>
      </form>
    </div>
  </div>
</div>

<!-- Inter-Branch Transfer -->
<div id="t-transfer" data-tab-group="inv" style="display:<?= $tab==='transfer'?'block':'none' ?>;">
  <div class="grid grid-2">
    <div class="card">
      <div class="card-header"><h3 class="card-title"><?= e(__('stock_transfer')) ?></h3></div>
      <div class="card-body">
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="transfer">
          <input type="hidden" name="redirect_tab" value="transfer">
          <div class="form-row">
            <div class="form-group"><label class="form-label"><?= e(__('from_branch')) ?></label>
              <select name="from_branch_id" class="form-select">
                <?php foreach ($branches as $br): ?><option value="<?= (int)$br['id'] ?>" <?= (int)$br['id']===$branchId?'selected':'' ?>><?= e($br['name']) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="form-group"><label class="form-label"><?= e(__('to_branch')) ?></label>
              <select name="to_branch_id" class="form-select">
                <?php foreach ($branches as $br): ?><option value="<?= (int)$br['id'] ?>" <?= (int)$br['id']!==$branchId?'selected':'' ?>><?= e($br['name']) ?></option><?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="form-row">
            <div class="form-group"><label class="form-label"><?= e(__('products')) ?></label>
              <select name="product_id" class="form-select">
                <?php foreach ($products as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['sku']) ?> — <?= e($p['name']) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="form-group"><label class="form-label"><?= e(__('quantity')) ?></label><input type="number" name="quantity" step="0.001" min="0.001" class="form-control" value="1" required></div>
          </div>
          <div class="form-group"><label class="form-label"><?= e(__('notes')) ?></label><input type="text" name="notes" class="form-control"></div>
          <button type="submit" class="btn btn-primary">Execute Transfer</button>
        </form>
      </div>
    </div>
    <div class="card">
      <div class="card-header"><h3 class="card-title">Recent Transfers</h3></div>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Transfer No</th><th>Route</th><th>Status</th><th><?= e(__('date')) ?></th></tr></thead>
          <tbody>
          <?php if (!$transfers): ?>
            <tr><td colspan="4" class="text-center text-muted" style="padding:24px;"><?= e(__('no_data')) ?></td></tr>
          <?php else: foreach ($transfers as $tr): ?>
            <tr>
              <td class="fw-bold"><?= e($tr['transfer_no']) ?></td>
              <td><?= e($tr['from_name']) ?> → <?= e($tr['to_name']) ?></td>
              <td><span class="badge badge-success"><?= e(ucfirst($tr['status'])) ?></span></td>
              <td><?= e(date('Y-m-d', strtotime($tr['created_at']))) ?></td>
            </tr>
          <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Physical Stock Verification -->
<div id="t-verify" data-tab-group="inv" style="display:<?= $tab==='verify'?'block':'none' ?>;">
  <div class="card">
    <div class="card-header"><h3 class="card-title"><?= e(__('physical_verification')) ?> — <?= e(current_branch()['name'] ?? '') ?></h3></div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="verify">
      <input type="hidden" name="redirect_tab" value="verify">
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th><?= e(__('sku')) ?></th><th><?= e(__('products')) ?></th><th class="text-right">System Qty</th><th class="text-right">Physical Count</th></tr></thead>
          <tbody>
          <?php foreach ($products as $p): ?>
            <tr>
              <td><code><?= e($p['sku']) ?></code></td>
              <td><?= e(localized_field($p,'name')) ?></td>
              <td class="text-right fw-bold"><?= e(qty_fmt($p['qty'])) ?> <?= e($p['unit_name']) ?></td>
              <td class="text-right" style="width:160px;">
                <input type="number" step="0.001" min="0" name="physical_qty[<?= (int)$p['id'] ?>]" class="form-control" style="height:32px;" placeholder="Leave blank to skip">
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="card-body flex-between">
        <input type="text" name="notes" class="form-control" style="max-width:340px;" placeholder="Verification notes...">
        <button type="submit" class="btn btn-primary">Reconcile Stock</button>
      </div>
    </form>
  </div>
</div>

<!-- Stock History -->
<div id="t-history" data-tab-group="inv" style="display:<?= $tab==='history'?'block':'none' ?>;">
  <div class="card">
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th><?= e(__('date')) ?></th><th><?= e(__('products')) ?></th><th>Type</th><th class="text-right">Before</th><th class="text-right">Change</th><th class="text-right">After</th><th><?= e(__('notes')) ?></th></tr></thead>
        <tbody>
        <?php if (!$movements): ?>
          <tr><td colspan="7" class="text-center text-muted" style="padding:26px;"><?= e(__('no_data')) ?></td></tr>
        <?php else: foreach ($movements as $m): $pos = (float)$m['quantity_change'] >= 0; ?>
          <tr>
            <td><?= e(date('Y-m-d H:i', strtotime($m['created_at']))) ?></td>
            <td><strong><?= e($m['product_name']) ?></strong><div class="text-muted" style="font-size:11px;"><?= e($m['sku']) ?></div></td>
            <td><span class="badge <?= $pos?'badge-success':'badge-warning' ?>"><?= e(strtoupper(str_replace('_',' ',$m['type']))) ?></span></td>
            <td class="text-right"><?= e(qty_fmt($m['before_qty'])) ?></td>
            <td class="text-right fw-bold <?= $pos?'text-success':'text-danger' ?>"><?= $pos?'+':'' ?><?= e(qty_fmt($m['quantity_change'])) ?></td>
            <td class="text-right"><?= e(qty_fmt($m['after_qty'])) ?></td>
            <td class="text-muted"><?= e($m['notes']) ?></td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
function toggleAdjMode() {
  const t = document.getElementById('adj-type').value;
  document.getElementById('adj-qty-wrap').style.display = t === 'adjustment' ? 'none' : 'block';
  document.getElementById('adj-signed-wrap').style.display = t === 'adjustment' ? 'block' : 'none';
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
