<?php
include 'db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$POINTS_PER_BDT  = 100;
$POINT_VALUE_BDT = 1.0;

if (isset($_GET['clear'])) {
    unset($_SESSION['cart']);
    header("Location: cart.php");
    exit;
}

if (isset($_GET['remove'])) {
    $rid = (int)$_GET['remove'];
    unset($_SESSION['cart'][$rid]);
    header("Location: cart.php");
    exit;
}

if (isset($_GET['qty_action']) && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    if (isset($_SESSION['cart'][$id])) {
        if ($_GET['qty_action'] === 'inc') {
            $_SESSION['cart'][$id]++;
        } elseif ($_GET['qty_action'] === 'dec') {
            $_SESSION['cart'][$id]--;
            if ($_SESSION['cart'][$id] <= 0) {
                unset($_SESSION['cart'][$id]);
            }
        }
    }
    header("Location: cart.php");
    exit;
}

$uid = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
$userPoints = 0;
if ($uid !== null) {
    $ustmt = $conn->prepare("SELECT points FROM users WHERE id = ? LIMIT 1");
    $ustmt->bind_param("i", $uid);
    $ustmt->execute();
    if ($urow = $ustmt->get_result()->fetch_assoc()) {
        $userPoints = max(0, (int)$urow['points']);
    }
    $ustmt->close();
}

