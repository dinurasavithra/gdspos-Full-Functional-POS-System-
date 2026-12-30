<?php
require_once __DIR__ . '/includes/init.php';
require_permission('pos');

$pdo = db();
$branchId = current_branch_id();
$categories = $pdo->query("SELECT * FROM categories WHERE status='active' ORDER BY name ASC")->fetchAll();
$customers = $pdo->query("SELECT id, code, name, phone, discount_percent, loyalty_points, outstanding_balance FROM customers WHERE status='active' ORDER BY id ASC")->fetchAll();
$heldCount = (int)$pdo->query("SELECT COUNT(*) FROM sales WHERE branch_id = $branchId AND status = 'held'")->fetchColumn();

$posConfig = [
    'currency' => get_setting('currency_symbol', 'Rs.'),
    'taxName' => get_setting('tax_name', 'VAT'),
    'defaultTaxRate' => active_tax_rate(),
    'loyaltyEnabled' => get_setting('loyalty_enabled', '1') === '1',
    'loyaltyValuePerPoint' => (float)get_setting('loyalty_value_per_point', 1.0),
    'csrf' => csrf_token(),
    'lang' => current_lang(),
    'customers' => $customers,
    'strings' => [
        'empty_cart' => __('empty_cart'),
        'out_of_stock' => __('out_of_stock'),
        'walk_in' => __('walk_in_customer'),
    ],
];

$pageTitle = __('pos');
$extraScripts = '<script>window.POS_CONFIG = ' . json_encode($posConfig, JSON_UNESCAPED_UNICODE) . ';</script>'
              . '<script src="assets/js/pos.js?v=2.1"></script>';
require_once __DIR__ . '/includes/header.php';
?>

