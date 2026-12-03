<?php
declare(strict_types=1);
session_start();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

require __DIR__ . '/../includes/db.php';

function h(?string $s): string {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

/* ---------- 1. Admin Authentication ---------- */
$adminPassword = getenv('ADMIN_PASSWORD') ?: 'screenroomsupply2026';
$authError     = '';

if (isset($_GET['logout'])) {
    unset($_SESSION['is_admin']);
    $dest = ($_GET['to'] ?? '') === 'store' ? 'index.php' : 'admin.php';
    header('Location: ' . $dest);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'beacon_logout') {
    unset($_SESSION['is_admin']);
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    $submitted = (string) ($_POST['password'] ?? '');
    if (hash_equals($adminPassword, $submitted)) {
        $_SESSION['is_admin'] = true;
        header('Location: admin.php');
        exit;
    }
    $authError = 'Incorrect admin password.';
}

$isAdmin = !empty($_SESSION['is_admin']);

/* ---------- 2. Handle Admin Actions ---------- */
$flashSuccess = $_SESSION['admin_success'] ?? '';
$flashError   = $_SESSION['admin_error'] ?? '';
unset($_SESSION['admin_success'], $_SESSION['admin_error']);

$productImgDir = __DIR__ . '/images/products';

function saveUploadedProductImage(array $fileInfo, string $targetDir, string $slugPrefix): string {
    $origName = (string) ($fileInfo['name'] ?? '');
    $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
        throw new RuntimeException("Invalid file type for \"{$origName}\". Only PNG, JPG, or WEBP allowed.");
    }
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }
    $fileName = $slugPrefix . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!move_uploaded_file((string) $fileInfo['tmp_name'], $targetDir . '/' . $fileName)) {
        throw new RuntimeException("Failed to save uploaded image: {$origName}");
    }
    return $fileName;
}

