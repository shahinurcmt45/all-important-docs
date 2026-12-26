<?php
include '../db.php';
if (!is_admin_user()) {
    http_response_code(403);
    exit("Admin access required. <a href='../login.php'>Login</a>");
}
$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-d');
$export = isset($_GET['export']) && $_GET['export'] === 'excel';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-m-01');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) $to = date('Y-m-d');

$sql = "SELECT o.id AS order_id, o.invoice_no, o.customer_name, o.phone, o.created_at, o.status,
               oi.product_name, oi.quantity, oi.price AS selling_price, oi.unit_cost,
               oi.subtotal AS line_sales, (oi.unit_cost * oi.quantity) AS line_cost,
               (oi.subtotal - (oi.unit_cost * oi.quantity)) AS gross_profit
        FROM orders o
        INNER JOIN order_items oi ON oi.order_id = o.id
        WHERE DATE(o.created_at) BETWEEN ? AND ?
        ORDER BY o.created_at DESC, o.id DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ss", $from, $to);
$stmt->execute();
$result = $stmt->get_result();
$rows = [];
while ($r = $result->fetch_assoc()) $rows[] = $r;
$stmt->close();

$deliveredSales = 0; $deliveredCost = 0; $deliveredProfit = 0; $allSales = 0; $allProfit = 0;
foreach ($rows as $r) {
    if ($r['status'] !== 'Cancelled') {
        $allSales += (float)$r['line_sales'];
        $allProfit += (float)$r['gross_profit'];
    }
    if ($r['status'] === 'Delivered') {
        $deliveredSales += (float)$r['line_sales'];
        $deliveredCost += (float)$r['line_cost'];
        $deliveredProfit += (float)$r['gross_profit'];
    }
}
if ($export) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="BdShopMart_Sales_Profit_' . $from . '_to_' . $to . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Order ID','Invoice','Date','Customer','Phone','Status','Product','Qty','Selling Price','Unit Cost','Sales Amount','Cost Amount','Gross Profit']);
    foreach ($rows as $r) {
        fputcsv($out, [$r['order_id'],$r['invoice_no'],$r['created_at'],$r['customer_name'],$r['phone'],$r['status'],$r['product_name'],$r['quantity'],$r['selling_price'],$r['unit_cost'],$r['line_sales'],$r['line_cost'],$r['gross_profit']]);
    }
    fputcsv($out, []);
    fputcsv($out, ['Delivered Sales','','','','','','','','','','',$deliveredSales]);
    fputcsv($out, ['Delivered Cost','','','','','','','','','','',$deliveredCost]);
    fputcsv($out, ['Delivered Gross Profit','','','','','','','','','','',$deliveredProfit]);
    fclose($out); exit;
}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sales & Profit Report — BdShopMart</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="../assets/css/style.css" rel="stylesheet"></head>
<body class="bg-light"><main class="container py-4">
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
<div><h2 class="fw-bold mb-1">Sales & Profit Report</h2><div class="text-muted">Gross profit is calculated from selling price minus purchase cost.</div></div>
<div class="d-flex gap-2"><a class="btn btn-outline-dark" href="orders.php">Orders</a><a class="btn btn-outline-secondary" href="../index.php">Storefront</a></div>
</div>
<form class="row g-2 bg-white border rounded-3 p-3 mb-4">
<div class="col-sm-4"><label class="form-label">From</label><input type="date" name="from" class="form-control" value="<?= e($from) ?>"></div>
<div class="col-sm-4"><label class="form-label">To</label><input type="date" name="to" class="form-control" value="<?= e($to) ?>"></div>
<div class="col-sm-4 d-flex align-items-end gap-2"><button class="btn btn-dark">Filter</button><button class="btn btn-success" name="export" value="excel">Export Excel (CSV)</button></div>
</form>
<div class="row g-3 mb-4">
<div class="col-md-4"><div class="card border-0 shadow-sm"><div class="card-body"><div class="text-muted">Delivered Sales</div><div class="fs-4 fw-bold">৳ <?= number_format($deliveredSales,2) ?></div></div></div></div>
<div class="col-md-4"><div class="card border-0 shadow-sm"><div class="card-body"><div class="text-muted">Delivered Cost</div><div class="fs-4 fw-bold">৳ <?= number_format($deliveredCost,2) ?></div></div></div></div>
<div class="col-md-4"><div class="card border-0 shadow-sm"><div class="card-body"><div class="text-muted">Delivered Gross Profit</div><div class="fs-4 fw-bold text-success">৳ <?= number_format($deliveredProfit,2) ?></div></div></div></div>
</div>
<div class="alert alert-info small">Profit is gross profit only. Cancelled orders are excluded from all-order totals; delivered figures include only Delivered orders. Add each product's purchase price in Manage Products for accurate future reports. Older order costs may need manual adjustment.</div>
<div class="bg-white border rounded-3 overflow-hidden"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
<thead class="table-light"><tr><th>Date</th><th>Invoice / Customer</th><th>Product</th><th>Status</th><th>Qty</th><th>Sales</th><th>Cost</th><th>Gross Profit</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr>
<td><?= e(date('Y-m-d', strtotime($r['created_at']))) ?></td>
<td><?= e($r['invoice_no'] ?: ('#'.$r['order_id'])) ?><div class="small text-muted"><?= e($r['customer_name']) ?></div></td>
<td><?= e($r['product_name']) ?></td><td><?= e($r['status']) ?></td><td><?= (int)$r['quantity'] ?></td>
<td>৳ <?= number_format((float)$r['line_sales'],2) ?></td><td>৳ <?= number_format((float)$r['line_cost'],2) ?></td>
<td class="<?= (float)$r['gross_profit'] >= 0 ? 'text-success' : 'text-danger' ?> fw-semibold">৳ <?= number_format((float)$r['gross_profit'],2) ?></td>
</tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="8" class="text-center text-muted py-4">No sales found for this date range.</td></tr><?php endif; ?>
</tbody></table></div></div>
<p class="small text-muted mt-3">Excel file downloads as CSV, which opens directly in Microsoft Excel.</p>
</main></body></html>
