<?php
include 'db.php';

$errorMsg = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errorMsg = "Invalid security token. Please refresh and try again.";
    } else {
        $email    = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';

        if ($email === '' || $password === '') {
            $errorMsg = "Please enter email and password.";
        } else {
            $stmt = $conn->prepare("SELECT id, name, email, password_hash, role FROM users WHERE email = ? LIMIT 1");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($user && password_verify($password, $user['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['user_id']  = (int)$user['id'];
                $_SESSION['name']     = $user['name'];
                $_SESSION['email']    = $user['email'];
                $_SESSION['role']     = $user['role'];
                $_SESSION['is_admin'] = ($user['role'] === 'admin');

                if ($user['role'] === 'admin') {
                    header("Location: admin/orders.php");
                } else {
                    header("Location: index.php");
                }
                exit;
            } else {
                $errorMsg = "Invalid email or password.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — BdShopMart</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-custom py-3">
    <div class="container">
        <a class="navbar-brand brand-title" href="index.php"><img src="assets/img/logo.png" alt="BdShopMart Logo" class="brand-logo-img"><span>BdShopMart</span></a>
        <div class="d-flex gap-2">
            <a href="register.php" class="btn btn-brand btn-sm">Register</a>
        </div>
    </div>
</nav>

<main class="container my-5">
    <div class="auth-card mx-auto" style="max-width:440px;">
        <h3 class="fw-bold mb-1">Login</h3>
        <p class="text-muted small mb-4">Sign in to your Customer or Admin account.</p>

        <?php if ($errorMsg !== ''): ?>
            <div class="alert alert-danger rounded-3"><?php echo e($errorMsg); ?></div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
            <div class="mb-3">
                <label class="form-label small fw-semibold">Email Address</label>
                <input type="email" name="email" class="form-control bg-light" required>
            </div>
            <div class="mb-3">
                <label class="form-label small fw-semibold">Password</label>
                <input type="password" name="password" class="form-control bg-light" required>
            </div>
            <button type="submit" class="btn btn-brand w-100 py-2">Sign In</button>
        </form>

        <div class="text-center small text-muted mt-3">
            New here? <a href="register.php">Create an account</a>
        </div>
    </div>
</main>

<div class="page-watermark" aria-hidden="true"><img src="assets/img/logo.png" alt=""></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
