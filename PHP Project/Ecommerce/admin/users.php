<?php
include '../db.php';

if (!is_admin_user()) {
    http_response_code(403);
    exit("Admin access required. <a href='../login.php'>Login</a>");
}

$errorMsg = "";
$successMsg = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_admin'])) {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errorMsg = "Invalid security token.";
    } else {
        $name     = trim($_POST['name'] ?? '');
        $email    = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';
        $role     = ($_POST['role'] ?? 'admin') === 'admin' ? 'admin' : 'customer';

        if ($name === '' || $email === '' || strlen($password) < 6) {
            $errorMsg = "Provide valid name, email, and a password of at least 6 characters.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errorMsg = "Invalid email format.";
        } else {
            $check = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
            $check->bind_param("s", $email);
            $check->execute();
            $exists = $check->get_result()->fetch_assoc();
            $check->close();

            if ($exists) {
                $errorMsg = "Email already exists.";
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $points = ($role === 'customer') ? 50 : 0;
                $ins = $conn->prepare("INSERT INTO users (name, email, password_hash, role, points) VALUES (?, ?, ?, ?, ?)");
                $ins->bind_param("ssssi", $name, $email, $hash, $role, $points);
                if ($ins->execute()) {
                    $successMsg = ucfirst($role) . " account created.";
                } else {
                    $errorMsg = "Failed to create account.";
                }
                $ins->close();
            }
        }
    }
}

$users = [];
$res = $conn->query("SELECT id, name, email, role, points, created_at FROM users ORDER BY id DESC");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $users[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Manage Users — Admin</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css">
</head>
<body class="bg-light">
<div class="container my-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="fw-bold mb-0">User & Admin Management</h3>
        <div class="d-flex gap-2">
            <a href="orders.php" class="btn btn-outline-dark btn-sm">Orders</a>
            <a href="../index.php" class="btn btn-outline-secondary btn-sm">Storefront</a>
            <a href="../logout.php" class="btn btn-outline-danger btn-sm">Logout</a>
        </div>
    </div>

    <?php if ($errorMsg !== ''): ?>
        <div class="alert alert-danger"><?php echo e($errorMsg); ?></div>
    <?php endif; ?>
    <?php if ($successMsg !== ''): ?>
        <div class="alert alert-success"><?php echo e($successMsg); ?></div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="bg-white border rounded-4 p-4 shadow-sm">
                <h5 class="fw-bold mb-3">Create Staff / Admin</h5>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Full Name</label>
                        <input type="text" name="name" class="form-control" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Email</label>
                        <input type="email" name="email" class="form-control" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Password</label>
                        <input type="password" name="password" class="form-control" minlength="6" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Role</label>
                        <select name="role" class="form-select">
                            <option value="admin">Admin</option>
                            <option value="customer">Customer</option>
                        </select>
                    </div>
                    <button type="submit" name="create_admin" class="btn btn-dark w-100">Create Account</button>
                </form>
            </div>
        </div>
        <div class="col-lg-8">
            <div class="bg-white border rounded-4 shadow-sm overflow-hidden">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th class="text-end">Points</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $u): ?>
                            <tr>
                                <td class="fw-semibold"><?php echo e($u['name']); ?></td>
                                <td><?php echo e($u['email']); ?></td>
                                <td><span class="badge <?php echo $u['role'] === 'admin' ? 'bg-danger' : 'bg-secondary'; ?>"><?php echo e($u['role']); ?></span></td>
                                <td class="text-end"><?php echo (int)$u['points']; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
