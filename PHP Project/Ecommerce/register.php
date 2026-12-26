<?php
include 'db.php';

$errorMsg = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errorMsg = "Invalid security token. Please refresh and try again.";
    } else {
        $name        = trim($_POST['name'] ?? '');
        $email       = strtolower(trim($_POST['email'] ?? ''));
        $password    = $_POST['password'] ?? '';
        $confirmPass = $_POST['confirm_password'] ?? '';

        if ($name === '' || $email === '' || $password === '') {
            $errorMsg = "Please fill in name, email, and password.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errorMsg = "Please enter a valid email address.";
        } elseif (strlen($password) < 6) {
            $errorMsg = "Password must be at least 6 characters.";
        } elseif ($password !== $confirmPass) {
            $errorMsg = "Passwords do not match.";
        } else {
            $check = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
            $check->bind_param("s", $email);
            $check->execute();
            $exists = $check->get_result()->fetch_assoc();
            $check->close();

            if ($exists) {
                $errorMsg = "An account with this email already exists.";
            } else {
                // Public registration always creates a customer account.
                // Admin accounts must be provisioned directly in the database or by an existing admin.
                $role = 'customer';
                $welcomePoints = 50;
                $hash = password_hash($password, PASSWORD_DEFAULT);

                $ins = $conn->prepare("INSERT INTO users (name, email, password_hash, role, points) VALUES (?, ?, ?, ?, ?)");
                $ins->bind_param("ssssi", $name, $email, $hash, $role, $welcomePoints);

                if ($ins->execute()) {
                    $newId = $ins->insert_id;
                    $ins->close();

                    session_regenerate_id(true);
                    $_SESSION['user_id']  = $newId;
                    $_SESSION['name']     = $name;
                    $_SESSION['email']    = $email;
                    $_SESSION['role']     = $role;
                    $_SESSION['is_admin'] = false;

                    header("Location: index.php?registered=1");
                    exit;
                } else {
                    $errorMsg = "Registration failed. Please try again.";
                }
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
    <title>Register — BdShopMart</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-custom py-3">
    <div class="container">
        <a class="navbar-brand brand-title" href="index.php"><img src="assets/img/logo.png" alt="BdShopMart Logo" class="brand-logo-img"><span>BdShopMart</span></a>
        <div class="d-flex gap-2">
            <a href="login.php" class="btn btn-outline-dark btn-sm">Login</a>
            <a href="index.php" class="btn btn-brand btn-sm">Shop</a>
        </div>
    </div>
</nav>

<main class="container my-5">
    <div class="auth-card mx-auto" style="max-width:500px;">
        <h3 class="fw-bold mb-1">Create Customer Account</h3>
        <p class="text-muted small mb-4">Register as a customer and get 50 welcome reward points.</p>

        <?php if ($errorMsg !== ''): ?>
            <div class="alert alert-danger rounded-3"><?php echo e($errorMsg); ?></div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">

            <div class="mb-3">
                <label class="form-label small fw-semibold">Full Name</label>
                <input type="text" name="name" class="form-control bg-light" value="<?php echo e($_POST['name'] ?? ''); ?>" required>
            </div>

            <div class="mb-3">
                <label class="form-label small fw-semibold">Email Address</label>
                <input type="email" name="email" class="form-control bg-light" value="<?php echo e($_POST['email'] ?? ''); ?>" required>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-sm-6">
                    <label class="form-label small fw-semibold">Password</label>
                    <input type="password" name="password" class="form-control bg-light" minlength="6" required>
                </div>
                <div class="col-sm-6">
                    <label class="form-label small fw-semibold">Confirm Password</label>
                    <input type="password" name="confirm_password" class="form-control bg-light" minlength="6" required>
                </div>
            </div>

            <button type="submit" class="btn btn-brand w-100 py-2">Register as Customer</button>
        </form>

        <div class="text-center small text-muted mt-3">
            Already have an account? <a href="login.php">Login here</a>
        </div>
    </div>
</main>

<div class="page-watermark" aria-hidden="true"><img src="assets/img/logo.png" alt=""></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
