<?php
require_once __DIR__ . '/includes/init.php';
require_permission('products');

$pdo = db();
$branchId = current_branch_id();
$userId = (int)current_user()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'save_product') {
            $id = (int)($_POST['id'] ?? 0);
            $sku = trim($_POST['sku'] ?? '') ?: generate_code('PRD', 'products', 'sku');
            $barcode = trim($_POST['barcode'] ?? '') ?: $sku;
            $name = trim($_POST['name'] ?? '');
            $nameSi = trim($_POST['name_si'] ?? '') ?: null;
            $nameTa = trim($_POST['name_ta'] ?? '') ?: null;
            $catId = (int)($_POST['category_id'] ?? 0) ?: null;
            $brandId = (int)($_POST['brand_id'] ?? 0) ?: null;
            $unitId = (int)($_POST['unit_id'] ?? 0) ?: null;
            $secUnitId = (int)($_POST['secondary_unit_id'] ?? 0) ?: null;
            $convFactor = max(0.0001, (float)($_POST['conversion_factor'] ?? 1));
            $cost = max(0, (float)($_POST['cost_price'] ?? 0));
            $sell = max(0, (float)($_POST['selling_price'] ?? 0));
            $wholesale = max(0, (float)($_POST['wholesale_price'] ?? 0));
            $taxRate = max(0, (float)($_POST['tax_rate'] ?? 0));
            $reorder = max(0, (float)($_POST['reorder_level'] ?? 10));
            $desc = trim($_POST['description'] ?? '');
            $hasExpiry = isset($_POST['has_expiry']) ? 1 : 0;
            $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
            $openingStock = (float)($_POST['opening_stock'] ?? 0);

            if ($name === '') throw new RuntimeException('Product name is required.');

            $imgPath = upload_image('image', PRODUCT_UPLOAD_PATH, 'uploads/products');

            if ($id > 0) {
                $sql = "UPDATE products SET sku=?, barcode=?, name=?, name_si=?, name_ta=?, category_id=?, brand_id=?, unit_id=?, secondary_unit_id=?, conversion_factor=?, cost_price=?, selling_price=?, wholesale_price=?, tax_rate=?, reorder_level=?, description=?, has_expiry=?, status=?";
                $params = [$sku, $barcode, $name, $nameSi, $nameTa, $catId, $brandId, $unitId, $secUnitId, $convFactor, $cost, $sell, $wholesale, $taxRate, $reorder, $desc, $hasExpiry, $status];
                if ($imgPath) {
                    $sql .= ", image=?";
                    $params[] = $imgPath;
                }
                $sql .= " WHERE id=?";
                $params[] = $id;
                $pdo->prepare($sql)->execute($params);
                log_activity('update', 'products', "Updated product $name ($sku)");
                set_flash('success', __('updated_success'));
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO products (sku, barcode, name, name_si, name_ta, category_id, brand_id, unit_id, secondary_unit_id, conversion_factor, cost_price, selling_price, wholesale_price, tax_rate, reorder_level, image, description, has_expiry, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$sku, $barcode, $name, $nameSi, $nameTa, $catId, $brandId, $unitId, $secUnitId, $convFactor, $cost, $sell, $wholesale, $taxRate, $reorder, $imgPath, $desc, $hasExpiry, $status]);
                $newId = (int)$pdo->lastInsertId();
                // Initialize stock across branches
                foreach (all_branches(false) as $br) {
                    $qty = ((int)$br['id'] === $branchId) ? $openingStock : 0;
                    if ($qty > 0) {
                        adjust_branch_stock((int)$br['id'], $newId, $qty, 'in', $userId, $cost, 'opening', $newId, 'Opening stock');
                    } else {
                        $pdo->prepare("INSERT IGNORE INTO product_branch_stock (product_id, branch_id, quantity) VALUES (?, ?, 0)")->execute([$newId, (int)$br['id']]);
                    }
                }
                log_activity('create', 'products', "Created product $name ($sku)");
                set_flash('success', __('saved_success'));
            }
        } elseif ($action === 'delete_product') {
            $id = (int)$_POST['id'];
            $pdo->prepare("DELETE FROM products WHERE id = ?")->execute([$id]);
            log_activity('delete', 'products', "Deleted product ID $id");
            set_flash('success', __('deleted_success'));
        } elseif ($action === 'save_category') {
            $cid = (int)($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $nameSi = trim($_POST['name_si'] ?? '') ?: null;
            $nameTa = trim($_POST['name_ta'] ?? '') ?: null;
            $shopType = trim($_POST['shop_type'] ?? 'general');
            if ($cid > 0) {
                $pdo->prepare("UPDATE categories SET name=?, name_si=?, name_ta=?, shop_type=? WHERE id=?")->execute([$name, $nameSi, $nameTa, $shopType, $cid]);
            } else {
                $pdo->prepare("INSERT INTO categories (name, name_si, name_ta, shop_type) VALUES (?, ?, ?, ?)")->execute([$name, $nameSi, $nameTa, $shopType]);
            }
            set_flash('success', __('saved_success'));
        } elseif ($action === 'delete_category') {
            $pdo->prepare("DELETE FROM categories WHERE id = ?")->execute([(int)$_POST['id']]);
            set_flash('success', __('deleted_success'));
        } elseif ($action === 'save_brand') {
            $name = trim($_POST['name'] ?? '');
            $desc = trim($_POST['description'] ?? '');
            $pdo->prepare("INSERT INTO brands (name, description) VALUES (?, ?)")->execute([$name, $desc]);
            set_flash('success', __('saved_success'));
        } elseif ($action === 'delete_brand') {
            $pdo->prepare("DELETE FROM brands WHERE id = ?")->execute([(int)$_POST['id']]);
            set_flash('success', __('deleted_success'));
        } elseif ($action === 'save_unit') {
            $name = trim($_POST['name'] ?? '');
            $short = trim($_POST['short_name'] ?? '');
            $dec = isset($_POST['allow_decimal']) ? 1 : 0;
            $pdo->prepare("INSERT INTO units (name, short_name, allow_decimal) VALUES (?, ?, ?)")->execute([$name, $short, $dec]);
            set_flash('success', __('saved_success'));
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
    redirect('products.php' . (!empty($_POST['redirect_tab']) ? '?tab=' . urlencode($_POST['redirect_tab']) : ''));
}

$tab = $_GET['tab'] ?? 'products';
$q = trim($_GET['q'] ?? '');
$catFilter = (int)($_GET['cat'] ?? 0);

$categories = $pdo->query("SELECT * FROM categories ORDER BY name ASC")->fetchAll();
$brands = $pdo->query("SELECT * FROM brands ORDER BY name ASC")->fetchAll();
$units = $pdo->query("SELECT * FROM units ORDER BY name ASC")->fetchAll();

$sql = "
    SELECT p.*, c.name AS cat_name, b.name AS brand_name, u.short_name AS unit_name, su.short_name AS sec_unit_name,
           COALESCE(pbs.quantity, 0) AS stock_qty
    FROM products p
    LEFT JOIN categories c ON c.id = p.category_id
    LEFT JOIN brands b ON b.id = p.brand_id
    LEFT JOIN units u ON u.id = p.unit_id
    LEFT JOIN units su ON su.id = p.secondary_unit_id
    LEFT JOIN product_branch_stock pbs ON pbs.product_id = p.id AND pbs.branch_id = ?
    WHERE 1=1
";
$params = [$branchId];
if ($catFilter > 0) {
    $sql .= " AND p.category_id = ?";
    $params[] = $catFilter;
}
if ($q !== '') {
    $sql .= " AND (p.name LIKE ? OR p.name_si LIKE ? OR p.name_ta LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ?)";
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
$sql .= " ORDER BY p.id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

// Editing product?
$editProd = null;
if (isset($_GET['edit'])) {
    $es = $pdo->prepare("SELECT * FROM products WHERE id = ?");
    $es->execute([(int)$_GET['edit']]);
    $editProd = $es->fetch();
}

$pageTitle = __('products');
require_once __DIR__ . '/includes/header.php';
?>

<div class="tabs">
  <button type="button" class="tab-link <?= $tab==='products'?'active':'' ?>" onclick="switchTab('prod','t-products',this)"><?= e(__('products')) ?> (<?= count($products) ?>)</button>
  <button type="button" class="tab-link <?= $tab==='categories'?'active':'' ?>" onclick="switchTab('prod','t-categories',this)"><?= e(__('categories')) ?> (<?= count($categories) ?>)</button>
  <button type="button" class="tab-link <?= $tab==='brands'?'active':'' ?>" onclick="switchTab('prod','t-brands',this)"><?= e(__('brands')) ?> (<?= count($brands) ?>)</button>
  <button type="button" class="tab-link <?= $tab==='units'?'active':'' ?>" onclick="switchTab('prod','t-units',this)"><?= e(__('units')) ?> (<?= count($units) ?>)</button>
</div>

<!-- Products Tab -->
<div id="t-products" data-tab-group="prod" style="display:<?= $tab==='products'?'block':'none' ?>;">
  <div class="card">
    <div class="card-body">
      <form method="get" class="toolbar mb-0">
        <div class="toolbar-group">
          <input type="text" name="q" class="form-control" style="width:240px;" placeholder="<?= e(__('search')) ?> SKU, barcode, name..." value="<?= e($q) ?>">
          <select name="cat" class="form-select" style="width:180px;">
            <option value="0"><?= e(__('all_categories')) ?></option>
            <?php foreach ($categories as $c): ?>
              <option value="<?= (int)$c['id'] ?>" <?= $catFilter===(int)$c['id']?'selected':'' ?>><?= e(localized_field($c,'name')) ?></option>
            <?php endforeach; ?>
          </select>
          <button type="submit" class="btn btn-outline"><?= e(__('filter')) ?></button>
        </div>
        <button type="button" class="btn btn-primary" onclick="openModal('modal-product')">+ <?= e(__('add_product')) ?></button>
      </form>
    </div>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Product</th>
            <th><?= e(__('sku')) ?> / <?= e(__('barcode')) ?></th>
            <th><?= e(__('category')) ?></th>
            <th><?= e(__('brand')) ?></th>
            <th class="text-right"><?= e(__('cost_price')) ?></th>
            <th class="text-right"><?= e(__('selling_price')) ?></th>
            <th class="text-right"><?= e(__('current_stock')) ?></th>
            <th><?= e(__('status')) ?></th>
            <th class="text-right"><?= e(__('actions')) ?></th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$products): ?>
          <tr><td colspan="9" class="text-center text-muted" style="padding:28px;"><?= e(__('no_data')) ?></td></tr>
        <?php else: foreach ($products as $p): $low = (float)$p['stock_qty'] <= (float)$p['reorder_level']; ?>
          <tr>
            <td>
              <div class="flex-center">
                <?php if ($p['image']): ?>
                  <img src="<?= e($p['image']) ?>" class="thumb-sm" alt="">
                <?php else: ?>
                  <div class="thumb-sm"><?= e(strtoupper(substr($p['name'],0,2))) ?></div>
                <?php endif; ?>
                <div>
                  <div class="fw-bold"><?= e(localized_field($p,'name')) ?></div>
                  <div class="text-muted" style="font-size:11px;"><?= e($p['unit_name']) ?><?= $p['sec_unit_name'] ? ' (1 '.$p['sec_unit_name'].' = '.qty_fmt($p['conversion_factor']).' '.$p['unit_name'].')' : '' ?></div>
                </div>
              </div>
            </td>
            <td><code><?= e($p['sku']) ?></code><div class="text-muted" style="font-size:11px;"><?= e($p['barcode']) ?></div></td>
            <td><?= e($p['cat_name'] ?: '-') ?></td>
            <td><?= e($p['brand_name'] ?: '-') ?></td>
            <td class="text-right"><?= e(money($p['cost_price'])) ?></td>
            <td class="text-right fw-bold"><?= e(money($p['selling_price'])) ?></td>
            <td class="text-right"><span class="badge <?= $low ? ((float)$p['stock_qty']<=0?'badge-danger':'badge-warning') : 'badge-success' ?>"><?= e(qty_fmt($p['stock_qty'])) ?> <?= e($p['unit_name']) ?></span></td>
            <td><span class="badge <?= $p['status']==='active'?'badge-success':'badge-secondary' ?>"><?= e(__($p['status'])) ?></span></td>
            <td class="text-right" style="white-space:nowrap;">
              <a href="products.php?edit=<?= (int)$p['id'] ?>" class="btn btn-outline btn-sm"><?= e(__('edit')) ?></a>
              <form method="post" style="display:inline;" onsubmit="return confirmBox(event, this, '<?= e(__('confirm_delete')) ?>', 'Delete Product', 'delete')">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete_product">
                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                <button type="submit" class="btn btn-outline btn-sm text-danger"><?= e(__('delete')) ?></button>
              </form>
            </td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Categories Tab -->
<div id="t-categories" data-tab-group="prod" style="display:<?= $tab==='categories'?'block':'none' ?>;">
  <div class="grid grid-2">
    <div class="card">
      <div class="card-header"><h3 class="card-title"><?= e(__('add_new')) ?> — <?= e(__('category')) ?></h3></div>
      <div class="card-body">
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_category">
          <input type="hidden" name="redirect_tab" value="categories">
          <div class="form-group"><label class="form-label"><?= e(__('name')) ?> (English) *</label><input type="text" name="name" class="form-control" required></div>
          <div class="form-row">
            <div class="form-group"><label class="form-label">Name (සිංහල)</label><input type="text" name="name_si" class="form-control"></div>
            <div class="form-group"><label class="form-label">Name (தமிழ்)</label><input type="text" name="name_ta" class="form-control"></div>
          </div>
          <div class="form-group"><label class="form-label"><?= e(__('shop_category')) ?></label>
            <select name="shop_type" class="form-select">
              <?php foreach (SHOP_CATEGORIES as $k=>$label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?>
            </select>
          </div>
          <button type="submit" class="btn btn-primary"><?= e(__('save')) ?></button>
        </form>
      </div>
    </div>
    <div class="card">
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>EN</th><th>සිංහල</th><th>தமிழ்</th><th>Type</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($categories as $c): ?>
            <tr>
              <td class="fw-bold"><?= e($c['name']) ?></td>
              <td><?= e($c['name_si'] ?: '-') ?></td>
              <td><?= e($c['name_ta'] ?: '-') ?></td>
              <td><span class="badge badge-secondary"><?= e($c['shop_type']) ?></span></td>
              <td class="text-right">
                <form method="post" onsubmit="return confirmBox(event, this, '<?= e(__('confirm_delete')) ?>', 'Delete Category', 'delete')">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete_category">
                  <input type="hidden" name="redirect_tab" value="categories">
                  <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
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
</div>

<!-- Brands Tab -->
<div id="t-brands" data-tab-group="prod" style="display:<?= $tab==='brands'?'block':'none' ?>;">
  <div class="grid grid-2">
    <div class="card">
      <div class="card-header"><h3 class="card-title"><?= e(__('add_new')) ?> — <?= e(__('brand')) ?></h3></div>
      <div class="card-body">
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_brand">
          <input type="hidden" name="redirect_tab" value="brands">
          <div class="form-group"><label class="form-label"><?= e(__('name')) ?> *</label><input type="text" name="name" class="form-control" required></div>
          <div class="form-group"><label class="form-label">Description</label><input type="text" name="description" class="form-control"></div>
          <button type="submit" class="btn btn-primary"><?= e(__('save')) ?></button>
        </form>
      </div>
    </div>
    <div class="card">
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th><?= e(__('brand')) ?></th><th>Description</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($brands as $b): ?>
            <tr>
              <td class="fw-bold"><?= e($b['name']) ?></td>
              <td class="text-muted"><?= e($b['description']) ?></td>
              <td class="text-right">
                <form method="post" onsubmit="return confirmBox(event, this, '<?= e(__('confirm_delete')) ?>', 'Delete Brand', 'delete')">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete_brand">
                  <input type="hidden" name="redirect_tab" value="brands">
                  <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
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
</div>

<!-- Units Tab -->
<div id="t-units" data-tab-group="prod" style="display:<?= $tab==='units'?'block':'none' ?>;">
  <div class="grid grid-2">
    <div class="card">
      <div class="card-header"><h3 class="card-title"><?= e(__('add_new')) ?> — <?= e(__('unit')) ?></h3></div>
      <div class="card-body">
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_unit">
          <input type="hidden" name="redirect_tab" value="units">
          <div class="form-row">
            <div class="form-group"><label class="form-label"><?= e(__('name')) ?> *</label><input type="text" name="name" class="form-control" placeholder="Unit Name" required></div>
            <div class="form-group"><label class="form-label">Short Name *</label><input type="text" name="short_name" class="form-control" placeholder="Short Name" required></div>
          </div>
          <div class="form-group"><label><input type="checkbox" name="allow_decimal" value="1"> Allow Decimal Quantities (e.g. 1.5 kg)</label></div>
          <button type="submit" class="btn btn-primary"><?= e(__('save')) ?></button>
        </form>
      </div>
    </div>
    <div class="card">
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th><?= e(__('unit')) ?></th><th>Short</th><th>Decimals</th></tr></thead>
          <tbody>
          <?php foreach ($units as $u): ?>
            <tr><td class="fw-bold"><?= e($u['name']) ?></td><td><code><?= e($u['short_name']) ?></code></td><td><?= $u['allow_decimal']?'Yes':'No' ?></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Add / Edit Product Modal -->
<div class="modal-backdrop <?= ($editProd || isset($_GET['open'])) ? 'open' : '' ?>" id="modal-product">
  <div class="modal modal-lg">
    <div class="modal-header">
      <h3 class="modal-title"><?= $editProd ? e(__('edit')) . ' — ' . e($editProd['name']) : e(__('add_product')) ?></h3>
      <?php if ($editProd): ?><a href="products.php" class="btn btn-ghost btn-sm">&times;</a><?php else: ?><button type="button" class="btn btn-ghost btn-sm" onclick="closeModal('modal-product')">&times;</button><?php endif; ?>
    </div>
    <form method="post" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_product">
      <input type="hidden" name="id" value="<?= (int)($editProd['id'] ?? 0) ?>">
      <div class="modal-body">
        <div class="form-row-3">
          <div class="form-group"><label class="form-label"><?= e(__('name')) ?> (EN) *</label><input type="text" name="name" class="form-control" value="<?= e($editProd['name'] ?? '') ?>" required></div>
          <div class="form-group"><label class="form-label">Name (සිංහල)</label><input type="text" name="name_si" class="form-control" value="<?= e($editProd['name_si'] ?? '') ?>"></div>
          <div class="form-group"><label class="form-label">Name (தமிழ்)</label><input type="text" name="name_ta" class="form-control" value="<?= e($editProd['name_ta'] ?? '') ?>"></div>
        </div>
        <div class="form-row-3">
          <div class="form-group"><label class="form-label"><?= e(__('sku')) ?></label><input type="text" name="sku" class="form-control" value="<?= e($editProd['sku'] ?? '') ?>" placeholder="Auto-generated"></div>
          <div class="form-group"><label class="form-label"><?= e(__('barcode')) ?></label><input type="text" name="barcode" class="form-control" value="<?= e($editProd['barcode'] ?? '') ?>"></div>
          <div class="form-group"><label class="form-label"><?= e(__('status')) ?></label>
            <select name="status" class="form-select">
              <option value="active" <?= ($editProd['status']??'active')==='active'?'selected':'' ?>><?= e(__('active')) ?></option>
              <option value="inactive" <?= ($editProd['status']??'')==='inactive'?'selected':'' ?>><?= e(__('inactive')) ?></option>
            </select>
          </div>
        </div>
        <div class="form-row-3">
          <div class="form-group"><label class="form-label"><?= e(__('category')) ?></label>
            <select name="category_id" class="form-select"><option value="0">—</option>
              <?php foreach ($categories as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)($editProd['category_id']??0)===(int)$c['id']?'selected':'' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="form-group"><label class="form-label"><?= e(__('brand')) ?></label>
            <select name="brand_id" class="form-select"><option value="0">—</option>
              <?php foreach ($brands as $b): ?><option value="<?= (int)$b['id'] ?>" <?= (int)($editProd['brand_id']??0)===(int)$b['id']?'selected':'' ?>><?= e($b['name']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="form-group"><label class="form-label"><?= e(__('unit')) ?></label>
            <select name="unit_id" class="form-select">
              <?php foreach ($units as $u): ?><option value="<?= (int)$u['id'] ?>" <?= (int)($editProd['unit_id']??1)===(int)$u['id']?'selected':'' ?>><?= e($u['name']) ?> (<?= e($u['short_name']) ?>)</option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="form-row-3">
          <div class="form-group"><label class="form-label"><?= e(__('secondary_unit')) ?></label>
            <select name="secondary_unit_id" class="form-select"><option value="0">—</option>
              <?php foreach ($units as $u): ?><option value="<?= (int)$u['id'] ?>" <?= (int)($editProd['secondary_unit_id']??0)===(int)$u['id']?'selected':'' ?>><?= e($u['name']) ?> (<?= e($u['short_name']) ?>)</option><?php endforeach; ?>
            </select>
          </div>
          <div class="form-group"><label class="form-label">Conversion Factor</label><input type="number" step="0.0001" name="conversion_factor" class="form-control" value="<?= e($editProd['conversion_factor'] ?? '1') ?>"></div>
          <div class="form-group"><label class="form-label"><?= e(__('reorder_level')) ?></label><input type="number" step="0.01" name="reorder_level" class="form-control" value="<?= e($editProd['reorder_level'] ?? '10') ?>"></div>
        </div>
        <div class="form-row-3">
          <div class="form-group"><label class="form-label"><?= e(__('cost_price')) ?> *</label><input type="number" step="0.01" name="cost_price" class="form-control" value="<?= e($editProd['cost_price'] ?? '0.00') ?>" required></div>
          <div class="form-group"><label class="form-label"><?= e(__('selling_price')) ?> *</label><input type="number" step="0.01" name="selling_price" class="form-control" value="<?= e($editProd['selling_price'] ?? '0.00') ?>" required></div>
          <div class="form-group"><label class="form-label"><?= e(__('wholesale_price')) ?></label><input type="number" step="0.01" name="wholesale_price" class="form-control" value="<?= e($editProd['wholesale_price'] ?? '0.00') ?>"></div>
        </div>
        <div class="form-row-3">
          <div class="form-group"><label class="form-label">Item Tax %</label><input type="number" step="0.01" name="tax_rate" class="form-control" value="<?= e($editProd['tax_rate'] ?? '0') ?>"></div>
          <?php if (!$editProd): ?>
          <div class="form-group"><label class="form-label">Opening Stock (Active Branch)</label><input type="number" step="0.001" name="opening_stock" class="form-control" value="0"></div>
          <?php endif; ?>
          <div class="form-group"><label class="form-label"><?= e(__('product_image')) ?></label><input type="file" name="image" accept="image/*" class="form-control" style="padding:6px;"></div>
        </div>
        <div class="form-group mb-0"><label><input type="checkbox" name="has_expiry" value="1" <?= !empty($editProd['has_expiry'])?'checked':'' ?>> Track Expiry Date (Pharmacy / Grocery / Bakery)</label></div>
      </div>
      <div class="modal-footer">
        <?php if ($editProd): ?><a href="products.php" class="btn btn-outline"><?= e(__('cancel')) ?></a><?php else: ?><button type="button" class="btn btn-outline" onclick="closeModal('modal-product')"><?= e(__('cancel')) ?></button><?php endif; ?>
        <button type="submit" class="btn btn-primary"><?= e(__('save')) ?></button>
      </div>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