if ($isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'add_product') {
            $categoryId  = (int) ($_POST['category_id'] ?? 0);
            $name        = trim((string) ($_POST['name'] ?? ''));
            $brand       = trim((string) ($_POST['brand'] ?? ''));
            $price       = (float) ($_POST['price'] ?? -1);
            $stock       = (int) ($_POST['stock'] ?? 0);
            $description = trim((string) ($_POST['description'] ?? ''));

            if ($categoryId <= 0 || $name === '' || $price < 0 || $stock < 0) {
                throw new RuntimeException('Category, product name, valid price, and non-negative stock are required.');
            }

            $safeSlug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-') ?: 'product';

            // 1. Main Thumbnail Upload
            $primaryImage = null;
            if (!empty($_FILES['main_image']['name']) && ($_FILES['main_image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                if ($_FILES['main_image']['error'] !== UPLOAD_ERR_OK) {
                    throw new RuntimeException('Main thumbnail failed to upload.');
                }
                $primaryImage = saveUploadedProductImage($_FILES['main_image'], $productImgDir, $safeSlug . '-main');
            }

            // 2. Extra Gallery Uploads (ordered list)
            $extraImages = [];
            if (!empty($_FILES['extra_images']['name'][0])) {
                $totalFiles = count($_FILES['extra_images']['name']);
                for ($i = 0; $i < $totalFiles; $i++) {
                    $err = $_FILES['extra_images']['error'][$i] ?? UPLOAD_ERR_NO_FILE;
                    if ($err === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }
                    if ($err !== UPLOAD_ERR_OK) {
                        throw new RuntimeException('One of the extra gallery images failed to upload.');
                    }
                    $singleFile = [
                        'name'     => $_FILES['extra_images']['name'][$i],
                        'tmp_name' => $_FILES['extra_images']['tmp_name'][$i],
                    ];
                    $extraImages[] = saveUploadedProductImage($singleFile, $productImgDir, $safeSlug . '-gal-' . ($i + 1));
                }
            }

            $tier = $price < 500 ? 'BUDGET' : ($price < 2500 ? 'MID' : 'PREMIUM');

            $pdo->beginTransaction();

            $stmt = $pdo->prepare('
                INSERT INTO products (category_id, name, description, price, stock, tier, brand, image)
                VALUES (:category_id, :name, :description, :price, :stock, :tier, :brand, :image)
                RETURNING product_id
            ');
            $stmt->execute([
                ':category_id' => $categoryId,
                ':name'        => $name,
                ':description' => $description !== '' ? $description : null,
                ':price'       => $price,
                ':stock'       => $stock,
                ':tier'        => $tier,
                ':brand'       => $brand !== '' ? $brand : null,
                ':image'       => $primaryImage,
            ]);
            $newProductId = (int) $stmt->fetchColumn();

            if (!empty($extraImages)) {
                $imgStmt = $pdo->prepare('
                    INSERT INTO product_images (product_id, file_name, sort_order)
                    VALUES (:pid, :file_name, :sort_order)
                ');
                foreach ($extraImages as $idx => $extraFile) {
                    $imgStmt->execute([
                        ':pid'        => $newProductId,
                        ':file_name'  => $extraFile,
                        ':sort_order' => $idx + 1,
                    ]);
                }
            }

            $pdo->commit();

            $extraCount = count($extraImages);
            $photoNote  = $extraCount > 0 ? " with {$extraCount} extra gallery photo" . ($extraCount === 1 ? '' : 's') : '';
            $_SESSION['admin_success'] = "Added \"{$name}\" to the live catalog{$photoNote}.";
            header('Location: admin.php');
            exit;
        }

        if ($action === 'update_stock') {
            $productId = (int) ($_POST['product_id'] ?? 0);
            $newStock  = max(0, (int) ($_POST['stock'] ?? 0));

            $stmt = $pdo->prepare('UPDATE products SET stock = :stock WHERE product_id = :pid');
            $stmt->execute([':stock' => $newStock, ':pid' => $productId]);

            $_SESSION['admin_success'] = "Updated stock for product #{$productId} to {$newStock}.";
            header('Location: admin.php');
            exit;
        }

        if ($action === 'update_option_stock') {
            $optionId = (int) ($_POST['option_id'] ?? 0);
            $newStock = max(0, (int) ($_POST['stock'] ?? 0));

            $stmt = $pdo->prepare('UPDATE product_options SET stock = :stock WHERE option_id = :oid');
            $stmt->execute([':stock' => $newStock, ':oid' => $optionId]);

            $_SESSION['admin_success'] = "Updated option stock to {$newStock}.";
            header('Location: admin.php');
            exit;
        }

        if ($action === 'delete_product') {
            $productId = (int) ($_POST['product_id'] ?? 0);

            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM product_images WHERE product_id = :pid')->execute([':pid' => $productId]);
            $pdo->prepare('DELETE FROM product_options WHERE product_id = :pid')->execute([':pid' => $productId]);
            $pdo->prepare('DELETE FROM products WHERE product_id = :pid')->execute([':pid' => $productId]);
            $pdo->commit();

            $_SESSION['admin_success'] = "Removed product #{$productId} from the catalog.";
            header('Location: admin.php');
            exit;
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $msg = $e->getMessage();
        if (str_contains($msg, 'order_items_product_id_fkey') || str_contains($msg, 'order_items_option_id_fkey')) {
            $msg = 'Cannot delete this product because it already appears on a customer order. Set its stock to 0 instead.';
        }
        $_SESSION['admin_error'] = $msg;
        header('Location: admin.php');
        exit;
    }
}

/* ---------- 3. Load Data for Admin Dashboard ---------- */
$categories = $pdo->query('SELECT category_id, name FROM categories ORDER BY category_id')->fetchAll(PDO::FETCH_ASSOC);

$products = $pdo->query('
    SELECT p.*, c.name AS category_name,
           (SELECT COUNT(*) FROM product_images pi WHERE pi.product_id = p.product_id) AS gallery_count
    FROM products p
    JOIN categories c ON c.category_id = p.category_id
    ORDER BY p.product_id DESC
')->fetchAll(PDO::FETCH_ASSOC);

$optionsByProduct = [];
$optRows = $pdo->query('SELECT option_id, product_id, label, price_adjustment, stock FROM product_options ORDER BY option_id ASC')->fetchAll(PDO::FETCH_ASSOC);
foreach ($optRows as $opt) {
    $optionsByProduct[(int) $opt['product_id']][] = $opt;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Store Admin | Screen Room Supply Co.</title>
    <link rel="stylesheet" href="css/style.css?v=6">
    <style>
        .admin-wrap { max-width: 1180px; margin: 28px auto 60px; padding: 0 20px; }
        .admin-card { background: #141821; border: 1px solid #2a3142; border-radius: 12px; padding: 24px; margin-bottom: 28px; }
        .admin-card h2, .admin-card h3 { color: #e5c158; margin-top: 0; }
        .admin-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; }
        .upload-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 18px; margin-top: 18px; }
        .upload-box { background: #0d1017; border: 1px dashed #3a435a; border-radius: 10px; padding: 16px; }
        .upload-box-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; }
        .upload-box-header label { font-size: 0.92rem; color: #e5c158; font-weight: 700; }
        .count-pill { background: #1b2130; color: #e5c158; border: 1px solid #3a435a; border-radius: 999px; padding: 2px 10px; font-size: 0.78rem; font-weight: 700; }
        .file-queue { list-style: none; padding: 0; margin: 12px 0 0; display: flex; flex-direction: column; gap: 8px; }
        .file-queue-item {
            display: flex; align-items: center; justify-content: space-between; gap: 10px;
            background: #141821; border: 1px solid #2a3142; border-radius: 8px; padding: 8px 10px;
        }
        .file-queue-left { display: flex; align-items: center; gap: 10px; min-width: 0; }
        .file-order-badge { background: #e5c158; color: #0d1017; font-weight: 800; font-size: 0.75rem; padding: 2px 7px; border-radius: 6px; flex-shrink: 0; }
        .file-queue-thumb { width: 42px; height: 42px; object-fit: contain; background: #090b10; border-radius: 6px; flex-shrink: 0; }
        .file-queue-name { font-size: 0.85rem; color: #f3f4f6; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 190px; }
        .file-queue-actions { display: flex; gap: 4px; flex-shrink: 0; }
        .btn-icon { background: #1b2130; color: #d1d5db; border: 1px solid #2a3142; padding: 4px 8px; border-radius: 5px; cursor: pointer; font-size: 0.8rem; }
        .btn-icon:hover:not(:disabled) { border-color: #e5c158; color: #e5c158; }
        .btn-icon:disabled { opacity: 0.35; cursor: not-allowed; }
        .btn-remove-file { background: #7f1d1d; color: #fecaca; border: 1px solid #991b1b; padding: 4px 8px; border-radius: 5px; cursor: pointer; font-size: 0.8rem; font-weight: 600; }
        .btn-remove-file:hover { background: #991b1b; color: #fff; }
        .admin-field { display: flex; flex-direction: column; gap: 6px; }
        .admin-field label { font-size: 0.9rem; color: #d1d5db; font-weight: 600; }
        .admin-field input, .admin-field select, .admin-field textarea {
            background: #0d1017; border: 1px solid #2a3142; color: #f3f4f6;
            padding: 10px 12px; border-radius: 8px; font-size: 0.95rem;
        }
        .admin-table-wrap { overflow-x: auto; }
        .admin-table { width: 100%; border-collapse: collapse; font-size: 0.94rem; }
        .admin-table th { text-align: left; padding: 12px; background: #1b2130; color: #e5c158; border-bottom: 1px solid #2a3142; }
        .admin-table td { padding: 12px; border-bottom: 1px solid #2a3142; color: #f3f4f6; vertical-align: middle; }
        .admin-thumb { width: 48px; height: 48px; object-fit: contain; background: #0d1017; border-radius: 6px; padding: 4px; }
        .badge-tier { display: inline-block; padding: 3px 8px; border-radius: 999px; font-size: 0.75rem; font-weight: 700; background: #1b2130; color: #e5c158; border: 1px solid #3a435a; }
        .btn-danger { background: #991b1b; color: #fff; border: none; padding: 8px 12px; border-radius: 6px; cursor: pointer; font-weight: 600; }
        .btn-danger:hover { background: #b91c1c; }
        .btn-small { background: #1b2130; color: #e5c158; border: 1px solid #e5c158; padding: 5px 10px; border-radius: 6px; cursor: pointer; font-weight: 600; }
        .opt-row { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 6px; font-size: 0.85rem; }
        .opt-label { color: #d1d5db; }
        .alert-ok { background: #064e3b; border: 1px solid #10b981; color: #ecfdf5; padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; }
        .alert-err { background: #7f1d1d; border: 1px solid #ef4444; color: #fef2f2; padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; }
    </style>
</head>
<body>

<header class="site-header">
    <a href="admin.php?logout=1&to=store" class="logo-link">
        <img src="images/screen-room-supply-co-title.png" alt="Screen Room Supply Co." class="site-logo">
    </a>
</header>

<main class="admin-wrap">
    <?php if (!$isAdmin): ?>
        <div class="admin-card" style="max-width: 440px; margin: 48px auto;">
            <h2>Store Owner Login</h2>
            <p class="subtext">Sign in to add, update, or remove catalog products.</p>

            <?php if ($authError !== ''): ?>
                <div class="alert-err"><?= h($authError) ?></div>
            <?php endif; ?>

            <form method="POST" action="admin.php">
                <input type="hidden" name="action" value="login">
                <div class="admin-field" style="margin-bottom: 16px;">
                    <label for="password">Admin Password</label>
                    <input type="password" id="password" name="password" required autofocus placeholder="Enter admin password">
                </div>
                <button type="submit" class="btn-primary" style="width: 100%;">Unlock Admin Dashboard</button>
            </form>
            <p style="margin-top: 16px; text-align: center;">
                <a href="index.php" class="btn-outline">&larr; Back to Storefront</a>
            </p>
        </div>

    <?php else: ?>
        <div class="catalog-topbar" style="margin-bottom: 20px;">
            <div>
                <h2>Inventory &amp; Catalog Admin</h2>
                <p class="subtext">Manage live products for Screen Room Supply Co. (<?= count($products) ?> products)</p>
            </div>
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <a href="admin.php?logout=1&to=store" class="btn-outline">View Storefront &rarr;</a>
                <a href="admin.php?logout=1" class="btn-outline">Log Out</a>
            </div>
        </div>

        <?php if ($flashSuccess !== ''): ?>
            <div class="alert-ok"><?= h($flashSuccess) ?></div>
        <?php endif; ?>
        <?php if ($flashError !== ''): ?>
            <div class="alert-err"><?= h($flashError) ?></div>
        <?php endif; ?>

        <!-- Add Product Form -->
        <section class="admin-card">
            <h3>+ Add New Product</h3>
            <form method="POST" action="admin.php" enctype="multipart/form-data">
                <input type="hidden" name="action" value="add_product">

                <div class="admin-grid">
                    <div class="admin-field">
                        <label for="name">Product Name *</label>
                        <input type="text" id="name" name="name" required placeholder="e.g., LUMEN-X 8K Laser Projector">
                    </div>

                    <div class="admin-field">
                        <label for="category_id">Category *</label>
                        <select id="category_id" name="category_id" required>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int) $cat['category_id'] ?>"><?= h($cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="admin-field">
                        <label for="brand">Brand / Manufacturer</label>
                        <input type="text" id="brand" name="brand" placeholder="e.g., XUDIO Inc.">
                    </div>

                    <div class="admin-field">
                        <label for="price">Price (USD) *</label>
                        <input type="number" id="price" name="price" step="0.01" min="0" required placeholder="499.99">
                    </div>

                    <div class="admin-field">
                        <label for="stock">Initial Stock Quantity *</label>
                        <input type="number" id="stock" name="stock" min="0" value="5" required>
                    </div>
                </div>

                <!-- Separate Main Thumbnail & Extra Gallery Uploaders -->
                <div class="upload-grid">
                    <!-- 1. Main Thumbnail -->
                    <div class="upload-box">
                        <div class="upload-box-header">
                            <label for="main_image">1. Main Thumbnail Image</label>
                            <span class="count-pill" id="main-count-pill">0 selected</span>
                        </div>
                        <input type="file" id="main_image" name="main_image" accept=".png,.jpg,.jpeg,.webp" style="width:100%; color:#d1d5db;">
                        <small style="display:block; color:#9ca3af; font-size:0.78rem; margin-top:6px;">
                            Shown on the catalog card &amp; as the first image on the product page.
                        </small>
                        <ul class="file-queue" id="main-image-preview"></ul>
                    </div>

                    <!-- 2. Extra Gallery Images -->
                    <div class="upload-box">
                        <div class="upload-box-header">
                            <label for="extra_images">2. Extra Gallery Images (Optional)</label>
                            <span class="count-pill" id="extra-count-pill">0 uploaded</span>
                        </div>
                        <input type="file" id="extra_images" name="extra_images[]" accept=".png,.jpg,.jpeg,.webp" multiple style="width:100%; color:#d1d5db;">
                        <small style="display:block; color:#9ca3af; font-size:0.78rem; margin-top:6px;">
                            Select multiple files or add more batches. Reorder with arrows or remove any file.
                        </small>
                        <ul class="file-queue" id="extra-images-list"></ul>
                    </div>
                </div>

                <div class="admin-field" style="margin-top: 16px;">
                    <label for="description">Product Description</label>
                    <textarea id="description" name="description" rows="3" placeholder="Enter specs, features, and room recommendations..."></textarea>
                </div>

                <div style="margin-top: 18px;">
                    <button type="submit" class="btn-primary">Add Product to Catalog</button>
                </div>
            </form>
        </section>

        <!-- Current Catalog Table -->
        <section class="admin-card">
            <h3>Current Catalog Products</h3>
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Image</th>
                            <th>Product</th>
                            <th>Category</th>
                            <th>Price / Tier</th>
                            <th>Stock</th>
                            <th>Remove</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($products as $p): ?>
                            <?php
                            $pid          = (int) $p['product_id'];
                            $img          = !empty($p['image']) ? $p['image'] : 'placeholder.png';
                            $options      = $optionsByProduct[$pid] ?? [];
                            $galleryCount = (int) ($p['gallery_count'] ?? 0);
                            ?>
                            <tr>
                                <td>#<?= $pid ?></td>
                                <td>
                                    <img src="images/products/<?= h($img) ?>" alt="" class="admin-thumb">
                                    <?php if ($galleryCount > 0): ?>
                                        <div style="color:#9ca3af; font-size:0.75rem;">+<?= $galleryCount ?> gallery</div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?= h($p['name']) ?></strong>
                                    <?php if (!empty($p['brand'])): ?>
                                        <div style="color:#9ca3af; font-size:0.85rem;"><?= h($p['brand']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= h($p['category_name']) ?></td>
                                <td>
                                    $<?= number_format((float) $p['price'], 2) ?><br>
                                    <span class="badge-tier"><?= h($p['tier']) ?></span>
                                </td>
                                <td>
                                    <?php if (!empty($options)): ?>
                                        <?php foreach ($options as $opt): ?>
                                            <form method="POST" action="admin.php" class="opt-row">
                                                <input type="hidden" name="action" value="update_option_stock">
                                                <input type="hidden" name="option_id" value="<?= (int) $opt['option_id'] ?>">
                                                <span class="opt-label"><?= h($opt['label']) ?>:</span>
                                                <div style="display:flex; gap:5px; align-items:center;">
                                                    <input type="number" name="stock" min="0" value="<?= (int) $opt['stock'] ?>"
                                                           style="width:62px; background:#0d1017; border:1px solid #2a3142; color:#fff; padding:4px 6px; border-radius:6px;">
                                                    <button type="submit" class="btn-small">Save</button>
                                                </div>
                                            </form>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <form method="POST" action="admin.php" style="display:flex; gap:6px; align-items:center;">
                                            <input type="hidden" name="action" value="update_stock">
                                            <input type="hidden" name="product_id" value="<?= $pid ?>">
                                            <input type="number" name="stock" min="0" value="<?= (int) $p['stock'] ?>"
                                                   style="width:70px; background:#0d1017; border:1px solid #2a3142; color:#fff; padding:6px; border-radius:6px;">
                                            <button type="submit" class="btn-small">Save</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <form method="POST" action="admin.php" onsubmit="return confirm('Remove <?= h(addslashes($p['name'])) ?> from the catalog?');">
                                        <input type="hidden" name="action" value="delete_product">
                                        <input type="hidden" name="product_id" value="<?= $pid ?>">
                                        <button type="submit" class="btn-danger">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>
</main>

<footer class="site-footer">
    <div class="footer-title">&copy; <?= date('Y') ?> SCREEN ROOM SUPPLY CO.</div>
    <div class="footer-details">
        <span>360 Martin Luther King Blvd, Newark, NJ 07102</span>
        <span class="footer-sep">&bull;</span>
        <span>support@screenroomsupply.com</span>
        <span class="footer-sep">&bull;</span>
        <span>(198) 490-2026</span>
    </div>
</footer>

<script>
(function () {
    // 1. Main Thumbnail Preview & Remove
    const mainInput   = document.getElementById('main_image');
    const mainPreview = document.getElementById('main-image-preview');
    const mainPill    = document.getElementById('main-count-pill');

    function renderMainPreview() {
        mainPreview.innerHTML = '';
        const file = mainInput && mainInput.files && mainInput.files[0];
        if (!file) {
            mainPill.textContent = '0 selected';
            return;
        }
        mainPill.textContent = '1 selected';

        const li = document.createElement('li');
        li.className = 'file-queue-item';

        const left = document.createElement('div');
        left.className = 'file-queue-left';

        const img = document.createElement('img');
        img.className = 'file-queue-thumb';
        img.src = URL.createObjectURL(file);
        img.onload = () => URL.revokeObjectURL(img.src);

        const nameSpan = document.createElement('span');
        nameSpan.className = 'file-queue-name';
        nameSpan.textContent = file.name;
        nameSpan.title = file.name;

        left.appendChild(img);
        left.appendChild(nameSpan);

        const removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'btn-remove-file';
        removeBtn.textContent = 'Remove';
        removeBtn.addEventListener('click', () => {
            mainInput.value = '';
            renderMainPreview();
        });

        li.appendChild(left);
        li.appendChild(removeBtn);
        mainPreview.appendChild(li);
    }

    if (mainInput) {
        mainInput.addEventListener('change', renderMainPreview);
    }

    // 2. Extra Gallery Images Queue (Add batches, Reorder, Remove)
    const extraInput = document.getElementById('extra_images');
    const extraList  = document.getElementById('extra-images-list');
    const extraPill  = document.getElementById('extra-count-pill');
    let extraFiles   = [];

    function syncExtraInputFiles() {
        const dt = new DataTransfer();
        extraFiles.forEach(f => dt.items.add(f));
        extraInput.files = dt.files;
    }

    function renderExtraList() {
        extraList.innerHTML = '';
        extraPill.textContent = `${extraFiles.length} uploaded`;

        extraFiles.forEach((file, index) => {
            const li = document.createElement('li');
            li.className = 'file-queue-item';

            const left = document.createElement('div');
            left.className = 'file-queue-left';

            const badge = document.createElement('span');
            badge.className = 'file-order-badge';
            badge.textContent = `#${index + 1}`;

            const img = document.createElement('img');
            img.className = 'file-queue-thumb';
            img.src = URL.createObjectURL(file);
            img.onload = () => URL.revokeObjectURL(img.src);

            const nameSpan = document.createElement('span');
            nameSpan.className = 'file-queue-name';
            nameSpan.textContent = file.name;
            nameSpan.title = file.name;

            left.appendChild(badge);
            left.appendChild(img);
            left.appendChild(nameSpan);

            const actions = document.createElement('div');
            actions.className = 'file-queue-actions';

            const upBtn = document.createElement('button');
            upBtn.type = 'button';
            upBtn.className = 'btn-icon';
            upBtn.innerHTML = '&uarr;';
            upBtn.title = 'Move earlier';
            upBtn.disabled = index === 0;
            upBtn.addEventListener('click', () => {
                [extraFiles[index - 1], extraFiles[index]] = [extraFiles[index], extraFiles[index - 1]];
                syncExtraInputFiles();
                renderExtraList();
            });

            const downBtn = document.createElement('button');
            downBtn.type = 'button';
            downBtn.className = 'btn-icon';
            downBtn.innerHTML = '&darr;';
            downBtn.title = 'Move later';
            downBtn.disabled = index === extraFiles.length - 1;
            downBtn.addEventListener('click', () => {
                [extraFiles[index], extraFiles[index + 1]] = [extraFiles[index + 1], extraFiles[index]];
                syncExtraInputFiles();
                renderExtraList();
            });

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'btn-remove-file';
            removeBtn.textContent = 'Remove';
            removeBtn.addEventListener('click', () => {
                extraFiles.splice(index, 1);
                syncExtraInputFiles();
                renderExtraList();
            });

            actions.appendChild(upBtn);
            actions.appendChild(downBtn);
            actions.appendChild(removeBtn);

            li.appendChild(left);
            li.appendChild(actions);
            extraList.appendChild(li);
        });
    }

    if (extraInput) {
        extraInput.addEventListener('change', () => {
            const newlyPicked = Array.from(extraInput.files || []);
            newlyPicked.forEach(file => {
                const alreadyAdded = extraFiles.some(
                    existing => existing.name === file.name && existing.size === file.size && existing.lastModified === file.lastModified
                );
                if (!alreadyAdded) {
                    extraFiles.push(file);
                }
            });
            syncExtraInputFiles();
            renderExtraList();
        });
    }

    // If restored from browser Back/Forward cache, force a fresh server check
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            window.location.reload();
        }
    });
})();
</script>

</body>
</html>