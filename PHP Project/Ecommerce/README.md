# BdShopMart Starter Pack — Bootstrap + Admin Product Image Upload

## Features
- Bootstrap 5.3.8 CSS and JavaScript bundle CDN integration.
- Bootstrap Icons.
- Customer registration/login, shopping cart, checkout, reward points and invoices.
- Admin order and user management.
- **Admin Product Management:** add/edit/delete products, upload shoe/product photos, and set category and price.
- Uploaded product photos are stored in `/uploads/` and displayed automatically in the storefront and cart.

## Installation (XAMPP)
1. Extract this folder into `C:\\xampp\\htdocs\\`.
2. Start Apache and MySQL from XAMPP.
3. Open phpMyAdmin and import `database/schema.sql`.
4. Check database settings in `db.php` (default: host `127.0.0.1`, user `root`, blank password, database `bdshopmart`).
5. Open `http://localhost/bdshopmart/` (adjust URL if your folder name differs).
6. Register a normal account.
7. Promote that account to admin in phpMyAdmin using:
   ```sql
   UPDATE users SET role = 'admin' WHERE email = 'your-email@example.com';
   ```
8. Log out and log in again. Open Admin > Manage Products, or visit `/admin/products.php`.

## Add shoe pictures from Admin
1. Log in with an admin account.
2. Open **Manage Products**.
3. Enter product name, category (e.g. Footwear), and price.
4. Select a JPG, PNG, or WEBP picture (maximum 5 MB).
5. Click **Add Product**. The product will appear on the storefront and can be added to the cart.

## Notes
- Bootstrap is loaded from jsDelivr CDN, so an internet connection is needed for Bootstrap assets. Your custom stylesheet remains in `assets/css/style.css`.
- PHP upload settings must allow at least 5 MB (`upload_max_filesize` and `post_max_size` in `php.ini`).
- Use a supported PHP version with mysqli and fileinfo/GD image metadata support.
