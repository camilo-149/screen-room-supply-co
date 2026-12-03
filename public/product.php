<?php
declare(strict_types=1);
session_start();

$cartCount = array_sum($_SESSION['cart'] ?? []);
$flashMsg  = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

require __DIR__ . '/../includes/db.php';

function h(?string $s): string {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

/* ---------- Load the product ---------- */

$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT);
$product = null;
if ($id) {
    $stmt = $pdo->prepare(
        'SELECT p.*, c.name AS category_name
         FROM products p
         JOIN categories c ON c.category_id = p.category_id
         WHERE p.product_id = :id'
    );
    $stmt->execute([':id' => $id]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);
}
if (!$product) {
    http_response_code(404);
    echo 'Product not found. <a href="index.php">Back to the catalog</a>';
    exit;
}

/* ---------- Load its options (if any) ---------- */

$stmt = $pdo->prepare(
    'SELECT option_id, option_type, label, price_adjustment, stock, image
     FROM product_options
     WHERE product_id = :id
     ORDER BY option_id'
);
$stmt->execute([':id' => $id]);
$options    = $stmt->fetchAll(PDO::FETCH_ASSOC);
$hasOptions = count($options) > 0;

/* ---------- Load its extra gallery photos ---------- */

$stmt = $pdo->prepare(
    'SELECT file_name FROM product_images
     WHERE product_id = :id
     ORDER BY sort_order, image_id'
);
$stmt->execute([':id' => $id]);
$extraImages = $stmt->fetchAll(PDO::FETCH_COLUMN);

/* ---------- Default choice: the first option that is in stock ---------- */

$defaultOptionId    = null;
$startAdjustment    = 0.0;
$startStock         = (int) $product['stock'];
$baseImage          = $product['image'] ?? 'placeholder.png';
$startImage         = $baseImage;
$startOptionImage   = '';
$keepBaseFirst      = $hasOptions && ($options[0]['option_type'] === 'Screen size');
$hasOptionImages    = false;

if ($hasOptions) {
    foreach ($options as $o) {
        if (!empty($o['image'])) {
            $hasOptionImages = true;
            break;
        }
    }

    $startStock = 0;
    foreach ($options as $o) {
        if ((int) $o['stock'] > 0) {
            $defaultOptionId  = (int) $o['option_id'];
            $startAdjustment  = (float) $o['price_adjustment'];
            $startStock       = (int) $o['stock'];
            $startOptionImage = $o['image'] ?? '';
            if (!$keepBaseFirst && !empty($o['image'])) {
                $startImage = $o['image'];
            }
            break;
        }
    }
}

$basePrice  = (float) $product['price'];
$startPrice = $basePrice + $startAdjustment;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($product['name']) ?> | Screen Room Supply Co.</title>
    <link rel="stylesheet" href="css/style.css?v=4">
</head>
<body>
    <header class="site-header">
        <a href="index.php" class="logo-link">
            <img src="images/screen-room-supply-co-title.png" alt="Screen Room Supply Co." class="site-logo">
        </a>
    </header>

    <a href="cart.php" class="floating-cart-btn">
        <span class="cart-icon">&#128722;</span> Cart <span class="cart-count-pill"><?= $cartCount ?></span>
    </a>

    <?php if ($flashMsg !== ''): ?>
        <div class="cart-flash-toast">
            <?= h($flashMsg) ?> &mdash; <a href="cart.php">View Cart</a>
        </div>
    <?php endif; ?>

    <div class="product-page">
        <a href="index.php#product-<?= (int) $product['product_id'] ?>" class="back">&larr; Back to catalog</a>

        <div class="product-layout">
            <div class="product-images">
                <div class="gallery">
                    <img class="main-image" id="main-image"
                         src="images/products/<?= h($startImage) ?>"
                         data-start="<?= h($startImage) ?>"
                         data-base="<?= h($baseImage) ?>"
                         data-option-image="<?= h($startOptionImage) ?>"
                         data-keep-base="<?= $keepBaseFirst ? '1' : '0' ?>"
                         data-extras="<?= h(json_encode($extraImages)) ?>"
                         data-name="<?= h($product['name']) ?>"
                         alt="<?= h($product['name']) ?>">

                    <?php if ($extraImages || $hasOptionImages): ?>
                        <button type="button" class="gallery-btn prev" id="prev-btn"
                                aria-label="Previous photo">&#10094;</button>
                        <button type="button" class="gallery-btn next" id="next-btn"
                                aria-label="Next photo">&#10095;</button>
                        <span class="gallery-count" id="gallery-count"></span>
                    <?php endif; ?>
                </div>
                <?php if (!empty($product['layout_image'])): ?>
                    <h3>Setup diagram</h3>
                    <img class="layout-image"
                         src="images/products/<?= h($product['layout_image']) ?>"
                         alt="Setup diagram for <?= h($product['name']) ?>">
                <?php endif; ?>
            </div>

            <div class="product-info">
                <p class="crumb"><?= h($product['category_name']) ?></p>
                <h1><?= h($product['name']) ?></h1>
                <p class="brand"><?= h($product['brand']) ?> &middot; <?= ucfirst(strtolower($product['tier'])) ?></p>

                <p class="price" id="price" data-base="<?= $basePrice ?>">
                    $<?= number_format($startPrice, 2) ?>
                </p>

                <p class="description"><?= nl2br(h($product['description'])) ?></p>

                <form method="post" action="cart_action.php" id="buy-form">
                    <input type="hidden" name="action" value="add">
                    <input type="hidden" name="product_id" value="<?= (int) $product['product_id'] ?>">
                    <input type="hidden" name="redirect" value="product.php?id=<?= (int) $product['product_id'] ?>">

                    <?php if ($hasOptions): ?>
                        <fieldset class="options">
                            <legend><?= h($options[0]['option_type']) ?></legend>
                            <?php foreach ($options as $o): ?>
                                <?php
                                    $adj     = (float) $o['price_adjustment'];
                                    $inStock = (int) $o['stock'] > 0;
                                ?>
                                <label class="option <?= $inStock ? '' : 'sold-out' ?>">
                                    <input type="radio" name="option_id"
                                           value="<?= (int) $o['option_id'] ?>"
                                           data-adjustment="<?= $adj ?>"
                                           data-stock="<?= (int) $o['stock'] ?>"
                                           data-image="<?= h($o['image'] ?? '') ?>"
                                           <?= $inStock ? '' : 'disabled' ?>
                                           <?= (int) $o['option_id'] === $defaultOptionId ? 'checked' : '' ?>>
                                    <?= h($o['label']) ?>
                                    <?php if (!$inStock): ?>
                                        (Out of stock)
                                    <?php elseif ($adj > 0): ?>
                                        (+$<?= number_format($adj, 2) ?>)
                                    <?php endif; ?>
                                </label>
                            <?php endforeach; ?>
                        </fieldset>
                    <?php endif; ?>

                    <p class="qty-row">
                        <label for="qty">Quantity</label>
                        <input type="number" id="qty" name="quantity" value="1" min="1"
                               max="<?= max(1, $startStock) ?>" <?= $startStock > 0 ? '' : 'disabled' ?>>
                    </p>

                    <p class="stock" id="stock-note">
                        <?= $startStock > 0 ? 'In stock: ' . $startStock : 'Out of stock' ?>
                    </p>

                    <button type="submit" id="add-btn" class="add-btn" <?= $startStock > 0 ? '' : 'disabled' ?>>
                        Add to cart
                    </button>
                </form>
            </div>
        </div>
    </div>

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

<script src="js/product.js"></script>
<script src="js/cart.js?v=3"></script>
</body>
</html>