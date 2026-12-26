<?php
include '../db.php';

if (!is_admin_user()) {
    http_response_code(403);
    exit("Admin access required. <a href='../login.php'>Login</a>");
}

$uploadDir = dirname(__DIR__) . '/uploads/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}
$message = '';
$error = '';

function remove_product_image(string $filename, string $uploadDir): void {
    $filename = basename($filename);
    if ($filename !== '' && is_file($uploadDir . $filename)) {
        @unlink($uploadDir . $filename);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid security token. Please refresh and try again.';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $conn->prepare("SELECT image FROM products WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $old = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $del = $conn->prepare("DELETE FROM products WHERE id = ?");
            $del->bind_param("i", $id);
            if ($del->execute()) {
                if ($old) remove_product_image((string)$old['image'], $uploadDir);
                $message = 'Product deleted successfully.';
            } else {
                $error = 'Could not delete product.';
            }
            $del->close();
        } elseif ($action === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $category = trim($_POST['category'] ?? 'Footwear');
            $price = (float)($_POST['price'] ?? 0);
            $costPrice = (float)($_POST['cost_price'] ?? 0);
            $imageName = trim($_POST['existing_image'] ?? '');

            if ($name === '' || $category === '' || $price <= 0) {
                $error = 'Enter product name, category and a valid price.';
            } else {
                if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] !== UPLOAD_ERR_NO_FILE) {
                    $file = $_FILES['product_image'];
                    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5 * 1024 * 1024) {
                        $error = 'Image upload failed. Maximum image size is 5 MB.';
                    } else {
                        $info = @getimagesize($file['tmp_name']);
                        $mime = $info['mime'] ?? '';
                        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                        if (!$info || !isset($allowed[$mime])) {
                            $error = 'Only JPG, PNG and WEBP image files are allowed.';
                        } else {
                            $newName = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
                            if (move_uploaded_file($file['tmp_name'], $uploadDir . $newName)) {
                                if ($imageName !== '') remove_product_image($imageName, $uploadDir);
                                $imageName = $newName;
                            } else {
                                $error = 'Could not save uploaded image.';
                            }
                        }
                    }
                }
                if ($error === '') {
                    if ($id > 0) {
                        $stmt = $conn->prepare("UPDATE products SET name=?, category=?, price=?, cost_price=?, image=? WHERE id=?");
                        $stmt->bind_param("ssddsi", $name, $category, $price, $costPrice, $imageName, $id);
                    } else {
                        $stmt = $conn->prepare("INSERT INTO products (name, category, price, cost_price, image) VALUES (?, ?, ?, ?, ?)");
                        $stmt->bind_param("ssdds", $name, $category, $price, $costPrice, $imageName);
                    }
                    if ($stmt->execute()) {
                        $message = $id > 0 ? 'Product updated successfully.' : 'Product added successfully.';
                    } else {
                        $error = 'Could not save product.';
                    }
                    $stmt->close();
                }
            }
        }
    }
}

$editProduct = null;
if (isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM products WHERE id=?");
    $stmt->bind_param("i", $editId);
    $stmt->execute();
    $editProduct = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}
$products = [];
$res = $conn->query("SELECT * FROM products ORDER BY id DESC");
while ($res && ($row = $res->fetch_assoc())) $products[] = $row;
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Manage Products — BdShopMart</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-custom py-3">
 <div class="container">
  <a class="navbar-brand brand-title" href="../index.php">BdShopMart <span class="badge text-bg-danger">Admin</span></a>
  <div class="d-flex gap-2 flex-wrap">
   <a href="orders.php" class="btn btn-outline-dark btn-sm">Orders</a>
   <a href="../index.php" class="btn btn-outline-secondary btn-sm">Storefront</a>
   <a href="../logout.php" class="btn btn-outline-danger btn-sm">Logout</a>
  </div>
 </div>
