<?php
require_once __DIR__ . '/includes/init.php';
require_permission('settings');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? 'save_settings';
    try {
        if ($action === 'save_settings') {
            $keys = [
                'shop_name', 'shop_tagline', 'shop_category', 'shop_phone', 'shop_email',
                'shop_address', 'tax_number', 'currency_symbol', 'currency_code',
                'tax_name', 'default_tax_rate', 'default_lang', 'default_theme',
                'receipt_header', 'receipt_footer', 'receipt_paper_width',
                'invoice_prefix', 'po_prefix', 'transfer_prefix',
                'loyalty_points_per_100', 'loyalty_value_per_point',
            ];
            foreach ($keys as $k) {
                if (isset($_POST[$k])) {
                    save_setting($k, trim((string)$_POST[$k]));
                }
            }
            save_setting('loyalty_enabled', isset($_POST['loyalty_enabled']) ? '1' : '0');

            // Custom Shop Logo Upload
            $newLogo = upload_image('shop_logo', LOGO_UPLOAD_PATH, 'uploads/logo');
            if ($newLogo) {
                save_setting('shop_logo', $newLogo);
            }
            if (isset($_POST['remove_logo']) && $_POST['remove_logo'] === '1') {
                save_setting('shop_logo', '');
            }

            // Apply chosen default theme immediately if toggled
            if (in_array($_POST['default_theme'] ?? '', ['light', 'dark'], true)) {
                $_SESSION['theme'] = $_POST['default_theme'];
            }

            log_activity('update', 'settings', 'Updated system settings (Shop: ' . get_setting('shop_name') . ')');
            set_flash('success', __('saved_success'));
        } elseif ($action === 'add_category_presets') {
            $shopCat = $_POST['preset_type'] ?? 'general';
            $presets = [
                'pharmacy' => [['Prescription Drugs','බෙහෙත් වර්ග','மருந்துகள்'],['OTC Medicine','සාමාන්‍ය ඖෂධ','சாதாரண மருந்துகள்'],['Vitamins','විටමින්','வைட்டமின்கள்'],['Medical Devices','වෛද්‍ය උපකරණ','மருத்துவ உபகரணங்கள்']],
                'restaurant' => [['Main Courses','ප්‍රධාන ආහාර','முக்கிய உணவுகள்'],['Fast Food','ක්ෂණික ආහාර','துரித உணவு'],['Desserts','අතුරුපස','இனிப்புகள்'],['Hot & Cold Drinks','උණුසුම්/සිසිල් පාන','சூடான/குளிர் பானங்கள்']],
                'clothing' => [['Men Wear','පිරිමි ඇඳුම්','ஆண்கள் ஆடைகள்'],['Women Wear','කාන්තා ඇඳුම්','பெண்கள் ஆடைகள்'],['Kids Wear','ළමා ඇඳුම්','குழந்தைகள் ஆடைகள்'],['Footwear','පාවහන්','காலணிகள்']],
                'electronics' => [['Smartphones','ස්මාර්ට්ෆෝන්','ஸ்மார்ட்போன்கள்'],['Laptops & PC','ලැප්ටොප්','மடிக்கணினிகள்'],['Audio','ශ්‍රව්‍ය උපකරණ','ஒலி சாதනங்கள்'],['Accessories','උපාංග','துணைக்கருவிகள்']],
                'salon' => [['Hair Care','හිසකෙස් සත්කාර','முடி பராமரிப்பு'],['Skin Care','සම රැකවරණය','தோல் பராமரிப்பு'],['Makeup','ආලේපන','ஒப்பனை'],['Services','සේවා','சேவைகள்']],
                'bakery' => [['Breads','පාන් වර්ග','ரொட்டி வகைகள்'],['Cakes','කේක්','கேக்குகள்'],['Pastries','පේස්ට්‍රි','பேஸ்ட்ரிகள்'],['Snacks','කෙටි ආහාර','சிற்றுண்டிகள்']],
            ];
            $list = $presets[$shopCat] ?? [];
            $ins = db()->prepare("INSERT INTO categories (name, name_si, name_ta, shop_type) VALUES (?, ?, ?, ?)");
            foreach ($list as $c) { $ins->execute([$c[0], $c[1], $c[2], $shopCat]); }
            set_flash('success', 'Category presets added for ' . (SHOP_CATEGORIES[$shopCat] ?? $shopCat) . '!');
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
    redirect('settings.php');
}

$pageTitle = __('settings');
require_once __DIR__ . '/includes/header.php';
?>

<div class="tabs">
  <button type="button" class="tab-link active" onclick="switchTab('set','t-general',this)"><?= e(__('general_settings')) ?></button>
  <button type="button" class="tab-link" onclick="switchTab('set','t-backup',this)"><?= e(__('backup_restore')) ?></button>
</div>

<div id="t-general" data-tab-group="set">
  <form method="post" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save_settings">

    <div class="grid grid-2">
      <!-- Shop Identity & Branding -->
      <div class="card">
        <div class="card-header"><h3 class="card-title">Branding: Logo, Shop Name & Category</h3></div>
        <div class="card-body">
          <div style="display:flex;align-items:center;gap:14px;margin-bottom:16px;padding:12px;background:var(--bg-subtle);border-radius:10px;border:1px solid var(--border);">
            <img src="<?= e(get_logo_url()) ?>" alt="Logo" style="width:64px;height:64px;border-radius:12px;object-fit:contain;background:#fff;border:1px solid var(--border);padding:4px;">
            <div style="flex:1;">
              <label class="form-label"><?= e(__('upload_logo')) ?></label>
              <input type="file" name="shop_logo" accept="image/*" class="form-control" style="padding:6px;height:auto;">
              <label style="font-size:11.5px;color:var(--text-muted);display:inline-flex;align-items:center;gap:4px;margin-top:4px;">
                <input type="checkbox" name="remove_logo" value="1"> Reset to default logo
              </label>
            </div>
          </div>

          <div class="form-group">
            <label class="form-label"><?= e(__('shop_name')) ?> *</label>
            <input type="text" name="shop_name" class="form-control" value="<?= e(get_setting('shop_name')) ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label"><?= e(__('shop_tagline')) ?></label>
            <input type="text" name="shop_tagline" class="form-control" value="<?= e(get_setting('shop_tagline')) ?>">
          </div>
          <div class="form-group">
            <label class="form-label"><?= e(__('shop_category')) ?> (Compatible with all shop types)</label>
            <select name="shop_category" class="form-select">
              <?php foreach (SHOP_CATEGORIES as $k => $lbl): ?>
                <option value="<?= e($k) ?>" <?= get_setting('shop_category')===$k?'selected':'' ?>><?= e($lbl) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-row">
            <div class="form-group"><label class="form-label"><?= e(__('phone')) ?></label><input type="text" name="shop_phone" class="form-control" value="<?= e(get_setting('shop_phone')) ?>"></div>
            <div class="form-group"><label class="form-label"><?= e(__('email')) ?></label><input type="email" name="shop_email" class="form-control" value="<?= e(get_setting('shop_email')) ?>"></div>
          </div>
          <div class="form-group mb-0"><label class="form-label"><?= e(__('address')) ?></label><textarea name="shop_address" class="form-control" rows="2"><?= e(get_setting('shop_address')) ?></textarea></div>
        </div>
      </div>

      <!-- Language, Theme, Currency & Tax -->
      <div class="card">
        <div class="card-header"><h3 class="card-title">Appearance, Language, Currency & Tax</h3></div>
        <div class="card-body">
          <div class="form-row">
            <div class="form-group">
              <label class="form-label"><?= e(__('default_language')) ?></label>
              <select name="default_lang" class="form-select">
                <option value="en" <?= get_setting('default_lang')==='en'?'selected':'' ?>>English</option>
                <option value="si" <?= get_setting('default_lang')==='si'?'selected':'' ?>>සිංහල (Sinhala)</option>
                <option value="ta" <?= get_setting('default_lang')==='ta'?'selected':'' ?>>தமிழ் (Tamil)</option>
              </select>
            </div>
            <div class="form-group">
              <label class="form-label"><?= e(__('default_theme')) ?></label>
              <select name="default_theme" class="form-select">
                <option value="light" <?= get_setting('default_theme')==='light'?'selected':'' ?>>Light Theme</option>
                <option value="dark" <?= get_setting('default_theme')==='dark'?'selected':'' ?>>Dark Theme</option>
              </select>
            </div>
          </div>
          <div class="form-row">
            <div class="form-group"><label class="form-label"><?= e(__('currency_symbol')) ?></label><input type="text" name="currency_symbol" class="form-control" value="<?= e(get_setting('currency_symbol','Rs.')) ?>"></div>
            <div class="form-group"><label class="form-label"><?= e(__('currency_code')) ?></label><input type="text" name="currency_code" class="form-control" value="<?= e(get_setting('currency_code','LKR')) ?>"></div>
          </div>
          <div class="form-row-3">
            <div class="form-group"><label class="form-label"><?= e(__('tax_name')) ?></label><input type="text" name="tax_name" class="form-control" value="<?= e(get_setting('tax_name','VAT')) ?>"></div>
            <div class="form-group"><label class="form-label"><?= e(__('default_tax_rate')) ?></label><input type="number" step="0.01" name="default_tax_rate" class="form-control" value="<?= e(get_setting('default_tax_rate','0')) ?>"></div>
            <div class="form-group"><label class="form-label">Tax Reg No</label><input type="text" name="tax_number" class="form-control" value="<?= e(get_setting('tax_number')) ?>"></div>
          </div>
          <div class="form-row-3">
            <div class="form-group"><label class="form-label">Invoice Prefix</label><input type="text" name="invoice_prefix" class="form-control" value="<?= e(get_setting('invoice_prefix','INV')) ?>"></div>
            <div class="form-group"><label class="form-label">PO Prefix</label><input type="text" name="po_prefix" class="form-control" value="<?= e(get_setting('po_prefix','PO')) ?>"></div>
            <div class="form-group"><label class="form-label">Transfer Prefix</label><input type="text" name="transfer_prefix" class="form-control" value="<?= e(get_setting('transfer_prefix','TRF')) ?>"></div>
          </div>
          <div style="border-top:1px solid var(--border);padding-top:12px;margin-top:6px;">
            <label style="font-weight:600;display:flex;align-items:center;gap:6px;margin-bottom:8px;">
              <input type="checkbox" name="loyalty_enabled" value="1" <?= get_setting('loyalty_enabled','1')==='1'?'checked':'' ?>> <?= e(__('enable_loyalty')) ?>
            </label>
            <div class="form-row">
              <div class="form-group mb-0"><label class="form-label">Points earned per 100 spent</label><input type="number" step="0.1" name="loyalty_points_per_100" class="form-control" value="<?= e(get_setting('loyalty_points_per_100','1')) ?>"></div>
              <div class="form-group mb-0"><label class="form-label">Currency value per 1 point</label><input type="number" step="0.01" name="loyalty_value_per_point" class="form-control" value="<?= e(get_setting('loyalty_value_per_point','1.00')) ?>"></div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><h3 class="card-title">Receipt Customization</h3></div>
      <div class="card-body">
        <div class="form-row-3">
          <div class="form-group"><label class="form-label"><?= e(__('paper_width')) ?></label>
            <select name="receipt_paper_width" class="form-select">
              <option value="80mm" <?= get_setting('receipt_paper_width')==='80mm'?'selected':'' ?>>80mm Thermal</option>
              <option value="58mm" <?= get_setting('receipt_paper_width')==='58mm'?'selected':'' ?>>58mm Thermal</option>
              <option value="A4" <?= get_setting('receipt_paper_width')==='A4'?'selected':'' ?>>A4 Invoice</option>
            </select>
          </div>
          <div class="form-group"><label class="form-label"><?= e(__('receipt_header')) ?></label><input type="text" name="receipt_header" class="form-control" value="<?= e(get_setting('receipt_header')) ?>"></div>
          <div class="form-group"><label class="form-label"><?= e(__('receipt_footer')) ?></label><input type="text" name="receipt_footer" class="form-control" value="<?= e(get_setting('receipt_footer')) ?>"></div>
        </div>
        <button type="submit" class="btn btn-primary btn-lg"><?= e(__('save')) ?> All Settings</button>
      </div>
    </div>
  </form>

  <!-- Shop Category Quick Presets -->
  <div class="card">
    <div class="card-header"><h3 class="card-title">Quick-Load Multilingual Categories by Shop Type</h3></div>
    <div class="card-body flex-center gap-2" style="flex-wrap:wrap;">
      <?php foreach (['pharmacy'=>'Pharmacy','restaurant'=>'Restaurant & Cafe','clothing'=>'Clothing & Fashion','electronics'=>'Electronics','salon'=>'Salon & Cosmetics','bakery'=>'Bakery'] as $pk=>$pl): ?>
      <form method="post" style="display:inline;">
        <?= csrf_field() ?><input type="hidden" name="action" value="add_category_presets"><input type="hidden" name="preset_type" value="<?= e($pk) ?>">
        <button type="submit" class="btn btn-outline btn-sm">+ Load <?= e($pl) ?> Categories</button>
      </form>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<!-- Backup & Restore Tab -->
<div id="t-backup" data-tab-group="set" style="display:none;">
  <div class="grid grid-2">
    <div class="card">
      <div class="card-header"><h3 class="card-title"><?= e(__('download_backup')) ?></h3></div>
      <div class="card-body">
        <p class="text-muted">Download a complete UTF-8 SQL backup of all tables, products, sales, branches, customers, Sinhala/Tamil text, and settings.</p>
        <a href="backup.php?action=download&csrf=<?= e(csrf_token()) ?>" class="btn btn-primary btn-lg"><?= e(__('download_backup')) ?> (.sql)</a>
      </div>
    </div>
    <div class="card">
      <div class="card-header"><h3 class="card-title"><?= e(__('restore_backup')) ?></h3></div>
      <div class="card-body">
        <form method="post" action="backup.php" enctype="multipart/form-data" onsubmit="return confirmBox(event, this, 'Restoring a backup will overwrite existing database tables. Continue?', 'Restore Database Backup', 'warning')">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="restore">
          <div class="form-group"><label class="form-label">Select .sql backup file</label><input type="file" name="sql_file" accept=".sql" class="form-control" style="padding:6px;height:auto;" required></div>
          <button type="submit" class="btn btn-danger"><?= e(__('restore_backup')) ?></button>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
