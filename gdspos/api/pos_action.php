<?php
require_once dirname(__DIR__) . '/includes/init.php';
require_permission('pos');

$pdo = db();
$branchId = current_branch_id();
$userId = (int)current_user()['id'];
$action = $_REQUEST['action'] ?? '';

// Read JSON body if sent
$raw = file_get_contents('php://input');
$json = $raw ? (json_decode($raw, true) ?: []) : [];
if (!$action && isset($json['action'])) {
    $action = $json['action'];
}

if ($action === 'products') {
    $q = trim($_GET['q'] ?? '');
    $catId = (int)($_GET['category_id'] ?? 0);
    $sql = "
        SELECT p.id, p.sku, p.barcode, p.name, p.name_si, p.name_ta, p.category_id, p.selling_price, p.cost_price,
               p.tax_rate, p.tax_included, p.image, p.reorder_level, u.short_name AS unit_name,
               COALESCE(pbs.quantity, 0) AS stock_qty
        FROM products p
        LEFT JOIN units u ON u.id = p.unit_id
        LEFT JOIN product_branch_stock pbs ON pbs.product_id = p.id AND pbs.branch_id = ?
        WHERE p.status = 'active'
    ";
    $params = [$branchId];
    if ($catId > 0) {
        $sql .= " AND p.category_id = ?";
        $params[] = $catId;
    }
    if ($q !== '') {
        $sql .= " AND (p.name LIKE ? OR p.name_si LIKE ? OR p.name_ta LIKE ? OR p.sku LIKE ? OR p.barcode = ?)";
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like, $q);
    }
    $sql .= " ORDER BY p.name ASC LIMIT 200";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $items = $stmt->fetchAll();
    foreach ($items as &$it) {
        $it['display_name'] = localized_field($it, 'name');
        $it['selling_price'] = (float)$it['selling_price'];
        $it['tax_rate'] = (float)$it['tax_rate'];
        $it['stock_qty'] = (float)$it['stock_qty'];
    }
    json_response(['ok' => true, 'products' => $items]);
}

