<?php
include '../db.php';

if (!is_admin_user()) {
    http_response_code(403);
    exit("Admin access required. <a href='../login.php'>Login</a>");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_id'], $_POST['status'])) {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        exit("Invalid CSRF token.");
    }
    $oid = (int)$_POST['order_id'];
    $allowed = ['Pending', 'Confirmed', 'Delivered', 'Cancelled'];
    $st = in_array($_POST['status'], $allowed, true) ? $_POST['status'] : 'Pending';
    $stmt = $conn->prepare("UPDATE orders SET status = ? WHERE id = ?");
    $stmt->bind_param("si", $st, $oid);
    $stmt->execute();
    $stmt->close();
    header("Location: orders.php?updated=1");
    exit;
}

$orders = [];
$res = $conn->query("SELECT * FROM orders ORDER BY id DESC");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $orders[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Orders — BdShopMart</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="bg-light">
<div class="container my-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="fw-bold mb-0">Orders & Invoices</h3>
        <div class="d-flex gap-2">
            <a href="sales_report.php" class="btn btn-success btn-sm">Sales &amp; Profit Report</a>
            <a href="products.php" class="btn btn-danger btn-sm"><i class="bi bi-box-seam me-1"></i>Manage Products</a>
            <a href="users.php" class="btn btn-outline-primary btn-sm">Manage Users</a>
            <a href="../index.php" class="btn btn-outline-dark btn-sm">Storefront</a>
            <a href="../logout.php" class="btn btn-outline-secondary btn-sm">Logout</a>
        </div>
    </div>
    <?php if (isset($_GET['updated'])): ?>
        <div class="alert alert-success">Order status updated.</div>
    <?php endif; ?>
    <div class="bg-white border rounded-4 shadow-sm overflow-hidden">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Invoice</th>
                    <th>Customer</th>
                    <th>Payable</th>
                    <th>Points (E/R)</th>
                    <th>Status</th>
                    <th class="text-end">Invoice</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($orders as $o): ?>
                    <tr>
                        <td class="fw-semibold"><?php echo e($o['invoice_no'] ?: ('#BSM-' . $o['id'])); ?></td>
                        <td><?php echo e($o['customer_name']); ?><div class="small text-muted"><?php echo e($o['phone']); ?></div></td>
                        <td class="fw-bold">৳ <?php echo number_format((float)($o['payable_amount'] ?: $o['total_amount']), 2); ?></td>
                        <td class="small">+<?php echo (int)$o['points_earned']; ?> / -<?php echo (int)$o['points_redeemed']; ?></td>
                        <td>
                            <form method="POST" class="d-flex gap-1">
                                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                                <input type="hidden" name="order_id" value="<?php echo (int)$o['id']; ?>">
                                <select name="status" class="form-select form-select-sm" style="width:130px;">
                                    <?php foreach (['Pending','Confirmed','Delivered','Cancelled'] as $st): ?>
                                        <option value="<?php echo $st; ?>" <?php echo ($o['status'] === $st) ? 'selected' : ''; ?>><?php echo $st; ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button class="btn btn-sm btn-dark">Save</button>
                            </form>
                        </td>
                        <td class="text-end">
                            <a href="../invoice.php?order_id=<?php echo (int)$o['id']; ?>" target="_blank" class="btn btn-sm btn-outline-primary">Invoice</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
