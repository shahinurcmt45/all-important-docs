<?php
include 'db.php';

$orderId = (int)($_GET['order_id'] ?? 0);
if ($orderId <= 0) {
    http_response_code(400);
    exit("Invalid invoice request.");
}

$role = $_SESSION['role'] ?? 'customer';
$uid  = $_SESSION['user_id'] ?? null;

$stmt = $conn->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $orderId);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$order) {
    http_response_code(404);
    exit("Order not found.");
}

$isAdmin = ($role === 'admin' || !empty($_SESSION['is_admin']));
if (!$isAdmin && ($uid === null || (int)$order['user_id'] !== (int)$uid)) {
    http_response_code(403);
    exit("Unauthorized invoice access.");
}

$items = [];
$istmt = $conn->prepare("SELECT product_name, price, quantity, subtotal, product_image FROM order_items WHERE order_id = ?");
if ($istmt) {
    $istmt->bind_param("i", $orderId);
    $istmt->execute();
    $ires = $istmt->get_result();
    while ($row = $ires->fetch_assoc()) {
        $items[] = $row;
    }
    $istmt->close();
}

$invoiceNo      = $order['invoice_no'] ?: ('INV-' . str_pad((string)$order['id'], 5, '0', STR_PAD_LEFT));
$totalAmount    = (float)$order['total_amount'];
$pointsDiscount = (float)($order['points_discount'] ?? 0);
$payableAmount  = isset($order['payable_amount']) && (float)$order['payable_amount'] > 0
    ? (float)$order['payable_amount']
    : max(0.0, $totalAmount - $pointsDiscount);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Invoice <?php echo e($invoiceNo); ?> — BdShopMart</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        @media print { .no-print { display: none !important; } }
        .invoice-box { max-width: 820px; margin: 32px auto; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 32px; }
    </style>
</head>
<body class="bg-light">
<div class="invoice-box shadow-sm">
    <div class="invoice-watermark" aria-hidden="true">
        <img src="assets/img/logo.png" alt="">
    </div>
    <div class="invoice-content">
        <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-4">
            <div class="d-flex align-items-center gap-3">
                <img src="assets/img/logo.png" alt="BdShopMart Logo" class="brand-logo-img" style="height:48px;">
                <div>
                    <h3 class="fw-bold mb-0">BdShopMart</h3>
                    <div class="small text-muted">Order Invoice <?php echo $isAdmin ? '(Admin Copy)' : '(Customer Copy)'; ?></div>
                </div>
            </div>
            <div class="text-end">
                <div class="fw-bold"><?php echo e($invoiceNo); ?></div>
                <div class="small text-muted">Order #BSM-<?php echo str_pad((string)$order['id'], 5, '0', STR_PAD_LEFT); ?></div>
                <button onclick="window.print()" class="btn btn-sm btn-dark mt-2 no-print">Print / Save PDF</button>
            </div>
        </div>

        <div class="row mb-4">
            <div class="col-sm-6">
                <div class="small text-muted">Billed To</div>
                <div class="fw-semibold"><?php echo e($order['customer_name']); ?></div>
                <div class="small"><?php echo e($order['phone']); ?></div>
                <div class="small text-muted"><?php echo e($order['address']); ?></div>
            </div>
            <div class="col-sm-6 text-sm-end">
                <div class="small text-muted">Payment Method</div>
                <div class="fw-semibold">Cash on Delivery (COD)</div>
                <div class="small text-muted mt-2">Points Earned: <strong><?php echo (int)($order['points_earned'] ?? 0); ?></strong></div>
                <div class="small text-muted">Points Redeemed: <strong><?php echo (int)($order['points_redeemed'] ?? 0); ?></strong></div>
            </div>
        </div>

        <table class="table table-bordered align-middle">
            <thead class="table-light">
                <tr>
                    <th>Item</th>
                    <th class="text-end">Unit Price</th>
                    <th class="text-center">Qty</th>
                    <th class="text-end">Subtotal</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $it): ?>
                    <tr>
                        <td><div class="d-flex align-items-center gap-2"><?php if (!empty($it['product_image'])): ?><img src="uploads/<?php echo e(basename($it['product_image'])); ?>" style="width:54px;height:54px;object-fit:contain" class="border rounded" alt=""><?php endif; ?><span><?php echo e($it['product_name']); ?></span></div></td>
                        <td class="text-end">৳ <?php echo number_format((float)$it['price'], 2); ?></td>
                        <td class="text-center"><?php echo (int)$it['quantity']; ?></td>
                        <td class="text-end">৳ <?php echo number_format((float)$it['subtotal'], 2); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="ms-auto" style="max-width: 320px;">
            <div class="d-flex justify-content-between py-1">
                <span class="text-muted">Subtotal</span>
                <strong>৳ <?php echo number_format($totalAmount, 2); ?></strong>
            </div>
            <div class="d-flex justify-content-between py-1 text-success">
                <span>Points Discount</span>
                <strong>− ৳ <?php echo number_format($pointsDiscount, 2); ?></strong>
            </div>
            <div class="d-flex justify-content-between border-top pt-2 mt-1 fs-5">
                <span class="fw-bold">Total Payable</span>
                <span class="fw-bold text-dark">৳ <?php echo number_format($payableAmount, 2); ?></span>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