if ($action === 'barcode') {
    $code = trim($_GET['code'] ?? '');
    $stmt = $pdo->prepare("
        SELECT p.id, p.sku, p.barcode, p.name, p.name_si, p.name_ta, p.selling_price, p.cost_price,
               p.tax_rate, p.tax_included, p.image, p.reorder_level, u.short_name AS unit_name,
               COALESCE(pbs.quantity, 0) AS stock_qty
        FROM products p
        LEFT JOIN units u ON u.id = p.unit_id
        LEFT JOIN product_branch_stock pbs ON pbs.product_id = p.id AND pbs.branch_id = ?
        WHERE p.status = 'active' AND (p.barcode = ? OR p.sku = ?)
        LIMIT 1
    ");
    $stmt->execute([$branchId, $code, $code]);
    $item = $stmt->fetch();
    if (!$item) {
        json_response(['ok' => false, 'error' => 'Product not found for code: ' . $code], 404);
    }
    $item['display_name'] = localized_field($item, 'name');
    $item['selling_price'] = (float)$item['selling_price'];
    $item['tax_rate'] = (float)$item['tax_rate'];
    $item['stock_qty'] = (float)$item['stock_qty'];
    json_response(['ok' => true, 'product' => $item]);
}

if ($action === 'held_list') {
    $stmt = $pdo->prepare("
        SELECT s.id, s.invoice_no, s.hold_name, s.total_amount, s.customer_id, s.created_at,
               c.name AS customer_name,
               (SELECT COUNT(*) FROM sale_items si WHERE si.sale_id = s.id) AS item_count
        FROM sales s
        LEFT JOIN customers c ON c.id = s.customer_id
        WHERE s.branch_id = ? AND s.status = 'held'
        ORDER BY s.id DESC
    ");
    $stmt->execute([$branchId]);
    json_response(['ok' => true, 'held' => $stmt->fetchAll()]);
}

if ($action === 'resume_held') {
    $saleId = (int)($_GET['id'] ?? $json['id'] ?? 0);
    $stmt = $pdo->prepare("SELECT * FROM sales WHERE id = ? AND branch_id = ? AND status = 'held'");
    $stmt->execute([$saleId, $branchId]);
    $sale = $stmt->fetch();
    if (!$sale) {
        json_response(['ok' => false, 'error' => 'Held sale not found.'], 404);
    }
    $itemsStmt = $pdo->prepare("
        SELECT si.*, p.tax_rate, p.barcode, COALESCE(pbs.quantity,0) AS stock_qty
        FROM sale_items si
        LEFT JOIN products p ON p.id = si.product_id
        LEFT JOIN product_branch_stock pbs ON pbs.product_id = si.product_id AND pbs.branch_id = ?
        WHERE si.sale_id = ?
    ");
    $itemsStmt->execute([$branchId, $saleId]);
    $items = $itemsStmt->fetchAll();

    // Remove the held record once loaded back into active cart
    $pdo->prepare("DELETE FROM sales WHERE id = ?")->execute([$saleId]);
    json_response(['ok' => true, 'sale' => $sale, 'items' => $items]);
}

// POST mutations require CSRF
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
}

if ($action === 'delete_held') {
    $saleId = (int)($json['id'] ?? $_POST['id'] ?? 0);
    $pdo->prepare("DELETE FROM sales WHERE id = ? AND branch_id = ? AND status = 'held'")->execute([$saleId, $branchId]);
    json_response(['ok' => true]);
}

if ($action === 'quick_customer') {
    $name = trim($json['name'] ?? $_POST['name'] ?? '');
    $phone = trim($json['phone'] ?? $_POST['phone'] ?? '');
    $email = trim($json['email'] ?? $_POST['email'] ?? '');
    if ($name === '') {
        json_response(['ok' => false, 'error' => 'Customer name is required.'], 400);
    }
    $code = generate_code('CUS', 'customers', 'code');
    $stmt = $pdo->prepare("INSERT INTO customers (code, name, phone, email) VALUES (?, ?, ?, ?)");
    $stmt->execute([$code, $name, $phone, $email]);
    $cid = (int)$pdo->lastInsertId();
    log_activity('create', 'customers', "Quick-added customer: $name ($code)");
    json_response(['ok' => true, 'customer' => [
        'id' => $cid, 'code' => $code, 'name' => $name, 'phone' => $phone,
        'discount_percent' => 0, 'loyalty_points' => 0, 'outstanding_balance' => 0,
    ]]);
}

if ($action === 'checkout' || $action === 'hold') {
    $items = $json['items'] ?? [];
    if (empty($items) || !is_array($items)) {
        json_response(['ok' => false, 'error' => 'Cart is empty.'], 400);
    }

    $customerId = (int)($json['customer_id'] ?? 0) ?: null;
    $discountType = ($json['discount_type'] ?? 'fixed') === 'percent' ? 'percent' : 'fixed';
    $discountValue = max(0, (float)($json['discount_value'] ?? 0));
    $taxRate = max(0, (float)($json['tax_rate'] ?? active_tax_rate()));
    $redeemPoints = max(0, (int)($json['redeem_points'] ?? 0));
    $paymentMethod = trim($json['payment_method'] ?? 'cash');
    $paidAmount = max(0, (float)($json['paid_amount'] ?? 0));
    $paymentDetails = $json['payment_details'] ?? null;
    $holdName = trim($json['hold_name'] ?? '');
    $notes = trim($json['notes'] ?? '');
    $isHold = ($action === 'hold');

    try {
        $pdo->beginTransaction();

        $subtotal = 0.0;
        $preparedItems = [];

        foreach ($items as $ci) {
            $pid = (int)($ci['product_id'] ?? 0);
            $qty = (float)($ci['quantity'] ?? 0);
            if ($pid <= 0 || $qty <= 0) continue;

            $ps = $pdo->prepare("
                SELECT p.*, u.short_name AS unit_name, COALESCE(pbs.quantity,0) AS stock_qty
                FROM products p
                LEFT JOIN units u ON u.id = p.unit_id
                LEFT JOIN product_branch_stock pbs ON pbs.product_id = p.id AND pbs.branch_id = ?
                WHERE p.id = ?
            ");
            $ps->execute([$branchId, $pid]);
            $prod = $ps->fetch();
            if (!$prod) {
                throw new RuntimeException('Product not found (ID ' . $pid . ').');
            }
            if (!$isHold && (float)$prod['stock_qty'] < $qty) {
                throw new RuntimeException('Insufficient stock for ' . $prod['name'] . ' (Available: ' . qty_fmt($prod['stock_qty']) . ')');
            }

            $unitPrice = isset($ci['unit_price']) ? max(0, (float)$ci['unit_price']) : (float)$prod['selling_price'];
            $itemDisc = max(0, (float)($ci['discount_amount'] ?? 0));
            $lineBase = ($unitPrice * $qty) - $itemDisc;
            if ($lineBase < 0) $lineBase = 0;
            $itemTax = 0.0;
            $prodTaxRate = (float)$prod['tax_rate'];
            if ($prodTaxRate > 0) {
                $itemTax = round($lineBase * ($prodTaxRate / 100), 2);
            }
            $lineTotal = $lineBase + $itemTax;
            $subtotal += $lineTotal;

            $preparedItems[] = [
                'product_id' => $pid,
                'product_name' => $prod['name'],
                'sku' => $prod['sku'],
                'unit_name' => $prod['unit_name'] ?? 'pcs',
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'cost_price' => (float)$prod['cost_price'],
                'discount_amount' => $itemDisc,
                'tax_amount' => $itemTax,
                'line_total' => $lineTotal,
            ];
        }

        if (empty($preparedItems)) {
            throw new RuntimeException('No valid cart items.');
        }

        $discountAmount = $discountType === 'percent'
            ? round($subtotal * min(100, $discountValue) / 100, 2)
            : min($subtotal, round($discountValue, 2));

        // Loyalty redemption
        $loyaltyDiscount = 0.0;
        $loyaltyValuePerPt = (float)get_setting('loyalty_value_per_point', 1.0);
        if (!$isHold && $customerId && $redeemPoints > 0 && get_setting('loyalty_enabled', '1') === '1') {
            $cStmt = $pdo->prepare("SELECT loyalty_points FROM customers WHERE id = ? FOR UPDATE");
            $cStmt->execute([$customerId]);
            $availPts = (int)$cStmt->fetchColumn();
            $redeemPoints = min($redeemPoints, $availPts);
            $loyaltyDiscount = round($redeemPoints * $loyaltyValuePerPt, 2);
            if ($loyaltyDiscount > ($subtotal - $discountAmount)) {
                $loyaltyDiscount = max(0, $subtotal - $discountAmount);
            }
        } else {
            $redeemPoints = 0;
        }

        $taxable = max(0, $subtotal - $discountAmount - $loyaltyDiscount);
        $taxAmount = round($taxable * ($taxRate / 100), 2);
        $totalAmount = round($taxable + $taxAmount, 2);

        if ($isHold) {
            $paid = 0; $due = 0; $change = 0; $earnedPoints = 0;
            $status = 'held';
            $invoiceNo = generate_code('HLD', 'sales', 'invoice_no');
        } else {
            $paid = $paidAmount;
            if ($paymentMethod === 'credit') {
                $paid = min($paidAmount, $totalAmount);
            }
            $due = max(0, round($totalAmount - $paid, 2));
            $change = max(0, round($paid - $totalAmount, 2));
            $status = 'completed';
            $prefix = get_setting('invoice_prefix', 'INV') ?: 'INV';
            $invoiceNo = generate_code($prefix, 'sales', 'invoice_no');

            $earnedPoints = 0;
            if ($customerId && $customerId > 1 && get_setting('loyalty_enabled', '1') === '1') {
                $ptsPer100 = (float)get_setting('loyalty_points_per_100', 1);
                $earnedPoints = (int)floor(($totalAmount / 100) * $ptsPer100);
            }
        }

        $saleStmt = $pdo->prepare("
            INSERT INTO sales (invoice_no, branch_id, customer_id, user_id, subtotal, discount_type, discount_value, discount_amount,
                               tax_rate, tax_amount, loyalty_redeemed_points, loyalty_discount, total_amount, paid_amount,
                               due_amount, change_amount, payment_method, payment_details_json, loyalty_earned_points, status, hold_name, notes)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $saleStmt->execute([
            $invoiceNo, $branchId, $customerId, $userId, $subtotal, $discountType, $discountValue, $discountAmount,
            $taxRate, $taxAmount, $redeemPoints, $loyaltyDiscount, $totalAmount, $paid,
            $due, $change, $paymentMethod, $paymentDetails ? json_encode($paymentDetails) : null,
            $earnedPoints, $status, $holdName ?: ($isHold ? 'Hold ' . date('H:i') : null), $notes ?: null
        ]);
        $saleId = (int)$pdo->lastInsertId();

        $itemStmt = $pdo->prepare("
            INSERT INTO sale_items (sale_id, product_id, product_name, sku, unit_name, quantity, unit_price, cost_price, discount_amount, tax_amount, line_total)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        foreach ($preparedItems as $pi) {
            $itemStmt->execute([
                $saleId, $pi['product_id'], $pi['product_name'], $pi['sku'], $pi['unit_name'],
                $pi['quantity'], $pi['unit_price'], $pi['cost_price'], $pi['discount_amount'],
                $pi['tax_amount'], $pi['line_total']
            ]);
            if (!$isHold) {
                adjust_branch_stock(
                    $branchId, $pi['product_id'], -$pi['quantity'], 'sale', $userId,
                    $pi['cost_price'], 'sale', $saleId, 'Sale ' . $invoiceNo
                );
            }
        }

        if (!$isHold && $customerId && $customerId > 1) {
            $netPts = $earnedPoints - $redeemPoints;
            $pdo->prepare("UPDATE customers SET loyalty_points = GREATEST(0, loyalty_points + ?), outstanding_balance = outstanding_balance + ? WHERE id = ?")
                ->execute([$netPts, $due, $customerId]);
        }

        log_activity($isHold ? 'hold_sale' : 'complete_sale', 'sales', ($isHold ? 'Held' : 'Completed') . " sale $invoiceNo Total: $totalAmount");
        $pdo->commit();

        json_response([
            'ok' => true,
            'sale_id' => $saleId,
            'invoice_no' => $invoiceNo,
            'total_amount' => $totalAmount,
            'paid_amount' => $paid,
            'due_amount' => $due,
            'change_amount' => $change,
            'status' => $status,
            'receipt_url' => 'receipt.php?id=' . $saleId,
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        json_response(['ok' => false, 'error' => $e->getMessage()], 400);
    }
}

json_response(['ok' => false, 'error' => 'Invalid action.'], 400);
