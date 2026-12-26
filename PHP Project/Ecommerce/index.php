<?php
include 'db.php';

if (isset($_GET['add']) && is_numeric($_GET['add'])) {
    $pid = (int)$_GET['add'];
    if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
        $_SESSION['cart'] = [];
    }
    $_SESSION['cart'][$pid] = ($_SESSION['cart'][$pid] ?? 0) + 1;
    header("Location: index.php?added=1");
    exit;
}

$cartCount = 0;
if (!empty($_SESSION['cart']) && is_array($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $q) {
        $cartCount += max(0, (int)$q);
    }
}

$userPoints = 0;
$uid = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
if ($uid !== null) {
    $ustmt = $conn->prepare("SELECT points FROM users WHERE id = ? LIMIT 1");
    $ustmt->bind_param("i", $uid);
    $ustmt->execute();
    if ($urow = $ustmt->get_result()->fetch_assoc()) {
        $userPoints = (int)$urow['points'];
    }
    $ustmt->close();
}

$products = [];
$res = $conn->query("SELECT id, name, category, price, image FROM products ORDER BY id DESC");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $products[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BdShopMart — Storefront</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-custom sticky-top py-3">
    <div class="container">
        <a class="navbar-brand brand-title" href="index.php"><img src="assets/img/logo.png" alt="BdShopMart Logo" class="brand-logo-img"><span>BdShopMart</span></a>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php if ($uid !== null): ?>
                <span class="badge bg-warning-subtle text-dark border px-3 py-2">
                    <i class="bi bi-star-fill text-warning me-1"></i><?php echo $userPoints; ?> pts
                </span>
                <span class="small text-muted fw-semibold"><?php echo e($_SESSION['name'] ?? ''); ?></span>
                <?php if (is_admin_user()): ?>
                    <a href="admin/orders.php" class="btn btn-outline-dark btn-sm">Admin</a>
                <?php endif; ?>
                <a href="logout.php" class="btn btn-outline-secondary btn-sm">Logout</a>
            <?php else: ?>
                <a href="login.php" class="btn btn-outline-dark btn-sm">Login</a>
                <a href="register.php" class="btn btn-outline-danger btn-sm">Register</a>
            <?php endif; ?>
            <a href="cart.php" class="btn btn-brand btn-sm px-3">
                <i class="bi bi-bag me-1"></i>Cart (<?php echo $cartCount; ?>)
            </a>
        </div>
    </div>
</nav>

<main class="container my-5">
    <?php if (isset($_GET['registered'])): ?>
        <div class="alert alert-success rounded-3">Account created successfully! Welcome to BdShopMart.</div>
    <?php endif; ?>
    <?php if (isset($_GET['added'])): ?>
        <div class="alert alert-success rounded-3">Item added to your cart.</div>
    <?php endif; ?>
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="fw-bold mb-0">Featured Products</h3>
        <a href="cart.php" class="btn btn-outline-dark btn-sm">Go to Checkout</a>
    </div>
    <div class="row g-4">
        <?php foreach ($products as $p): ?>
            <?php
            $imgFile = basename((string)($p['image'] ?? ''));
            $imgPath = "uploads/" . $imgFile;
            $src = ($imgFile !== '' && file_exists($imgPath))
                ? $imgPath
                : "https://placehold.co/400x260/f1f5f9/475569?text=BdShopMart";
            ?>
            <div class="col-md-6 col-lg-3">
                <div class="card h-100 border rounded-4 shadow-sm overflow-hidden">
                    <img src="<?php echo e($src); ?>" class="card-img-top" style="height:180px;object-fit:cover;" alt="<?php echo e($p['name']); ?>">
                    <div class="card-body d-flex flex-column">
                        <div class="small text-uppercase fw-semibold text-success mb-1"><?php echo e($p['category']); ?></div>
                        <h6 class="fw-bold"><?php echo e($p['name']); ?></h6>
                        <div class="fw-bold fs-5 mt-auto mb-3">৳ <?php echo number_format((float)$p['price'], 2); ?></div>
                        <a href="index.php?add=<?php echo (int)$p['id']; ?>" class="btn btn-brand w-100">Add to Cart</a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</main>

<div class="page-watermark" aria-hidden="true"><img src="assets/img/logo.png" alt=""></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