<div class="pos-layout">
  <!-- LEFT: Product Search & Grid -->
  <section class="pos-products-pane">
    <div class="pos-search-bar">
      <div style="position:relative;flex:1;display:flex;align-items:center;">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="position:absolute;left:11px;color:var(--text-muted);pointer-events:none;"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
        <input type="text" id="pos-search" class="form-control" style="padding-left:34px;padding-right:42px;" placeholder="<?= e(__('scan_barcode')) ?>" autocomplete="off" autofocus>
        <kbd class="kbd" style="position:absolute;right:8px;">F2</kbd>
      </div>
      <button type="button" class="btn btn-outline" onclick="openHeldModal()" title="Held Sales (F6)">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/></svg>
        <?= e(__('resume_sale')) ?> <span class="badge badge-warning" id="held-badge"><?= $heldCount ?></span> <kbd class="kbd">F6</kbd>
      </button>
      <a href="sales.php" class="btn btn-outline" title="<?= e(__('sales_returns')) ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 14 4 9 9 4"/><path d="M20 20v-7a4 4 0 0 0-4-4H4"/></svg>
        <?= e(__('return_refund')) ?>
      </a>
    </div>
    <div class="pos-cats" id="pos-cats">
      <button type="button" class="pos-cat-btn active" data-cat="0"><?= e(__('all_categories')) ?></button>
      <?php foreach ($categories as $cat): ?>
        <button type="button" class="pos-cat-btn" data-cat="<?= (int)$cat['id'] ?>"><?= e(localized_field($cat, 'name')) ?></button>
      <?php endforeach; ?>
    </div>
    <div class="pos-grid" id="pos-grid">
      <div class="text-muted" style="padding:20px;grid-column:1/-1;text-align:center;">Loading products...</div>
    </div>
  </section>

  <!-- RIGHT: Active Cart -->
  <section class="pos-cart-pane">
    <div class="pos-cart-header">
      <div class="flex-between">
        <strong style="font-size:14.5px;" class="flex-center gap-2">
          <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
          <?= e(__('cart')) ?>
        </strong>
        <button type="button" class="btn btn-ghost btn-sm text-danger" onclick="clearCartWithConfirm()" title="Clear Cart (F7)">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:14px;height:14px;"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>
          <?= e(__('clear_cart')) ?> <kbd class="kbd">F7</kbd>
        </button>
      </div>
      <div style="display:flex;gap:6px;">
        <select id="pos-customer" class="form-select" style="height:34px;font-size:12.5px;" onchange="onCustomerChange()">
          <?php foreach ($customers as $c): ?>
            <option value="<?= (int)$c['id'] ?>" data-disc="<?= (float)$c['discount_percent'] ?>" data-pts="<?= (int)$c['loyalty_points'] ?>">
              <?= e($c['name']) ?><?= $c['phone'] ? ' (' . e($c['phone']) . ')' : '' ?>
            </option>
          <?php endforeach; ?>
        </select>
        <button type="button" class="btn btn-outline btn-sm" onclick="openModal('modal-quick-cust')" title="Add Customer">+</button>
      </div>
      <div id="customer-meta" style="display:none;font-size:11.5px;color:var(--text-muted);justify-content:space-between;">
        <span id="cust-disc-label"></span>
        <span id="cust-pts-label"></span>
      </div>
    </div>

    <div class="pos-cart-items" id="pos-cart-items">
      <div class="text-center text-muted" style="padding:40px 14px;font-size:13px;"><?= e(__('empty_cart')) ?></div>
    </div>

    <div class="pos-cart-summary">
      <div class="form-row mb-2" style="gap:8px;">
        <div>
          <label class="form-label" style="font-size:11px;margin-bottom:2px;"><?= e(__('discount')) ?></label>
          <div style="display:flex;gap:4px;">
            <select id="pos-disc-type" class="form-select" style="width:58px;height:30px;padding:0 4px;font-size:12px;" onchange="renderCart()">
              <option value="fixed"><?= e(get_setting('currency_symbol','Rs.')) ?></option>
              <option value="percent">%</option>
            </select>
            <input type="number" id="pos-disc-val" class="form-control" style="height:30px;font-size:12px;" value="0" min="0" step="0.01" oninput="renderCart()">
          </div>
        </div>
        <div>
          <label class="form-label" style="font-size:11px;margin-bottom:2px;"><?= e(get_setting('tax_name','VAT')) ?> %</label>
          <input type="number" id="pos-tax-rate" class="form-control" style="height:30px;font-size:12px;" value="<?= e((string)active_tax_rate()) ?>" min="0" max="100" step="0.01" oninput="renderCart()">
        </div>
      </div>

      <div id="loyalty-redeem-row" style="display:none;margin-bottom:6px;align-items:center;justify-content:space-between;gap:8px;">
        <label style="font-size:11.5px;color:var(--text-muted);"><?= e(__('redeem_points')) ?>:</label>
        <input type="number" id="pos-redeem-pts" class="form-control" style="width:90px;height:28px;font-size:12px;" value="0" min="0" oninput="renderCart()">
      </div>

      <div class="summary-line"><span><?= e(__('subtotal')) ?></span><span id="sum-subtotal">0.00</span></div>
      <div class="summary-line"><span><?= e(__('discount')) ?></span><span id="sum-discount" class="text-danger">-0.00</span></div>
      <div class="summary-line" id="sum-loyalty-line" style="display:none;"><span><?= e(__('loyalty_points')) ?></span><span id="sum-loyalty" class="text-success">-0.00</span></div>
      <div class="summary-line"><span><?= e(get_setting('tax_name','VAT')) ?></span><span id="sum-tax">0.00</span></div>
      <div class="summary-total"><span><?= e(__('total')) ?></span><span id="sum-total">0.00</span></div>

      <div class="pos-actions">
        <button type="button" class="btn btn-warning" onclick="openHoldModal()" title="Hold Sale (F4)">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/></svg>
          <?= e(__('hold_sale')) ?> <kbd class="kbd kbd-on-warn">F4</kbd>
        </button>
        <button type="button" class="btn btn-success btn-lg" onclick="openPayModal()" title="Pay Now (F9)">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>
          <?= e(__('pay_now')) ?> <kbd class="kbd kbd-on-primary">F9</kbd>
        </button>
      </div>
    </div>
  </section>