</nav>
<main class="container py-4 py-lg-5">
 <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
  <div><h2 class="fw-bold mb-1">Product Management</h2><p class="text-muted mb-0">Add shoes, upload product photos and manage your store catalog.</p></div>
  <span class="badge text-bg-light border text-dark p-2"><?= count($products) ?> Products</span>
 </div>
 <?php if ($message): ?><div class="alert alert-success"><?= e($message) ?></div><?php endif; ?>
 <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
 <div class="row g-4">
  <div class="col-lg-4">
   <div class="card border-0 shadow-sm">
    <div class="card-body p-4">
     <h5 class="fw-bold mb-3"><?= $editProduct ? 'Edit Product' : 'Add New Product' ?></h5>
     <form method="post" enctype="multipart/form-data">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int)($editProduct['id'] ?? 0) ?>">
      <input type="hidden" name="existing_image" value="<?= e($editProduct['image'] ?? '') ?>">
      <div class="mb-3"><label class="form-label fw-semibold">Product / Shoe Name</label><input class="form-control" name="name" required maxlength="180" value="<?= e($editProduct['name'] ?? '') ?>" placeholder="e.g. Men's Sports Sneakers"></div>
      <div class="mb-3"><label class="form-label fw-semibold">Category</label><input class="form-control" name="category" required maxlength="100" value="<?= e($editProduct['category'] ?? 'Footwear') ?>"></div>
      <div class="mb-3"><label class="form-label fw-semibold">Price (BDT)</label><input class="form-control" type="number" name="price" min="0.01" step="0.01" required value="<?= e($editProduct['price'] ?? '') ?>"></div>
      <div class="mb-3"><label class="form-label fw-semibold">Purchase / Cost Price (BDT)</label><input class="form-control" type="number" name="cost_price" min="0" step="0.01" value="<?= e($editProduct['cost_price'] ?? '0.00') ?>" required><div class="form-text">Used to calculate gross profit in Excel report.</div></div>
      <div class="mb-3"><label class="form-label fw-semibold">Shoe / Product Picture</label><input class="form-control" type="file" name="product_image" accept="image/jpeg,image/png,image/webp"><div class="form-text">JPG, PNG or WEBP. Maximum 5 MB.</div></div>
      <?php if (!empty($editProduct['image']) && is_file($uploadDir . basename($editProduct['image']))): ?>
       <img src="../uploads/<?= e(basename($editProduct['image'])) ?>" class="rounded border mb-3" style="width:110px;height:90px;object-fit:cover" alt="Current product image">
      <?php endif; ?>
      <button class="btn btn-brand w-100"><i class="bi bi-cloud-upload me-1"></i><?= $editProduct ? 'Update Product' : 'Add Product' ?></button>
      <?php if ($editProduct): ?><a href="products.php" class="btn btn-light w-100 mt-2">Cancel Edit</a><?php endif; ?>
     </form>
    </div>
   </div>
  </div>
  <div class="col-lg-8">
   <div class="card border-0 shadow-sm">
    <div class="card-body p-0">
     <div class="p-3 border-bottom"><h5 class="fw-bold mb-0">All Products</h5></div>
     <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
       <thead class="table-light"><tr><th class="ps-3">Product</th><th>Category</th><th>Price</th><th class="text-end pe-3">Actions</th></tr></thead>
       <tbody>
       <?php foreach ($products as $p): $img = basename((string)$p['image']); ?>
        <tr>
         <td class="ps-3"><div class="d-flex align-items-center gap-2">
          <?php if ($img && is_file($uploadDir.$img)): ?><img src="../uploads/<?= e($img) ?>" style="width:58px;height:58px;object-fit:cover" class="rounded border" alt="<?= e($p['name']) ?>"><?php else: ?><div class="bg-light rounded border d-flex align-items-center justify-content-center" style="width:58px;height:58px"><i class="bi bi-image text-muted fs-4"></i></div><?php endif; ?>
          <span class="fw-semibold"><?= e($p['name']) ?></span>
         </div></td>
         <td><?= e($p['category']) ?></td><td class="fw-bold">৳ <?= number_format((float)$p['price'],2) ?></td>
         <td class="text-end pe-3"><div class="d-inline-flex gap-1">
          <a href="products.php?edit=<?= (int)$p['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
          <form method="post" onsubmit="return confirm('Delete this product?')"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
         </div></td>
        </tr>
       <?php endforeach; ?>
       <?php if (!$products): ?><tr><td colspan="4" class="text-center text-muted py-4">No products added yet.</td></tr><?php endif; ?>
       </tbody>
      </table>
     </div>
    </div>
   </div>
  </div>
 </div>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
