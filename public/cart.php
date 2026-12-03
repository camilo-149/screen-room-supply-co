<?php
declare(strict_types=1);
session_start();

require __DIR__ . '/../includes/db.php';

function h(?string $str): string {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

$cart       = $_SESSION['cart'] ?? [];
$cartItems  = [];
$subtotal   = 0.0;
$totalItems = 0;

if (!empty($cart)) {
    $prodStmt = $pdo->prepare('
        SELECT p.*, c.name AS category_name
        FROM products p
        JOIN categories c ON c.category_id = p.category_id
        WHERE p.product_id = :pid
    ');

    $optStmt = $pdo->prepare('
        SELECT option_id, option_type, label, price_adjustment, stock, image
        FROM product_options
        WHERE product_id = :pid AND option_id = :oid
    ');

    foreach ($cart as $rawKey => $rawQty) {
        if (str_contains((string) $rawKey, ':')) {
            [$pidStr, $oidStr] = explode(':', (string) $rawKey, 2);
            $pid = (int) $pidStr;
            $oid = (int) $oidStr;
        } else {
            $pid = (int) $rawKey;
            $oid = 0;
        }
        $cartKey = $pid . ':' . $oid;

        $prodStmt->execute([':pid' => $pid]);
        $product = $prodStmt->fetch(PDO::FETCH_ASSOC);

        if (!$product) {
            unset($_SESSION['cart'][$rawKey]);
            continue;
        }

        $unitPrice   = (float) $product['price'];
        $availStock  = (int) $product['stock'];
        $displayImg  = !empty($product['image']) ? $product['image'] : 'placeholder.png';
        $optionLabel = '';

        if ($oid > 0) {
            $optStmt->execute([':pid' => $pid, ':oid' => $oid]);
            $opt = $optStmt->fetch(PDO::FETCH_ASSOC);
            if (!$opt || (int) $opt['stock'] <= 0) {
                unset($_SESSION['cart'][$rawKey]);
                continue;
            }
            $unitPrice   += (float) $opt['price_adjustment'];
            $availStock   = (int) $opt['stock'];
            $optionLabel  = $opt['option_type'] . ': ' . $opt['label'];
            if (!empty($opt['image'])) {
                $displayImg = $opt['image'];
            }
        } elseif ($availStock <= 0) {
            unset($_SESSION['cart'][$rawKey]);
            continue;
        }

        $qty = min($availStock, max(1, (int) $rawQty));
        if ((string) $rawKey !== $cartKey) {
            unset($_SESSION['cart'][$rawKey]);
        }
        $_SESSION['cart'][$cartKey] = $qty;

        $lineTotal   = $unitPrice * $qty;
        $subtotal   += $lineTotal;
        $totalItems += $qty;

        $cartItems[] = [
            'cart_key'      => $cartKey,
            'product_id'    => $pid,
            'name'          => $product['name'],
            'brand'         => $product['brand'],
            'category_name' => $product['category_name'],
            'option_label'  => $optionLabel,
            'image'         => $displayImg,
            'unit_price'    => $unitPrice,
            'stock'         => $availStock,
            'cart_qty'      => $qty,
            'line_total'    => $lineTotal,
        ];
    }
}

$taxRate    = 0.06625; // 6.625% NJ Sales Tax
$taxAmount  = round($subtotal * $taxRate, 2);
$grandTotal = $subtotal + $taxAmount;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shopping Cart | Screen Room Supply Co.</title>
    <link rel="stylesheet" href="css/style.css?v=8">
</head>
<body>

<header class="site-header">
    <a href="index.php" class="logo-link">
        <img src="images/screen-room-supply-co-title.png" alt="Screen Room Supply Co." class="site-logo">
    </a>
</header>

<main class="catalog-container">
    <div class="catalog-topbar" style="margin-top: 28px;">
        <div>
            <h2>Your Screening Room Cart</h2>
            <p class="subtext"><?= $totalItems ?> item<?= $totalItems === 1 ? '' : 's' ?> ready for your theater build</p>
        </div>
        <a href="index.php" class="btn-outline">&larr; Continue Shopping</a>
    </div>

    <?php if (empty($cartItems)): ?>
        <div class="cart-empty-box">
            <h3>Your cart is currently empty</h3>
            <p>Browse our Dolby Atmos audio, 4K laser projectors, theater seating, and concessions to get started.</p>
            <a href="index.php#categories-section" class="btn-primary">Explore Catalog</a>
        </div>
    <?php else: ?>
        <div class="cart-layout">
            <!-- Cart Items Column -->
            <div class="cart-items-list">
                <?php foreach ($cartItems as $item): ?>
                    <div class="cart-row">
                        <img src="images/products/<?= h($item['image']) ?>" alt="<?= h($item['name']) ?>" class="cart-thumb">

                        <div class="cart-item-info">
                            <span class="cart-brand"><?= h($item['brand']) ?> &bull; <?= h($item['category_name']) ?></span>
                            <h3>
                                <a href="product.php?id=<?= (int) $item['product_id'] ?>"><?= h($item['name']) ?></a>
                            </h3>
                            <?php if ($item['option_label'] !== ''): ?>
                                <p class="cart-option-badge" style="margin: 0 0 6px; color: #e5c158; font-size: 0.88em; font-weight: 600;">
                                    <?= h($item['option_label']) ?>
                                </p>
                            <?php endif; ?>
                            <p class="cart-unit-price">$<?= number_format($item['unit_price'], 2) ?> each</p>
                            <p class="cart-stock">In stock: <?= (int) $item['stock'] ?> available</p>
                        </div>

                        <div class="cart-controls">
                            <!-- Quantity Update Form -->
                            <form action="cart_action.php" method="POST" class="qty-form">
                                <input type="hidden" name="action" value="update">
                                <input type="hidden" name="cart_key" value="<?= h($item['cart_key']) ?>">
                                <input type="hidden" name="redirect" value="cart.php">

                                <button type="submit" name="qty" value="<?= $item['cart_qty'] - 1 ?>" class="qty-btn" aria-label="Decrease quantity">&minus;</button>
                                <span class="qty-display"><?= $item['cart_qty'] ?></span>
                                <button type="submit" name="qty" value="<?= $item['cart_qty'] + 1 ?>" class="qty-btn"
                                    <?= $item['cart_qty'] >= (int) $item['stock'] ? 'disabled' : '' ?>
                                    aria-label="Increase quantity">+</button>
                            </form>

                            <div class="cart-line-total">$<?= number_format($item['line_total'], 2) ?></div>

                            <!-- Remove Item Form -->
                            <form action="cart_action.php" method="POST">
                                <input type="hidden" name="action" value="remove">
                                <input type="hidden" name="cart_key" value="<?= h($item['cart_key']) ?>">
                                <input type="hidden" name="redirect" value="cart.php">
                                <button type="submit" class="remove-link">Remove</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>

                <form action="cart_action.php" method="POST" style="text-align: right; margin-top: 8px;">
                    <input type="hidden" name="action" value="clear">
                    <input type="hidden" name="redirect" value="cart.php">
                    <button type="submit" class="btn-outline">Clear Entire Cart</button>
                </form>
            </div>

            <!-- Order Summary Sidebar -->
            <aside class="cart-summary">
                <h3>Order Summary</h3>

                <div class="summary-line">
                    <span>Subtotal (<?= $totalItems ?> item<?= $totalItems === 1 ? '' : 's' ?>)</span>
                    <span>$<?= number_format($subtotal, 2) ?></span>
                </div>

                <div class="summary-line">
                    <span>Estimated Tax (6.625%)</span>
                    <span>$<?= number_format($taxAmount, 2) ?></span>
                </div>

                <div class="summary-line">
                    <span>Shipping and Installation</span>
                    <span class="free-tag">FREE</span>
                </div>

                <hr class="summary-divider">

                <div class="summary-total">
                    <span>Final Total</span>
                    <span>$<?= number_format($grandTotal, 2) ?></span>
                </div>

                <a href="checkout.php" class="btn-primary checkout-btn">Proceed to Checkout &rarr;</a>
            </aside>
        </div>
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

</body>
</html>