</div>

<div class="pos-hotkey-bar no-print">
  <span><kbd class="kbd">F1</kbd> Shortcuts</span>
  <span><kbd class="kbd">F2</kbd> Search / Barcode</span>
  <span><kbd class="kbd">F3</kbd> Customer</span>
  <span><kbd class="kbd">F4</kbd> Hold</span>
  <span><kbd class="kbd">F6</kbd> Held Bills</span>
  <span><kbd class="kbd">F7</kbd> Clear</span>
  <span><kbd class="kbd">F8</kbd> Discount</span>
  <span><kbd class="kbd">F9</kbd> Pay</span>
  <span><kbd class="kbd">F10</kbd> Complete & Print</span>
  <span><kbd class="kbd">Alt+T</kbd> Theme</span>
</div>

<!-- Payment Modal -->
<div class="modal-backdrop" id="modal-pay">
  <div class="modal">
    <div class="modal-header">
      <h3 class="modal-title"><?= e(__('complete_sale')) ?></h3>
      <button type="button" class="btn btn-ghost btn-sm" onclick="closeModal('modal-pay')">&times;</button>
    </div>
    <div class="modal-body">
      <div style="text-align:center;background:var(--primary-soft);border-radius:10px;padding:14px;margin-bottom:16px;">
        <div class="text-muted" style="font-size:12px;"><?= e(__('total')) ?></div>
        <div id="pay-grand-total" style="font-size:30px;font-weight:800;color:var(--primary);">0.00</div>
      </div>

      <div class="form-group">
        <label class="form-label"><?= e(__('payment_method')) ?></label>
        <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:6px;">
          <button type="button" class="btn btn-primary pay-method-btn" data-method="cash" onclick="selectPayMethod('cash',this)"><?= e(__('cash')) ?></button>
          <button type="button" class="btn btn-outline pay-method-btn" data-method="card" onclick="selectPayMethod('card',this)"><?= e(__('card')) ?></button>
          <button type="button" class="btn btn-outline pay-method-btn" data-method="bank_transfer" onclick="selectPayMethod('bank_transfer',this)">Bank</button>
          <button type="button" class="btn btn-outline pay-method-btn" data-method="credit" onclick="selectPayMethod('credit',this)"><?= e(__('credit')) ?></button>
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label class="form-label"><?= e(__('amount_tendered')) ?></label>
          <input type="number" id="pay-tendered" class="form-control" step="0.01" min="0" style="font-size:18px;font-weight:700;height:44px;" oninput="updatePayCalc()">
        </div>
        <div class="form-group">
          <label class="form-label"><?= e(__('change')) ?> / <?= e(__('due')) ?></label>
          <div id="pay-change-box" style="height:44px;border-radius:8px;background:var(--bg-subtle);border:1px solid var(--border);display:flex;align-items:center;padding:0 12px;font-size:18px;font-weight:700;">0.00</div>
        </div>
      </div>

      <div class="flex-center gap-2 mb-3" style="flex-wrap:wrap;">
        <button type="button" class="btn btn-outline btn-sm" onclick="quickTender('exact')">Exact</button>
        <button type="button" class="btn btn-outline btn-sm" onclick="quickTender(500)">500</button>
        <button type="button" class="btn btn-outline btn-sm" onclick="quickTender(1000)">1,000</button>
        <button type="button" class="btn btn-outline btn-sm" onclick="quickTender(2000)">2,000</button>
        <button type="button" class="btn btn-outline btn-sm" onclick="quickTender(5000)">5,000</button>
      </div>

      <div class="form-group mb-0">
        <label class="form-label"><?= e(__('notes')) ?></label>
        <input type="text" id="pay-notes" class="form-control" placeholder="<?= e(__('notes')) ?>">
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-outline" onclick="closeModal('modal-pay')"><?= e(__('cancel')) ?></button>
      <button type="button" class="btn btn-success btn-lg" id="btn-confirm-pay" onclick="submitCheckout()">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
        <?= e(__('complete_sale')) ?> & <?= e(__('print_receipt')) ?> <kbd class="kbd kbd-on-primary">F10</kbd>
      </button>
    </div>
  </div>
