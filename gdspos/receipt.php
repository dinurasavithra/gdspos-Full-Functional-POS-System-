<?php
require_once __DIR__ . '/includes/init.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
$stmt = db()->prepare("
    SELECT s.*, b.name AS branch_name, b.address AS branch_address, b.phone AS branch_phone,
           c.name AS customer_name, c.phone AS customer_phone, u.full_name AS cashier_name
    FROM sales s
    LEFT JOIN branches b ON b.id = s.branch_id
    LEFT JOIN customers c ON c.id = s.customer_id
    LEFT JOIN users u ON u.id = s.user_id
    WHERE s.id = ?
");
$stmt->execute([$id]);
$sale = $stmt->fetch();
if (!$sale) {
    die('Receipt not found.');
}

$itemsStmt = db()->prepare("SELECT * FROM sale_items WHERE sale_id = ?");
$itemsStmt->execute([$id]);
$items = $itemsStmt->fetchAll();

$paper = $_GET['paper'] ?? get_setting('receipt_paper_width', '80mm');
$widthCss = match($paper) {
    '58mm' => '58mm',
    'A4'   => '190mm',
    default => '80mm',
};
$shopName = get_setting('shop_name', 'OmniPOS Store');
$logoUrl = get_logo_url();
?>
<!DOCTYPE html>
<html lang="<?= e(current_lang()) ?>">
<head>
  <meta charset="UTF-8">
  <title>Receipt <?= e($sale['invoice_no']) ?></title>
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Noto+Sans+Sinhala:wght@400;600&family=Noto+Sans+Tamil:wght@400;600&display=swap');
    body { font-family: 'Segoe UI', 'Noto Sans Sinhala', 'Noto Sans Tamil', monospace; background: #e2e8f0; margin: 0; padding: 20px; color: #111; }
    .receipt { width: <?= e($widthCss) ?>; max-width: 100%; background: #fff; margin: 0 auto; padding: 14px; box-shadow: 0 4px 16px rgba(0,0,0,0.12); font-size: <?= $paper==='58mm'?'11px':'12.5px' ?>; }
    .center { text-align: center; }
    .logo { max-width: 56px; max-height: 56px; margin: 0 auto 6px; display: block; object-fit: contain; }
    h2 { margin: 0; font-size: 16px; }
    .meta { font-size: 11px; color: #444; margin-top: 2px; }
    .dash { border-top: 1px dashed #666; margin: 8px 0; }
    table { width: 100%; border-collapse: collapse; }
    th, td { padding: 3px 0; vertical-align: top; }
    th { text-align: left; border-bottom: 1px solid #222; font-size: 11px; }
    .r { text-align: right; }
    .tot-row td { font-weight: 700; font-size: 14px; padding-top: 6px; }
    .no-print { text-align: center; margin-bottom: 14px; }
    .btn { padding: 8px 14px; border: none; border-radius: 6px; cursor: pointer; font-weight: 600; margin: 0 4px; text-decoration: none; font-size: 13px; }
    .btn-p { background: #2563eb; color: #fff; }
    .btn-o { background: #fff; color: #111; border: 1px solid #cbd5e1; }
    @media print {
      body { background: #fff; padding: 0; }
      .receipt { box-shadow: none; width: <?= e($widthCss) ?>; padding: 4px; }
      .no-print { display: none; }
    }
  </style>
</head>
<body>
  <div class="no-print">
    <button class="btn btn-p" onclick="window.print()"><?= e(__('print')) ?></button>
    <a class="btn btn-o" href="receipt.php?id=<?= $id ?>&paper=58mm">58mm</a>
    <a class="btn btn-o" href="receipt.php?id=<?= $id ?>&paper=80mm">80mm</a>
    <a class="btn btn-o" href="receipt.php?id=<?= $id ?>&paper=A4">A4</a>
    <a class="btn btn-o" href="pos.php">Back to POS</a>
  </div>
  <div class="receipt">
    <div class="center">
      <img src="<?= e($logoUrl) ?>" class="logo" alt="">
      <h2><?= e($shopName) ?></h2>
      <div class="meta"><?= e($sale['branch_name']) ?></div>
      <div class="meta"><?= e($sale['branch_address'] ?: get_setting('shop_address')) ?></div>
      <div class="meta"><?= e($sale['branch_phone'] ?: get_setting('shop_phone')) ?></div>
      <?php if (get_setting('tax_number')): ?>
        <div class="meta"><?= e(get_setting('tax_name','VAT')) ?> No: <?= e(get_setting('tax_number')) ?></div>
      <?php endif; ?>
      <?php if (get_setting('receipt_header')): ?>
        <div class="meta" style="margin-top:4px;"><?= e(get_setting('receipt_header')) ?></div>
      <?php endif; ?>
    </div>
    <div class="dash"></div>
    <div class="meta">
      <div><strong><?= e(__('invoice_no')) ?>:</strong> <?= e($sale['invoice_no']) ?></div>
      <div><strong><?= e(__('date')) ?>:</strong> <?= e(date('Y-m-d H:i', strtotime($sale['created_at']))) ?></div>
      <div><strong>Cashier:</strong> <?= e($sale['cashier_name'] ?: '-') ?></div>
      <div><strong>Customer:</strong> <?= e($sale['customer_name'] ?: __('walk_in_customer')) ?></div>
      <div><strong>Status:</strong> <?= e(strtoupper($sale['status'])) ?></div>
    </div>
    <div class="dash"></div>
    <table>
      <thead>
        <tr><th>Item</th><th class="r">Qty</th><th class="r">Price</th><th class="r">Total</th></tr>
      </thead>
      <tbody>
        <?php foreach ($items as $it): ?>
        <tr>
          <td><?= e($it['product_name']) ?></td>
          <td class="r"><?= e(qty_fmt($it['quantity'])) ?></td>
          <td class="r"><?= e(number_format((float)$it['unit_price'], 2)) ?></td>
          <td class="r"><?= e(number_format((float)$it['line_total'], 2)) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <div class="dash"></div>
    <table>
      <tr><td><?= e(__('subtotal')) ?></td><td class="r"><?= e(money($sale['subtotal'])) ?></td></tr>
      <?php if ((float)$sale['discount_amount'] > 0): ?>
      <tr><td><?= e(__('discount')) ?></td><td class="r">-<?= e(money($sale['discount_amount'])) ?></td></tr>
      <?php endif; ?>
      <?php if ((float)$sale['loyalty_discount'] > 0): ?>
      <tr><td>Loyalty (<?= (int)$sale['loyalty_redeemed_points'] ?> pts)</td><td class="r">-<?= e(money($sale['loyalty_discount'])) ?></td></tr>
      <?php endif; ?>
      <?php if ((float)$sale['tax_amount'] > 0): ?>
      <tr><td><?= e(get_setting('tax_name','VAT')) ?> (<?= e(qty_fmt($sale['tax_rate'])) ?>%)</td><td class="r"><?= e(money($sale['tax_amount'])) ?></td></tr>
      <?php endif; ?>
      <tr class="tot-row"><td><?= e(__('total')) ?></td><td class="r"><?= e(money($sale['total_amount'])) ?></td></tr>
      <tr><td><?= e(__('paid')) ?> (<?= e(strtoupper(str_replace('_',' ',$sale['payment_method']))) ?>)</td><td class="r"><?= e(money($sale['paid_amount'])) ?></td></tr>
      <?php if ((float)$sale['change_amount'] > 0): ?>
      <tr><td><?= e(__('change')) ?></td><td class="r"><?= e(money($sale['change_amount'])) ?></td></tr>
      <?php endif; ?>
      <?php if ((float)$sale['due_amount'] > 0): ?>
      <tr><td><strong><?= e(__('due')) ?></strong></td><td class="r"><strong><?= e(money($sale['due_amount'])) ?></strong></td></tr>
      <?php endif; ?>
    </table>
    <?php if ((int)$sale['loyalty_earned_points'] > 0): ?>
      <div class="meta center" style="margin-top:6px;">Earned Loyalty Points: <strong>+<?= (int)$sale['loyalty_earned_points'] ?></strong></div>
    <?php endif; ?>
    <div class="dash"></div>
    <div class="center meta" style="white-space:pre-line;"><?= e(get_setting('receipt_footer')) ?></div>
    <div class="center meta" style="margin-top:6px;opacity:0.7;">Powered by <?= e($shopName) ?></div>
  </div>
</body>
</html>