$orderSuccess = null;
$errorMsg = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['place_order'])) {
    $name            = trim($_POST['customer_name'] ?? '');
    $phone           = trim($_POST['phone'] ?? '');
    $address         = trim($_POST['address'] ?? '');
    $redeemRequested = max(0, (int)($_POST['redeem_points'] ?? 0));

    if (empty($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
        $errorMsg = "Your cart is empty.";
    } elseif ($name === '' || $phone === '' || $address === '') {
        $errorMsg = "Please fill in all delivery details.";
    } elseif (!preg_match('/^[0-9+\-\s]{8,20}$/', $phone)) {
        $errorMsg = "Please enter a valid phone number.";
    } else {
        $serverTotal = 0.0;
        $lineItems   = [];

        $pstmt = $conn->prepare("SELECT id, name, price, cost_price, image FROM products WHERE id = ? LIMIT 1");
        foreach ($_SESSION['cart'] as $pid => $qty) {
            $pid = (int)$pid;
            $qty = max(1, (int)$qty);
            $pstmt->bind_param("i", $pid);
            $pstmt->execute();
            if ($prod = $pstmt->get_result()->fetch_assoc()) {
                $price = (float)$prod['price'];
                $sub   = $price * $qty;
                $serverTotal += $sub;
                $lineItems[] = [
                    'id'       => (int)$prod['id'],
                    'name'     => $prod['name'],
                    'price'    => $price,
                    'cost'     => (float)($prod['cost_price'] ?? 0),
                    'image'    => (string)($prod['image'] ?? ''),
                    'qty'      => $qty,
                    'subtotal' => $sub
                ];
            }
        }
        $pstmt->close();

        if (!empty($lineItems)) {
            $conn->begin_transaction();
            try {
                $availablePoints = 0;
                if ($uid !== null) {
                    $qstmt = $conn->prepare("SELECT points FROM users WHERE id = ? FOR UPDATE");
                    $qstmt->bind_param("i", $uid);
                    $qstmt->execute();
                    if ($qrow = $qstmt->get_result()->fetch_assoc()) {
                        $availablePoints = max(0, (int)$qrow['points']);
                    }
                    $qstmt->close();
                }

                $maxRedeemByOrder = (int)floor($serverTotal / $POINT_VALUE_BDT);
                $pointsRedeemed  = ($uid !== null) ? min($redeemRequested, $availablePoints, $maxRedeemByOrder) : 0;
                $pointsDiscount  = round($pointsRedeemed * $POINT_VALUE_BDT, 2);
                $payableAmount   = max(0.0, round($serverTotal - $pointsDiscount, 2));
                $pointsEarned    = ($uid !== null) ? (int)floor($payableAmount / $POINTS_PER_BDT) : 0;

                $invoiceNo = 'INV-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

                $stmt = $conn->prepare(
                    "INSERT INTO orders (
                        invoice_no, user_id, customer_name, phone, address,
                        total_amount, points_earned, points_redeemed, points_discount, payable_amount
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $stmt->bind_param(
                    "sisssdiidd",
                    $invoiceNo,
                    $uid,
                    $name,
                    $phone,
                    $address,
                    $serverTotal,
                    $pointsEarned,
                    $pointsRedeemed,
                    $pointsDiscount,
                    $payableAmount
                );
                if (!$stmt->execute()) {
                    throw new Exception("Order insert failed");
                }
                $orderId = $stmt->insert_id;
                $stmt->close();

                $checkTable = $conn->query("SHOW TABLES LIKE 'order_items'");
                if ($checkTable && $checkTable->num_rows > 0) {
                    $istmt = $conn->prepare(
                        "INSERT INTO order_items (order_id, product_id, product_name, price, quantity, subtotal, product_image, unit_cost) VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
                    );
                    foreach ($lineItems as $li) {
                        $istmt->bind_param(
                            "iisdidsd",
                            $orderId,
                            $li['id'],
                            $li['name'],
                            $li['price'],
                            $li['qty'],
                            $li['subtotal'],
                            $li['image'],
                            $li['cost']
                        );
                        if (!$istmt->execute()) {
                            throw new Exception("Order item insert failed");
                        }
                    }
                    $istmt->close();
                }

                if ($uid !== null) {
                    $netDelta = $pointsEarned - $pointsRedeemed;
                    $pstmtUpd = $conn->prepare("UPDATE users SET points = GREATEST(0, points + ?) WHERE id = ?");
                    $pstmtUpd->bind_param("ii", $netDelta, $uid);
                    if (!$pstmtUpd->execute()) {
                        throw new Exception("Points update failed");
                    }
                    $pstmtUpd->close();
                    $userPoints = max(0, $availablePoints + $netDelta);
                }

                $conn->commit();
                unset($_SESSION['cart']);
                $orderSuccess = [
                    'id'              => $orderId,
                    'invoice_no'      => $invoiceNo,
                    'total'           => $serverTotal,
                    'points_discount' => $pointsDiscount,
                    'payable'         => $payableAmount,
                    'points_redeemed' => $pointsRedeemed,
                    'points_earned'   => $pointsEarned,
                    'name'            => $name
                ];
            } catch (Throwable $e) {
                $conn->rollback();
                $errorMsg = "Could not place order. Please try again.";
            }
        } else {
            $errorMsg = "No valid products found in your cart.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shopping Cart — BdShopMart</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-custom sticky-top py-3">
    <div class="container">
        <a class="navbar-brand brand-title" href="index.php"><img src="assets/img/logo.png" alt="BdShopMart Logo" class="brand-logo-img"><span>BdShopMart</span></a>
        <div class="d-flex align-items-center gap-3">
            <?php if ($uid !== null): ?>
                <span class="badge bg-warning-subtle text-dark border px-3 py-2">
                    <i class="bi bi-star-fill text-warning me-1"></i><?php echo (int)$userPoints; ?> Points
                </span>
            <?php endif; ?>
            <a href="index.php" class="nav-link-clean"><i class="bi bi-arrow-left me-1"></i>Continue Shopping</a>
        </div>
    </div>
</nav>

<main class="main-content container my-5">
    <?php if ($orderSuccess): ?>
        <div class="auth-card text-center mx-auto" style="max-width:540px;">
            <div class="display-4 text-success mb-2"><i class="bi bi-check-circle-fill"></i></div>
            <h3 class="fw-bold mb-2">Order Confirmed!</h3>
            <p class="text-muted mb-3">Thank you, <strong><?php echo e($orderSuccess['name']); ?></strong>. Your Cash on Delivery order has been placed.</p>
            <div class="bg-light rounded-3 p-3 mb-4 text-start">
                <div class="d-flex justify-content-between small text-muted">
                    <span>Invoice No</span><strong class="text-dark"><?php echo e($orderSuccess['invoice_no']); ?></strong>
                </div>
                <div class="d-flex justify-content-between small text-muted mt-1">
                    <span>Order Reference</span><strong class="text-dark">#BSM-<?php echo str_pad((string)$orderSuccess['id'], 5, '0', STR_PAD_LEFT); ?></strong>
                </div>
                <?php if ($orderSuccess['points_redeemed'] > 0): ?>
                    <div class="d-flex justify-content-between small text-success mt-1">
                        <span>Points Redeemed (<?php echo (int)$orderSuccess['points_redeemed']; ?> pts)</span>
                        <strong>− ৳ <?php echo number_format($orderSuccess['points_discount'], 2); ?></strong>
                    </div>
                <?php endif; ?>
                <div class="d-flex justify-content-between align-items-center border-top pt-2 mt-2">
                    <span class="fw-semibold">Total Payable (COD)</span>
                    <span class="fw-bold fs-4 text-success">৳ <?php echo number_format($orderSuccess['payable'], 2); ?></span>
                </div>
                <?php if ($uid !== null): ?>
                    <div class="small text-primary mt-2">
                        <i class="bi bi-stars me-1"></i>Earned <strong><?php echo (int)$orderSuccess['points_earned']; ?></strong> reward points.
                    </div>
                <?php endif; ?>
            </div>
            <div class="d-flex justify-content-center gap-2">
                <a href="invoice.php?order_id=<?php echo (int)$orderSuccess['id']; ?>" target="_blank" class="btn btn-outline-dark px-4">
                    <i class="bi bi-printer me-1"></i>View / Print Invoice
                </a>
                <a href="index.php" class="btn btn-brand px-4">Back to Shop</a>
            </div>
        </div>
    <?php else: ?>
        <h3 class="fw-bold mb-4"><i class="bi bi-bag-check me-2 text-danger"></i>Your Shopping Cart</h3>
        <?php if ($errorMsg !== ''): ?>
            <div class="alert alert-danger rounded-3 border-0 shadow-sm"><?php echo e($errorMsg); ?></div>
        <?php endif; ?>
        <?php if (!empty($_SESSION['cart'])): ?>
        <div class="row g-4">
            <div class="col-lg-8">
                <div class="bg-white border rounded-4 shadow-sm overflow-hidden">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3">Product</th>
                                    <th>Price</th>
                                    <th class="text-center">Quantity</th>
                                    <th>Subtotal</th>
                                    <th class="text-end pe-3">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $grand = 0.0;
                                $pstmt = $conn->prepare("SELECT id, name, category, price, image FROM products WHERE id = ? LIMIT 1");
                                foreach ($_SESSION['cart'] as $id => $qty):
                                    $id = (int)$id;
                                    $qty = max(1, (int)$qty);
                                    $pstmt->bind_param("i", $id);
                                    $pstmt->execute();
                                    if ($p = $pstmt->get_result()->fetch_assoc()):
                                        $sub = (float)$p['price'] * $qty;
                                        $grand += $sub;
                                        $imgFile = basename((string)$p['image']);
                                        $imgPath = "uploads/" . $imgFile;
                                        $src = ($imgFile !== '' && file_exists($imgPath)) ? $imgPath : "https://placehold.co/100x100/f1f5f9/475569?text=Item";
                                ?>
                                <tr>
                                    <td class="ps-3">
                                        <div class="d-flex align-items-center gap-3">
                                            <img src="<?php echo e($src); ?>" class="cart-thumb" alt="<?php echo e($p['name']); ?>">
                                            <div>
                                                <div class="fw-semibold"><?php echo e($p['name']); ?></div>
                                                <div class="small text-muted"><?php echo e($p['category']); ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>৳ <?php echo number_format((float)$p['price'], 2); ?></td>
                                    <td class="text-center">
                                        <div class="btn-group btn-group-sm">
                                            <a href="cart.php?qty_action=dec&id=<?php echo $id; ?>" class="btn btn-outline-secondary">−</a>
                                            <span class="btn btn-light disabled fw-bold text-dark"><?php echo $qty; ?></span>
                                            <a href="cart.php?qty_action=inc&id=<?php echo $id; ?>" class="btn btn-outline-secondary">+</a>
                                        </div>
                                    </td>
                                    <td class="fw-bold">৳ <?php echo number_format($sub, 2); ?></td>
                                    <td class="text-end pe-3">
                                        <a href="cart.php?remove=<?php echo $id; ?>" class="btn btn-sm btn-outline-danger rounded-3"><i class="bi bi-trash"></i></a>
                                    </td>
                                </tr>
                                <?php endif; endforeach; ?>
                                <?php $pstmt->close(); ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="d-flex justify-content-between mt-3">
                    <a href="index.php" class="btn btn-outline-secondary btn-sm rounded-3"><i class="bi bi-arrow-left me-1"></i>Continue Shopping</a>
                    <a href="cart.php?clear=1" class="btn btn-outline-danger btn-sm rounded-3" onclick="return confirm('Clear your entire cart?');">Clear Cart</a>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="bg-white border rounded-4 p-4 shadow-sm">
                    <h5 class="fw-bold mb-3">Cash on Delivery Checkout</h5>
                    <div class="d-flex justify-content-between mb-2 text-muted small">
                        <span>Subtotal</span><span>৳ <?php echo number_format($grand, 2); ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-2 text-muted small">
                        <span>Delivery Charge</span><span class="text-success fw-semibold">FREE</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center border-top border-bottom py-2 mb-3">
                        <span class="fw-bold">Grand Total</span>
                        <span class="fw-extrabold fs-5 text-success">৳ <?php echo number_format($grand, 2); ?></span>
                    </div>
                    <form method="POST">
                        <div class="mb-2">
                            <label class="form-label small fw-semibold">Full Name</label>
                            <input type="text" name="customer_name" class="form-control bg-light" value="<?php echo e($_SESSION['name'] ?? ''); ?>" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold">Phone Number</label>
                            <input type="text" name="phone" class="form-control bg-light" placeholder="01XXXXXXXXX" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Full Delivery Address</label>
                            <textarea name="address" class="form-control bg-light" rows="3" placeholder="House, Road, Area, District" required></textarea>
                        </div>
                        <?php if ($uid !== null && $userPoints > 0): ?>
                            <div class="mb-3 p-3 bg-light rounded-3 border">
                                <label class="form-label small fw-semibold mb-1">
                                    Redeem Points (Available: <?php echo (int)$userPoints; ?> pts = ৳<?php echo (int)$userPoints; ?>)
                                </label>
                                <input type="number" name="redeem_points" class="form-control form-control-sm" min="0" max="<?php echo min((int)$userPoints, (int)floor($grand)); ?>" value="0">
                                <div class="form-text">Earn <?php echo (int)floor($grand / $POINTS_PER_BDT); ?> pts on this order.</div>
                            </div>
                        <?php endif; ?>
                        <button type="submit" name="place_order" class="btn btn-brand w-100 py-2">
                            <i class="bi bi-check2-circle me-1"></i>Confirm Order (COD)
                        </button>
                    </form>
                </div>
            </div>
        </div>
        <?php else: ?>
            <div class="text-center bg-white border rounded-4 p-5 shadow-sm">
                <i class="bi bi-cart-x fs-1 text-muted"></i>
                <h5 class="mt-3 fw-bold">Your cart is empty</h5>
                <p class="text-muted small mb-3">Looks like you haven't added any items yet.</p>
                <a href="index.php" class="btn btn-brand px-4">Start Shopping</a>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</main>

<div class="page-watermark" aria-hidden="true"><img src="assets/img/logo.png" alt=""></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
