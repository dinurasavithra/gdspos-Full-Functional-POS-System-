// OmniPOS Core Frontend Helpers — Message Boxes, Icons, Theme & Keyboard Function Keys
(function () {
  let msgConfirmCallback = null;

  const ICONS = {
    info: '<svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>',
    success: '<svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><circle cx="12" cy="12" r="10"/><polyline points="8.5 12.5 11 15 16 9.5"/></svg>',
    warning: '<svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
    danger: '<svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>',
    delete: '<svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>',
  };

  window.openModal = function (id) {
    const el = document.getElementById(id);
    if (el) el.classList.add('open');
  };

  window.closeModal = function (id) {
    const el = document.getElementById(id);
    if (el) el.classList.remove('open');
  };

  window.openShortcutsModal = function () {
    openModal('modal-shortcuts');
  };

  // Styled In-Page Message Box (NO native browser alert/confirm popup)
  window.showMessageBox = function (opts) {
    const o = typeof opts === 'string' ? { message: opts } : (opts || {});
    const type = o.type || 'info';
    const box = document.getElementById('app-msg-box');
    if (!box) return;

    const iconWrap = document.getElementById('msg-box-icon');
    const titleEl = document.getElementById('msg-box-title');
    const textEl = document.getElementById('msg-box-text');
    const cancelBtn = document.getElementById('msg-box-cancel');
    const okBtn = document.getElementById('msg-box-ok');
    const okLabel = document.getElementById('msg-box-ok-label');

    iconWrap.className = 'msg-box-icon msg-' + (type === 'delete' ? 'danger' : type);
    iconWrap.innerHTML = ICONS[type] || ICONS.info;

    const defaultTitles = {
      info: 'Information',
      success: 'Success',
      warning: 'Please Confirm',
      danger: 'Attention',
      delete: 'Confirm Delete',
    };
    titleEl.textContent = o.title || defaultTitles[type] || 'Notice';
    textEl.textContent = o.message || '';

    cancelBtn.style.display = o.showCancel ? 'inline-flex' : 'none';
    okLabel.textContent = o.okText || (o.showCancel ? 'Confirm' : 'OK');
    okBtn.className = 'btn ' + (type === 'danger' || type === 'delete' ? 'btn-danger' : (type === 'warning' ? 'btn-warning' : 'btn-primary'));

    msgConfirmCallback = typeof o.onConfirm === 'function' ? o.onConfirm : null;

    okBtn.onclick = function () {
      const cb = msgConfirmCallback;
      msgConfirmCallback = null;
      box.classList.remove('open');
      if (cb) cb();
    };
    cancelBtn.onclick = function () {
      msgConfirmCallback = null;
      box.classList.remove('open');
    };

    box.classList.add('open');
    setTimeout(() => okBtn.focus(), 40);
  };

  // Form confirmation using styled Message Box (returns false to prevent native submit)
  window.confirmBox = function (event, formEl, msg, title, type) {
    if (event) event.preventDefault();
    showMessageBox({
      type: type || 'delete',
      title: title || 'Confirm Action',
      message: msg || 'Are you sure you want to proceed?',
      showCancel: true,
      okText: type === 'warning' ? 'Yes, Proceed' : 'Yes, Delete',
      onConfirm: function () {
        if (formEl) HTMLFormElement.prototype.submit.call(formEl);
      },
    });
    return false;
  };

  // Backward-compatible wrapper (always uses Message Box, never window.confirm)
  window.confirmDelete = function (msg) {
    const activeForm = document.activeElement && document.activeElement.form ? document.activeElement.form : null;
    showMessageBox({
      type: 'delete',
      title: 'Confirm Action',
      message: msg || 'Are you sure you want to delete this record?',
      showCancel: true,
      okText: 'Confirm',
      onConfirm: function () {
        if (activeForm) HTMLFormElement.prototype.submit.call(activeForm);
      },
    });
    return false;
  };

  // Stylish Toast Notification Box with Icon
  window.showToast = function (message, type = 'info') {
    let wrap = document.getElementById('toast-container');
    if (!wrap) {
      wrap = document.createElement('div');
      wrap.id = 'toast-container';
      wrap.className = 'toast-container';
      document.body.appendChild(wrap);
    }
    const toast = document.createElement('div');
    toast.className = 'toast ' + type;
    const ico = (ICONS[type] || ICONS.info).replace(/width="30" height="30"/g, 'width="18" height="18"');
    const iconSpan = document.createElement('span');
    iconSpan.className = 'toast-icon';
    iconSpan.innerHTML = ico;
    const msgSpan = document.createElement('span');
    msgSpan.textContent = message;
    toast.appendChild(iconSpan);
    toast.appendChild(msgSpan);
    wrap.appendChild(toast);
    setTimeout(() => {
      toast.style.opacity = '0';
      toast.style.transition = 'opacity 0.25s';
      setTimeout(() => toast.remove(), 260);
    }, 3400);
  };

  window.toggleTheme = function () {
    const html = document.documentElement;
    const current = html.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
    const next = current === 'dark' ? 'light' : 'dark';
    html.setAttribute('data-theme', next);
    localStorage.setItem('omnipos_theme', next);
    fetch('?set_theme=' + encodeURIComponent(next), { method: 'GET', credentials: 'same-origin' }).catch(() => {});
    const iconSun = document.getElementById('theme-icon-sun');
    const iconMoon = document.getElementById('theme-icon-moon');
    if (iconSun && iconMoon) {
      iconSun.style.display = next === 'dark' ? 'block' : 'none';
      iconMoon.style.display = next === 'dark' ? 'none' : 'block';
    }
    showToast(next === 'dark' ? 'Dark theme enabled' : 'Light theme enabled', 'info');
  };

  window.cycleLanguage = function () {
    const langs = ['en', 'si', 'ta'];
    const cur = document.documentElement.getAttribute('lang') || 'en';
    const next = langs[(langs.indexOf(cur) + 1) % langs.length];
    location.href = '?set_lang=' + next;
  };

  window.toggleSidebar = function (forceState) {
    const sb = document.getElementById('sidebar');
    const bd = document.getElementById('sidebar-backdrop');
    if (!sb) return;
    const willOpen = typeof forceState === 'boolean' ? forceState : !sb.classList.contains('open');
    sb.classList.toggle('open', willOpen);
    if (bd) bd.classList.toggle('open', willOpen);
    document.body.style.overflow = (willOpen && window.innerWidth <= 900) ? 'hidden' : '';
  };

  window.addEventListener('resize', function () {
    if (window.innerWidth > 900) {
      const sb = document.getElementById('sidebar');
      const bd = document.getElementById('sidebar-backdrop');
      if (sb) sb.classList.remove('open');
      if (bd) bd.classList.remove('open');
      document.body.style.overflow = '';
    }
  });

  window.switchTab = function (group, tabId, btn) {
    document.querySelectorAll('[data-tab-group="' + group + '"]').forEach(el => {
      el.style.display = el.id === tabId ? 'block' : 'none';
    });
    if (btn && btn.parentElement) {
      btn.parentElement.querySelectorAll('.tab-link').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
    }
  };

  document.addEventListener('click', function (e) {
    if (e.target.classList && e.target.classList.contains('modal-backdrop')) {
      if (e.target.id === 'app-msg-box') msgConfirmCallback = null;
      e.target.classList.remove('open');
    }
  });

  // Global Keyboard Function Keys
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      const msgBox = document.getElementById('app-msg-box');
      if (msgBox && msgBox.classList.contains('open')) {
        msgConfirmCallback = null;
        msgBox.classList.remove('open');
        return;
      }
      document.querySelectorAll('.modal-backdrop.open').forEach(m => m.classList.remove('open'));
      return;
    }

    if (e.key === 'F1') {
      e.preventDefault();
      openShortcutsModal();
      return;
    }

    if (e.key === 'F12') {
      e.preventDefault();
      if (!location.pathname.endsWith('/pos.php')) {
        location.href = 'pos.php';
      } else {
        const s = document.getElementById('pos-search');
        if (s) s.focus();
      }
      return;
    }

    if (e.altKey && (e.key === 't' || e.key === 'T')) {
      e.preventDefault();
      toggleTheme();
      return;
    }

    if (e.altKey && (e.key === 'l' || e.key === 'L')) {
      e.preventDefault();
      cycleLanguage();
      return;
    }
  });

  // Sync theme icon on load
  document.addEventListener('DOMContentLoaded', function () {
    const t = document.documentElement.getAttribute('data-theme') || 'light';
    const iconSun = document.getElementById('theme-icon-sun');
    const iconMoon = document.getElementById('theme-icon-moon');
    if (iconSun && iconMoon) {
      iconSun.style.display = t === 'dark' ? 'block' : 'none';
      iconMoon.style.display = t === 'dark' ? 'none' : 'block';
    }
  });
})();
