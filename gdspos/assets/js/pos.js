// OmniPOS Interactive POS Terminal Engine
(function () {
  const cfg = window.POS_CONFIG;
  let products = [];
  let cart = [];
  let activeCat = 0;
  let payMethod = 'cash';
  let currentTotals = { subtotal: 0, discount: 0, loyalty: 0, tax: 0, total: 0 };

  const fmt = (n) => cfg.currency + ' ' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

  async function loadProducts(q = '') {
    const grid = document.getElementById('pos-grid');
    try {
      const url = `api/pos_action.php?action=products&category_id=${activeCat}&q=${encodeURIComponent(q)}`;
      const res = await fetch(url);
      const data = await res.json();
      if (!data.ok) throw new Error(data.error || 'Failed');
      products = data.products || [];
      renderProducts();
    } catch (e) {
      grid.innerHTML = `<div class="text-danger" style="grid-column:1/-1;text-align:center;padding:24px;">${e.message}</div>`;
    }
  }

  function escapeHtml(str) {
    return String(str ?? '').replace(/[&<>"']/g, m => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[m]));
  }

  function renderProducts() {
    const grid = document.getElementById('pos-grid');
    if (!products.length) {
      grid.innerHTML = `<div class="text-muted" style="grid-column:1/-1;text-align:center;padding:30px;">No products found.</div>`;
      return;
    }
    grid.innerHTML = products.map(p => {
      const low = p.stock_qty <= p.reorder_level;
      const oos = p.stock_qty <= 0;
      const initials = (p.display_name || p.name || '?').slice(0, 2).toUpperCase();
      const imgHtml = p.image ? `<img src="${escapeHtml(p.image)}" alt="">` : escapeHtml(initials);
      return `
        <div class="pos-item-card ${oos ? 'out-of-stock' : ''}" onclick="addToCart(${p.id})">
          <span class="pos-stock-badge ${low ? 'low' : ''}">${p.stock_qty} ${escapeHtml(p.unit_name || '')}</span>
          <div class="pos-item-img">${imgHtml}</div>
          <div class="pos-item-name">${escapeHtml(p.display_name || p.name)}</div>
          <div class="flex-between">
            <span class="pos-item-price">${fmt(p.selling_price)}</span>
            <span class="text-muted" style="font-size:10px;">${escapeHtml(p.sku)}</span>
          </div>
        </div>
      `;
    }).join('');
  }

  window.addToCart = function (productId, prodObj = null) {
    const p = prodObj || products.find(x => x.id === productId);
    if (!p) return;
    if (p.stock_qty <= 0) {
      showToast(cfg.strings.out_of_stock + ' (' + (p.display_name || p.name) + ')', 'danger');
      return;
    }
    const existing = cart.find(i => i.product_id === p.id);
    if (existing) {
      if (existing.quantity + 1 > p.stock_qty) {
        showToast(cfg.strings.out_of_stock, 'warning');
        return;
      }
      existing.quantity += 1;
    } else {
      cart.push({
        product_id: p.id,
        name: p.display_name || p.name,
        sku: p.sku,
        unit_price: Number(p.selling_price),
        tax_rate: Number(p.tax_rate || 0),
        quantity: 1,
        discount_amount: 0,
        stock_qty: Number(p.stock_qty),
      });
    }
    renderCart();
  };

  window.updateCartQty = function (idx, val) {
    const item = cart[idx];
    if (!item) return;
    const qty = parseFloat(val);
    if (isNaN(qty) || qty <= 0) {
      cart.splice(idx, 1);
    } else if (qty > item.stock_qty) {
      showToast(cfg.strings.out_of_stock + ' (Max: ' + item.stock_qty + ')', 'warning');
      item.quantity = item.stock_qty;
    } else {
      item.quantity = qty;
    }
    renderCart();
  };

  window.updateCartPrice = function (idx, val) {
    const item = cart[idx];
    if (!item) return;
    const price = parseFloat(val);
    if (!isNaN(price) && price >= 0) {
      item.unit_price = price;
      renderCart();
    }
  };

  window.removeCartItem = function (idx) {
    cart.splice(idx, 1);
    renderCart();
  };

  window.clearCart = function () {
    cart = [];
    document.getElementById('pos-disc-val').value = '0';
    document.getElementById('pos-redeem-pts').value = '0';
    renderCart();
  };

  window.clearCartWithConfirm = function () {
    if (!cart.length) {
      showMessageBox({ type: 'info', title: 'Cart Empty', message: cfg.strings.empty_cart });
      return;
    }
    showMessageBox({
      type: 'warning',
      title: 'Clear Current Bill?',
      message: 'Remove all ' + cart.length + ' item(s) from the active bill?',
      showCancel: true,
      okText: 'Yes, Clear',
      onConfirm: function () {
        clearCart();
        showToast('Cart cleared.', 'info');
      },
    });
  };

  window.onCustomerChange = function () {
    const sel = document.getElementById('pos-customer');
    const opt = sel.options[sel.selectedIndex];
    const disc = parseFloat(opt.getAttribute('data-disc') || '0');
    const pts = parseInt(opt.getAttribute('data-pts') || '0', 10);
    const meta = document.getElementById('customer-meta');
    const redeemRow = document.getElementById('loyalty-redeem-row');

    if (parseInt(sel.value, 10) > 1) {
      meta.style.display = 'flex';
      document.getElementById('cust-disc-label').textContent = `Discount: ${disc}%`;
      document.getElementById('cust-pts-label').textContent = `Points: ${pts}`;
      if (disc > 0) {
        document.getElementById('pos-disc-type').value = 'percent';
        document.getElementById('pos-disc-val').value = disc;
      }
      if (cfg.loyaltyEnabled && pts > 0) {
        redeemRow.style.display = 'flex';
        document.getElementById('pos-redeem-pts').max = pts;
      } else {
        redeemRow.style.display = 'none';
        document.getElementById('pos-redeem-pts').value = 0;
      }
    } else {
      meta.style.display = 'none';
      redeemRow.style.display = 'none';
      document.getElementById('pos-redeem-pts').value = 0;
    }
    renderCart();
  };

  window.renderCart = function () {
    const wrap = document.getElementById('pos-cart-items');
    if (!cart.length) {
      wrap.innerHTML = `<div class="text-center text-muted" style="padding:40px 14px;font-size:13px;">${escapeHtml(cfg.strings.empty_cart)}</div>`;
    } else {
      wrap.innerHTML = cart.map((item, idx) => {
        const lineSub = item.unit_price * item.quantity - item.discount_amount;
        const lineTax = item.tax_rate > 0 ? lineSub * (item.tax_rate / 100) : 0;
        const lineTotal = lineSub + lineTax;
        return `
          <div class="cart-row">
            <div>
              <div class="cart-row-title">${escapeHtml(item.name)}</div>
              <div class="cart-row-meta">${fmt(item.unit_price)} ${item.tax_rate > 0 ? ' + ' + item.tax_rate + '% tax' : ''}</div>
              <div class="cart-qty-ctrl">
                <button type="button" class="cart-qty-btn" onclick="updateCartQty(${idx}, ${item.quantity - 1})">−</button>
                <input type="number" class="cart-qty-input" value="${item.quantity}" min="0.01" step="any" onchange="updateCartQty(${idx}, this.value)">
                <button type="button" class="cart-qty-btn" onclick="updateCartQty(${idx}, ${item.quantity + 1})">+</button>
              </div>
            </div>
            <div style="text-align:right;display:flex;flex-direction:column;justify-content:space-between;align-items:flex-end;">
              <button type="button" class="btn btn-ghost btn-sm text-danger" style="padding:1px 6px;" onclick="removeCartItem(${idx})">&times;</button>
              <strong style="font-size:13px;">${fmt(lineTotal)}</strong>
            </div>
          </div>
        `;
      }).join('');
    }

    let subtotal = 0;
    cart.forEach(item => {
      const lineSub = Math.max(0, item.unit_price * item.quantity - item.discount_amount);
      const lineTax = item.tax_rate > 0 ? lineSub * (item.tax_rate / 100) : 0;
      subtotal += lineSub + lineTax;
    });

    const discType = document.getElementById('pos-disc-type').value;
    const discVal = parseFloat(document.getElementById('pos-disc-val').value || '0') || 0;
    const discount = discType === 'percent'
      ? Math.round(subtotal * Math.min(100, Math.max(0, discVal))) / 100
      : Math.min(subtotal, Math.max(0, discVal));

    const sel = document.getElementById('pos-customer');
    const maxPts = parseInt(sel.options[sel.selectedIndex]?.getAttribute('data-pts') || '0', 10);
    let redeemPts = parseInt(document.getElementById('pos-redeem-pts').value || '0', 10) || 0;
    if (redeemPts > maxPts) redeemPts = maxPts;
    if (redeemPts < 0) redeemPts = 0;
    const loyaltyDisc = cfg.loyaltyEnabled ? Math.min(subtotal - discount, redeemPts * cfg.loyaltyValuePerPoint) : 0;

    const taxRate = Math.max(0, parseFloat(document.getElementById('pos-tax-rate').value || '0') || 0);
    const taxable = Math.max(0, subtotal - discount - loyaltyDisc);
    const tax = taxable * (taxRate / 100);
    const total = taxable + tax;

    currentTotals = { subtotal, discount, loyalty: loyaltyDisc, tax, total, redeemPts };

    document.getElementById('sum-subtotal').textContent = fmt(subtotal);
    document.getElementById('sum-discount').textContent = '-' + fmt(discount);
    document.getElementById('sum-tax').textContent = fmt(tax);
    document.getElementById('sum-total').textContent = fmt(total);

    const lLine = document.getElementById('sum-loyalty-line');
    if (loyaltyDisc > 0) {
      lLine.style.display = 'flex';
      document.getElementById('sum-loyalty').textContent = '-' + fmt(loyaltyDisc);
    } else {
      lLine.style.display = 'none';
    }
  };

  window.openPayModal = function () {
    if (!cart.length) {
      showToast(cfg.strings.empty_cart, 'warning');
      return;
    }
    document.getElementById('pay-grand-total').textContent = fmt(currentTotals.total);
    document.getElementById('pay-tendered').value = currentTotals.total.toFixed(2);
    selectPayMethod('cash', document.querySelector('.pay-method-btn[data-method="cash"]'));
    updatePayCalc();
    openModal('modal-pay');
    setTimeout(() => document.getElementById('pay-tendered').select(), 60);
  };

  window.selectPayMethod = function (method, btn) {
    payMethod = method;
    document.querySelectorAll('.pay-method-btn').forEach(b => {
      b.classList.remove('btn-primary');
      b.classList.add('btn-outline');
    });
    if (btn) {
      btn.classList.remove('btn-outline');
      btn.classList.add('btn-primary');
    }
    if (method === 'credit') {
      document.getElementById('pay-tendered').value = '0.00';
    } else if (method !== 'cash') {
      document.getElementById('pay-tendered').value = currentTotals.total.toFixed(2);
    }
    updatePayCalc();
  };

  window.quickTender = function (amt) {
    const input = document.getElementById('pay-tendered');
    input.value = (amt === 'exact' ? currentTotals.total : amt).toFixed(2);
    updatePayCalc();
  };

  window.updatePayCalc = function () {
    const paid = parseFloat(document.getElementById('pay-tendered').value || '0') || 0;
    const diff = paid - currentTotals.total;
    const box = document.getElementById('pay-change-box');
    if (diff >= 0) {
      box.textContent = 'Change: ' + fmt(diff);
      box.style.color = 'var(--success)';
    } else {
      box.textContent = 'Due: ' + fmt(Math.abs(diff));
      box.style.color = 'var(--danger)';
    }
  };

  window.submitCheckout = async function () {
    const btn = document.getElementById('btn-confirm-pay');
    btn.disabled = true;
    try {
      const payload = {
        action: 'checkout',
        csrf_token: cfg.csrf,
        customer_id: parseInt(document.getElementById('pos-customer').value, 10) || 1,
        items: cart,
        discount_type: document.getElementById('pos-disc-type').value,
        discount_value: parseFloat(document.getElementById('pos-disc-val').value || '0') || 0,
        tax_rate: parseFloat(document.getElementById('pos-tax-rate').value || '0') || 0,
        redeem_points: currentTotals.redeemPts || 0,
        payment_method: payMethod,
        paid_amount: parseFloat(document.getElementById('pay-tendered').value || '0') || 0,
        notes: document.getElementById('pay-notes').value || '',
      };
      const res = await fetch('api/pos_action.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': cfg.csrf },
        body: JSON.stringify(payload),
      });
      const data = await res.json();
      if (!data.ok) throw new Error(data.error || 'Checkout failed');

      closeModal('modal-pay');
      document.getElementById('done-inv').textContent = 'Invoice: ' + data.invoice_no;
      document.getElementById('done-summary').innerHTML =
        `<div><strong>Total:</strong> ${fmt(data.total_amount)}</div>` +
        `<div><strong>Paid:</strong> ${fmt(data.paid_amount)}</div>` +
        (data.change_amount > 0 ? `<div class="text-success"><strong>Change:</strong> ${fmt(data.change_amount)}</div>` : '') +
        (data.due_amount > 0 ? `<div class="text-danger"><strong>Due:</strong> ${fmt(data.due_amount)}</div>` : '');
      document.getElementById('done-print-link').href = data.receipt_url;
      openModal('modal-done');

      clearCart();
      document.getElementById('pay-notes').value = '';
      loadProducts(document.getElementById('pos-search').value);
    } catch (e) {
      showToast(e.message, 'danger');
    } finally {
      btn.disabled = false;
    }
  };

  window.openHoldModal = function () {
    if (!cart.length) {
      showToast(cfg.strings.empty_cart, 'warning');
      return;
    }
    document.getElementById('hold-name-input').value = '';
    openModal('modal-hold');
  };

  window.submitHold = async function () {
    try {
      const res = await fetch('api/pos_action.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': cfg.csrf },
        body: JSON.stringify({
          action: 'hold',
          csrf_token: cfg.csrf,
          customer_id: parseInt(document.getElementById('pos-customer').value, 10) || 1,
          items: cart,
          discount_type: document.getElementById('pos-disc-type').value,
          discount_value: parseFloat(document.getElementById('pos-disc-val').value || '0') || 0,
          tax_rate: parseFloat(document.getElementById('pos-tax-rate').value || '0') || 0,
          hold_name: document.getElementById('hold-name-input').value || 'Held Bill',
        }),
      });
      const data = await res.json();
      if (!data.ok) throw new Error(data.error || 'Could not hold sale');
      closeModal('modal-hold');
      clearCart();
      showToast('Sale placed on hold (' + data.invoice_no + ')', 'success');
      refreshHeldBadge();
    } catch (e) {
      showToast(e.message, 'danger');
    }
  };

  async function refreshHeldBadge() {
    const res = await fetch('api/pos_action.php?action=held_list');
    const data = await res.json();
    if (data.ok) {
      document.getElementById('held-badge').textContent = (data.held || []).length;
    }
  }

  window.openHeldModal = async function () {
    openModal('modal-held-list');
    const body = document.getElementById('held-list-body');
    body.innerHTML = 'Loading...';
    const res = await fetch('api/pos_action.php?action=held_list');
    const data = await res.json();
    const list = data.held || [];
    document.getElementById('held-badge').textContent = list.length;
    if (!list.length) {
      body.innerHTML = '<div class="text-center text-muted" style="padding:24px;">No held sales right now.</div>';
      return;
    }
    body.innerHTML = list.map(h => `
      <div class="flex-between" style="padding:10px 12px;border:1px solid var(--border);border-radius:8px;margin-bottom:8px;">
        <div>
          <div class="fw-bold">${escapeHtml(h.hold_name || h.invoice_no)}</div>
          <div class="text-muted" style="font-size:11.5px;">${escapeHtml(h.invoice_no)} · ${h.item_count} items · ${fmt(h.total_amount)}</div>
        </div>
        <div class="flex-center gap-2">
          <button type="button" class="btn btn-primary btn-sm" onclick="resumeHeld(${h.id})">Resume</button>
          <button type="button" class="btn btn-outline btn-sm text-danger" onclick="deleteHeld(${h.id})">&times;</button>
        </div>
      </div>
    `).join('');
  };

  window.resumeHeld = async function (id) {
    const res = await fetch('api/pos_action.php?action=resume_held&id=' + id);
    const data = await res.json();
    if (!data.ok) { showToast(data.error, 'danger'); return; }
    cart = (data.items || []).map(it => ({
      product_id: Number(it.product_id),
      name: it.product_name,
      sku: it.sku,
      unit_price: Number(it.unit_price),
      tax_rate: Number(it.tax_rate || 0),
      quantity: Number(it.quantity),
      discount_amount: Number(it.discount_amount || 0),
      stock_qty: Number(it.stock_qty || 0),
    }));
    if (data.sale.customer_id) document.getElementById('pos-customer').value = data.sale.customer_id;
    document.getElementById('pos-disc-type').value = data.sale.discount_type || 'fixed';
    document.getElementById('pos-disc-val').value = data.sale.discount_value || 0;
    document.getElementById('pos-tax-rate').value = data.sale.tax_rate || 0;
    closeModal('modal-held-list');
    renderCart();
    refreshHeldBadge();
    showToast('Held sale resumed.', 'success');
  };

  window.deleteHeld = async function (id) {
    await fetch('api/pos_action.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': cfg.csrf },
      body: JSON.stringify({ action: 'delete_held', csrf_token: cfg.csrf, id }),
    });
    openHeldModal();
  };

  window.submitQuickCustomer = async function () {
    const name = document.getElementById('qc-name').value.trim();
    if (!name) { showToast('Name is required.', 'warning'); return; }
    const res = await fetch('api/pos_action.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': cfg.csrf },
      body: JSON.stringify({
        action: 'quick_customer',
        csrf_token: cfg.csrf,
        name,
        phone: document.getElementById('qc-phone').value.trim(),
        email: document.getElementById('qc-email').value.trim(),
      }),
    });
    const data = await res.json();
    if (!data.ok) { showToast(data.error, 'danger'); return; }
    const sel = document.getElementById('pos-customer');
    const opt = document.createElement('option');
    opt.value = data.customer.id;
    opt.textContent = data.customer.name + (data.customer.phone ? ' (' + data.customer.phone + ')' : '');
    opt.setAttribute('data-disc', '0');
    opt.setAttribute('data-pts', '0');
    sel.appendChild(opt);
    sel.value = data.customer.id;
    document.getElementById('qc-name').value = '';
    document.getElementById('qc-phone').value = '';
    document.getElementById('qc-email').value = '';
    closeModal('modal-quick-cust');
    onCustomerChange();
    showToast('Customer added!', 'success');
  };

  // Init listeners
  document.addEventListener('DOMContentLoaded', () => {
    loadProducts();
    document.querySelectorAll('.pos-cat-btn').forEach(btn => {
      btn.addEventListener('click', () => {
        document.querySelectorAll('.pos-cat-btn').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        activeCat = parseInt(btn.getAttribute('data-cat'), 10) || 0;
        loadProducts(document.getElementById('pos-search').value);
      });
    });

    const search = document.getElementById('pos-search');
    let timer = null;
    search.addEventListener('input', () => {
      clearTimeout(timer);
      timer = setTimeout(() => loadProducts(search.value.trim()), 180);
    });
    search.addEventListener('keydown', async (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
        const code = search.value.trim();
        if (!code) return;
        const res = await fetch(`api/pos_action.php?action=barcode&code=${encodeURIComponent(code)}`);
        const data = await res.json();
        if (data.ok && data.product) {
          addToCart(data.product.id, data.product);
          search.value = '';
          loadProducts('');
        } else {
          loadProducts(code);
        }
      }
    });

    // POS Keyboard Function Keys
    document.addEventListener('keydown', (e) => {
      const payOpen = document.getElementById('modal-pay')?.classList.contains('open');
      const holdOpen = document.getElementById('modal-hold')?.classList.contains('open');
      switch (e.key) {
        case 'F2':
          e.preventDefault();
          search.focus();
          search.select();
          break;
        case 'F3':
          e.preventDefault();
          document.getElementById('pos-customer')?.focus();
          break;
        case 'F4':
          e.preventDefault();
          if (holdOpen) submitHold(); else openHoldModal();
          break;
        case 'F6':
          e.preventDefault();
          openHeldModal();
          break;
        case 'F7':
          e.preventDefault();
          clearCartWithConfirm();
          break;
        case 'F8':
          e.preventDefault();
          const disc = document.getElementById('pos-disc-val');
          if (disc) { disc.focus(); disc.select(); }
          break;
        case 'F9':
          e.preventDefault();
          openPayModal();
          break;
        case 'F10':
          e.preventDefault();
          if (payOpen) {
            submitCheckout();
          } else if (cart.length) {
            openPayModal();
          } else {
            showMessageBox({ type: 'info', title: 'Cart Empty', message: cfg.strings.empty_cart });
          }
          break;
      }
    });
  });
})();