</div>

<!-- Hold Sale Modal -->
<div class="modal-backdrop" id="modal-hold">
  <div class="modal modal-sm">
    <div class="modal-header">
      <h3 class="modal-title"><?= e(__('hold_sale')) ?></h3>
      <button type="button" class="btn btn-ghost btn-sm" onclick="closeModal('modal-hold')">&times;</button>
    </div>
    <div class="modal-body">
      <div class="form-group mb-0">
        <label class="form-label"><?= e(__('hold_label')) ?></label>
        <input type="text" id="hold-name-input" class="form-control" placeholder="<?= e(__('hold_label')) ?>">
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-outline" onclick="closeModal('modal-hold')"><?= e(__('cancel')) ?></button>
      <button type="button" class="btn btn-warning" onclick="submitHold()"><?= e(__('hold_sale')) ?></button>
    </div>
  </div>
</div>

<!-- Held Sales Modal -->
<div class="modal-backdrop" id="modal-held-list">
  <div class="modal">
    <div class="modal-header">
      <h3 class="modal-title"><?= e(__('resume_sale')) ?></h3>
      <button type="button" class="btn btn-ghost btn-sm" onclick="closeModal('modal-held-list')">&times;</button>
    </div>
    <div class="modal-body" id="held-list-body">Loading...</div>
  </div>
</div>

<!-- Quick Add Customer Modal -->
<div class="modal-backdrop" id="modal-quick-cust">
  <div class="modal modal-sm">
    <div class="modal-header">
      <h3 class="modal-title"><?= e(__('add_new')) ?> — <?= e(__('customers')) ?></h3>
      <button type="button" class="btn btn-ghost btn-sm" onclick="closeModal('modal-quick-cust')">&times;</button>
    </div>
    <div class="modal-body">
      <div class="form-group">
        <label class="form-label"><?= e(__('name')) ?> *</label>
        <input type="text" id="qc-name" class="form-control" required>
      </div>
      <div class="form-group">
        <label class="form-label"><?= e(__('phone')) ?></label>
        <input type="text" id="qc-phone" class="form-control">
      </div>
      <div class="form-group mb-0">
        <label class="form-label"><?= e(__('email')) ?></label>
        <input type="email" id="qc-email" class="form-control">
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-outline" onclick="closeModal('modal-quick-cust')"><?= e(__('cancel')) ?></button>
      <button type="button" class="btn btn-primary" onclick="submitQuickCustomer()"><?= e(__('save')) ?></button>
    </div>
  </div>
</div>

<!-- Sale Complete Modal -->
<div class="modal-backdrop" id="modal-done">
  <div class="modal modal-sm" style="text-align:center;">
    <div class="modal-body" style="padding:28px;">
      <div style="width:56px;height:56px;border-radius:50%;background:var(--success-soft);color:var(--success);display:flex;align-items:center;justify-content:center;margin:0 auto 12px;">
        <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
      </div>
      <h3 style="margin:0 0 4px;">Sale Completed!</h3>
      <div id="done-inv" class="text-muted mb-3"></div>
      <div id="done-summary" style="background:var(--bg-subtle);border-radius:10px;padding:12px;margin-bottom:18px;font-size:13.5px;"></div>
      <div style="display:flex;gap:8px;">
        <a id="done-print-link" href="#" target="_blank" class="btn btn-primary btn-block"><?= e(__('print_receipt')) ?></a>
        <button type="button" class="btn btn-outline btn-block" onclick="closeModal('modal-done');document.getElementById('pos-search').focus();"><?= e(__('new_sale')) ?></button>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
