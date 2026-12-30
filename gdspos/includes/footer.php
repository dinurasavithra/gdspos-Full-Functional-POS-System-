    </main>
  </div>
</div>

<!-- Styled In-Page Message Box (replaces browser alert/confirm popups) -->
<div class="modal-backdrop" id="app-msg-box" style="z-index:300;">
  <div class="modal modal-sm msg-box-modal">
    <div class="modal-body" style="text-align:center;padding:28px 24px 18px;">
      <div id="msg-box-icon" class="msg-box-icon msg-info"></div>
      <h3 id="msg-box-title" style="margin:0 0 8px;font-size:18px;font-weight:700;">Notice</h3>
      <p id="msg-box-text" style="margin:0;color:var(--text-muted);font-size:13.5px;line-height:1.55;"></p>
    </div>
    <div class="modal-footer" style="justify-content:center;gap:10px;border-top:none;padding-top:4px;padding-bottom:22px;">
      <button type="button" class="btn btn-outline" id="msg-box-cancel" style="min-width:100px;">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        <?= e(__('cancel')) ?>
      </button>
      <button type="button" class="btn btn-primary" id="msg-box-ok" style="min-width:110px;">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
        <span id="msg-box-ok-label">OK</span>
      </button>
    </div>
  </div>
</div>

<!-- Keyboard Function Keys Help Modal (F1) -->
<div class="modal-backdrop" id="modal-shortcuts" style="z-index:250;">
  <div class="modal">
    <div class="modal-header">
      <h3 class="modal-title flex-center gap-2">
        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="6" width="20" height="12" rx="2"/><path d="M6 10h.01M10 10h.01M14 10h.01M18 10h.01M8 14h8"/></svg>
        Keyboard Function Keys
      </h3>
      <button type="button" class="btn btn-ghost btn-sm" onclick="closeModal('modal-shortcuts')">&times;</button>
    </div>
    <div class="modal-body">
      <div class="shortcut-section-title">Global Shortcuts</div>
      <div class="shortcut-grid">
        <div class="shortcut-row"><kbd class="kbd">F1</kbd><span>Show Keyboard Shortcuts Help</span></div>
        <div class="shortcut-row"><kbd class="kbd">F12</kbd><span>Open POS Terminal</span></div>
        <div class="shortcut-row"><kbd class="kbd">Alt + T</kbd><span>Toggle Dark / Light Theme</span></div>
        <div class="shortcut-row"><kbd class="kbd">Alt + L</kbd><span>Switch Language (EN / SI / TA)</span></div>
        <div class="shortcut-row"><kbd class="kbd">Esc</kbd><span>Close Open Dialog / Message Box</span></div>
      </div>
      <div class="shortcut-section-title mt-3">POS Terminal Shortcuts</div>
      <div class="shortcut-grid">
        <div class="shortcut-row"><kbd class="kbd">F2</kbd><span>Focus Barcode / Product Search</span></div>
        <div class="shortcut-row"><kbd class="kbd">F3</kbd><span>Select Customer</span></div>
        <div class="shortcut-row"><kbd class="kbd">F4</kbd><span>Hold Current Sale</span></div>
        <div class="shortcut-row"><kbd class="kbd">F6</kbd><span>Open Held Sales List</span></div>
        <div class="shortcut-row"><kbd class="kbd">F7</kbd><span>Clear Current Cart</span></div>
        <div class="shortcut-row"><kbd class="kbd">F8</kbd><span>Focus Bill Discount</span></div>
        <div class="shortcut-row"><kbd class="kbd">F9</kbd><span>Open Charge / Payment Box</span></div>
        <div class="shortcut-row"><kbd class="kbd">F10</kbd><span>Confirm Sale & Print Receipt</span></div>
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-primary" onclick="closeModal('modal-shortcuts')">Got it</button>
    </div>
  </div>
</div>

<div id="toast-container" class="toast-container"></div>
<script src="assets/js/app.js?v=2.2"></script>
<?php if (!empty($extraScripts)) echo $extraScripts; ?>
</body>
</html>
