<?php
declare(strict_types=1);
session_start();

require __DIR__ . '/../includes/db.php';

function h(?string $str): string {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}

/* ---------- Load & validate live cart items ---------- */
function loadCartSummary(PDO $pdo, array &$sessionCart): array {
    $items      = [];
    $subtotal   = 0.0;
    $totalItems = 0;

    if (empty($sessionCart)) {
        return ['items' => [], 'subtotal' => 0.0, 'tax' => 0.0, 'total' => 0.0, 'count' => 0];
    }

    $prodStmt = $pdo->prepare('
        SELECT p.product_id, p.name, p.brand, p.price, p.stock, p.image
        FROM products p
        WHERE p.product_id = :pid
    ');

    $optStmt = $pdo->prepare('
        SELECT option_id, option_type, label, price_adjustment, stock, image
        FROM product_options
        WHERE product_id = :pid AND option_id = :oid
    ');

    foreach ($sessionCart as $rawKey => $rawQty) {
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
            unset($sessionCart[$rawKey]);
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
                unset($sessionCart[$rawKey]);
                continue;
            }
            $unitPrice  += (float) $opt['price_adjustment'];
            $availStock  = (int) $opt['stock'];
            $optionLabel = $opt['option_type'] . ': ' . $opt['label'];
            if (!empty($opt['image'])) {
                $displayImg = $opt['image'];
            }
        } elseif ($availStock <= 0) {
            unset($sessionCart[$rawKey]);
            continue;
        }

        $qty = min($availStock, max(1, (int) $rawQty));
        if ((string) $rawKey !== $cartKey) {
            unset($sessionCart[$rawKey]);
        }
        $sessionCart[$cartKey] = $qty;

        $lineTotal   = $unitPrice * $qty;
        $subtotal   += $lineTotal;
        $totalItems += $qty;

        $items[] = [
            'product_id'   => $pid,
            'option_id'    => $oid,
            'name'         => $product['name'],
            'option_label' => $optionLabel,
            'image'        => $displayImg,
            'unit_price'   => $unitPrice,
            'qty'          => $qty,
            'line_total'   => $lineTotal,
        ];
    }

    $taxRate    = 0.06625; // 6.625% NJ Sales Tax
    $taxAmount  = round($subtotal * $taxRate, 2);
    $grandTotal = $subtotal + $taxAmount;

    return [
        'items'    => $items,
        'subtotal' => $subtotal,
        'tax'      => $taxAmount,
        'total'    => $grandTotal,
        'count'    => $totalItems,
    ];
}

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$summary        = loadCartSummary($pdo, $_SESSION['cart']);
$errors         = [];
$completedOrder = null;
$completedItems = [];

$form = [
    'customer_name'    => trim($_POST['customer_name'] ?? ''),
    'customer_email'   => trim($_POST['customer_email'] ?? ''),
    'shipping_address' => trim($_POST['shipping_address'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'place_order') {
    if (empty($summary['items'])) {
        $errors[] = 'Your cart is empty or items are no longer in stock.';
    }
    if ($form['customer_name'] === '') {
        $errors[] = 'Full name is required.';
    }
    if (!filter_var($form['customer_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($form['shipping_address'] === '') {
        $errors[] = 'Shipping address is required.';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $verifiedItems = [];
            $subtotal      = 0.0;

            $lockProd = $pdo->prepare('SELECT product_id, name, price, stock FROM products WHERE product_id = :pid FOR UPDATE');
            $lockOpt  = $pdo->prepare('SELECT option_id, option_type, label, price_adjustment, stock FROM product_options WHERE product_id = :pid AND option_id = :oid FOR UPDATE');

            foreach ($summary['items'] as $item) {
                $pid = (int) $item['product_id'];
                $oid = (int) $item['option_id'];
                $qty = (int) $item['qty'];

                $lockProd->execute([':pid' => $pid]);
                $prodRow = $lockProd->fetch(PDO::FETCH_ASSOC);

                if (!$prodRow) {
                    throw new RuntimeException('Product "' . $item['name'] . '" is no longer available.');
                }

                $unitPrice   = (float) $prodRow['price'];
                $optionLabel = '';

                if ($oid > 0) {
                    $lockOpt->execute([':pid' => $pid, ':oid' => $oid]);
                    $optRow = $lockOpt->fetch(PDO::FETCH_ASSOC);

                    if (!$optRow || (int) $optRow['stock'] < $qty) {
                        throw new RuntimeException('Insufficient stock remaining for "' . $prodRow['name'] . '".');
                    }

                    $unitPrice  += (float) $optRow['price_adjustment'];
                    $optionLabel = $optRow['option_type'] . ': ' . $optRow['label'];

                    $deductOpt = $pdo->prepare('UPDATE product_options SET stock = stock - :qty WHERE option_id = :oid');
                    $deductOpt->execute([':qty' => $qty, ':oid' => $oid]);
                } else {
                    if ((int) $prodRow['stock'] < $qty) {
                        throw new RuntimeException('Insufficient stock remaining for "' . $prodRow['name'] . '".');
                    }

                    $deductProd = $pdo->prepare('UPDATE products SET stock = stock - :qty WHERE product_id = :pid');
                    $deductProd->execute([':qty' => $qty, ':pid' => $pid]);
                }

                $lineTotal  = $unitPrice * $qty;
                $subtotal  += $lineTotal;

                $verifiedItems[] = [
                    'product_id'   => $pid,
                    'option_id'    => $oid > 0 ? $oid : null,
                    'name'         => $prodRow['name'],
                    'option_label' => $optionLabel,
                    'image'        => $item['image'], 
                    'unit_price'   => $unitPrice,
                    'qty'          => $qty,
                    'line_total'   => $lineTotal,
                ];
            }

            $taxAmount   = round($subtotal * 0.06625, 2);
            $grandTotal  = $subtotal + $taxAmount;
            $orderNumber = 'SRS-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

            $insertOrder = $pdo->prepare('
                INSERT INTO orders (
                    order_number, customer_name, customer_email, shipping_address,
                    subtotal, tax_amount, grand_total
                ) VALUES (
                    :order_number, :customer_name, :customer_email, :shipping_address,
                    :subtotal, :tax_amount, :grand_total
                )
                RETURNING order_id, created_at
            ');

            $insertOrder->execute([
                ':order_number'     => $orderNumber,
                ':customer_name'    => $form['customer_name'],
                ':customer_email'   => $form['customer_email'],
                ':shipping_address' => $form['shipping_address'],
                ':subtotal'         => $subtotal,
                ':tax_amount'       => $taxAmount,
                ':grand_total'      => $grandTotal,
            ]);

            $orderMeta = $insertOrder->fetch(PDO::FETCH_ASSOC);
            $orderId   = (int) $orderMeta['order_id'];

            $insertItem = $pdo->prepare('
                INSERT INTO order_items (
                    order_id, product_id, option_id, product_name,
                    option_label, unit_price, quantity, line_total
                ) VALUES (
                    :order_id, :product_id, :option_id, :product_name,
                    :option_label, :unit_price, :quantity, :line_total
                )
            ');

            foreach ($verifiedItems as $vItem) {
                $insertItem->execute([
                    ':order_id'     => $orderId,
                    ':product_id'   => $vItem['product_id'],
                    ':option_id'    => $vItem['option_id'],
                    ':product_name' => $vItem['name'],
                    ':option_label' => $vItem['option_label'],
                    ':unit_price'   => $vItem['unit_price'],
                    ':quantity'     => $vItem['qty'],
                    ':line_total'   => $vItem['line_total'],
                ]);
            }

            $pdo->commit();

            $_SESSION['cart'] = [];
            $completedOrder = [
                'order_number'     => $orderNumber,
                'created_at'       => $orderMeta['created_at'],
                'customer_name'    => $form['customer_name'],
                'customer_email'   => $form['customer_email'],
                'shipping_address' => $form['shipping_address'],
                'subtotal'         => $subtotal,
                'tax_amount'       => $taxAmount,
                'grand_total'      => $grandTotal,
            ];
            $completedItems = $verifiedItems;

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = $e->getMessage();
            $summary  = loadCartSummary($pdo, $_SESSION['cart']);
        }
    }
}

/* ---------- Prepare EmailJS payload when order succeeds ---------- */
$emailJsPayload = null;
if ($completedOrder !== null) {
    $itemRowsHtml = '';
    foreach ($completedItems as $cItem) {
        $optHtml = $cItem['option_label'] !== ''
            ? '<br><span style="font-size: 12px; color: #64748b;">' . h($cItem['option_label']) . '</span>'
            : '';
        $itemRowsHtml .= '<tr style="border-bottom: 1px solid #e2e8f0;">'
            . '<td style="padding: 10px 4px;"><strong>' . h($cItem['name']) . '</strong>' . $optHtml . '</td>'
            . '<td style="padding: 10px 4px; text-align: center;">' . (int) $cItem['qty'] . '</td>'
            . '<td style="padding: 10px 4px; text-align: right;">$' . number_format($cItem['unit_price'], 2) . '</td>'
            . '<td style="padding: 10px 4px; text-align: right;">$' . number_format($cItem['line_total'], 2) . '</td>'
            . '</tr>';
    }

    $emailJsPayload = [
        'order_number'     => $completedOrder['order_number'],
        'order_date'       => date('M j, Y g:i A', strtotime($completedOrder['created_at'])),
        'customer_name'    => $completedOrder['customer_name'],
        'customer_email'   => $completedOrder['customer_email'],
        'shipping_address' => $completedOrder['shipping_address'],
        'items_html'       => $itemRowsHtml,
        'subtotal'         => number_format($completedOrder['subtotal'], 2),
        'tax_amount'       => number_format($completedOrder['tax_amount'], 2),
        'order_total'      => number_format($completedOrder['grand_total'], 2),
    ];
}
?>
    
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $completedOrder ? 'Order Confirmed' : 'Checkout' ?> | Screen Room Supply Co.</title>
    <link rel="stylesheet" href="css/style.css?v=6">
</head>
<body>

<header class="site-header">
    <a href="index.php" class="logo-link">
        <img src="images/screen-room-supply-co-title.png" alt="Screen Room Supply Co." class="site-logo">
    </a>
</header>

<main class="catalog-container">

    <?php if ($completedOrder !== null): ?>
        <div class="checkout-confirm-card">
            <div class="confirm-badge">&#10003; ORDER CONFIRMED</div>
            <h2>Thank you, <?= h($completedOrder['customer_name']) ?>!</h2>
            <p class="subtext">
                Order <strong><?= h($completedOrder['order_number']) ?></strong> has been placed.
                A confirmation has been recorded for <strong><?= h($completedOrder['customer_email']) ?></strong>.
            </p>

            <div class="confirm-meta-grid">
                <div>
                    <h4>Shipping To</h4>
                    <p>
                        <?= h($completedOrder['customer_name']) ?><br>
                        <?= nl2br(h($completedOrder['shipping_address'])) ?>
                    </p>
                </div>
                <div>
                    <h4>Order Details</h4>
                    <p>
                        Order Ref: <strong><?= h($completedOrder['order_number']) ?></strong><br>
                        Email: <?= h($completedOrder['customer_email']) ?><br>
                        Shipping: <span class="free-tag">FREE</span>
                    </p>
                </div>
            </div>

            <div class="confirm-items">
                <h3>Items Ordered</h3>
                <?php foreach ($completedItems as $cItem): ?>
                    <div class="confirm-item-row">
                        <div class="confirm-item-left">
                            <img src="images/products/<?= h($cItem['image']) ?>" alt="<?= h($cItem['name']) ?>" class="confirm-item-thumb">
                            <div>
                                <strong><?= h($cItem['name']) ?></strong>
                                <?php if ($cItem['option_label'] !== ''): ?>
                                    <span class="confirm-opt">(<?= h($cItem['option_label']) ?>)</span>
                                <?php endif; ?>
                                <div class="confirm-qty">Qty: <?= (int) $cItem['qty'] ?> &times; $<?= number_format($cItem['unit_price'], 2) ?></div>
                            </div>
                        </div>
                        <div class="confirm-line-price">$<?= number_format($cItem['line_total'], 2) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="confirm-totals">
                <div class="summary-line">
                    <span>Subtotal</span>
                    <span>$<?= number_format($completedOrder['subtotal'], 2) ?></span>
                </div>
                <div class="summary-line">
                    <span>Sales Tax (6.625%)</span>
                    <span>$<?= number_format($completedOrder['tax_amount'], 2) ?></span>
                </div>
                <div class="summary-line">
                    <span>Shipping and Installation</span>
                    <span class="free-tag">FREE</span>
                </div>
                <hr class="summary-divider">
                <div class="summary-total">
                    <span>Final Total</span>
                    <span>$<?= number_format($completedOrder['grand_total'], 2) ?></span>
                </div>
            </div>

            <div style="margin-top: 26px; text-align: center;">
                <a href="index.php" class="btn-primary">Return to Catalog &rarr;</a>
            </div>
        </div>

    <?php elseif (empty($summary['items'])): ?>
        <div class="cart-empty-box" style="margin-top: 32px;">
            <h3>Your cart is empty</h3>
            <p>Add items from the catalog before proceeding to checkout.</p>
            <a href="index.php#categories-section" class="btn-primary">Explore Catalog</a>
        </div>

    <?php else: ?>
        <div class="catalog-topbar" style="margin-top: 28px;">
            <div>
                <h2>Checkout</h2>
                <p class="subtext">Enter your details and review your order (<?= $summary['count'] ?> item<?= $summary['count'] === 1 ? '' : 's' ?>)</p>
            </div>
            <a href="cart.php" class="btn-outline">&larr; Back to Cart</a>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="checkout-error-box" role="alert">
                <strong>Please fix the following:</strong>
                <ul>
                    <?php foreach ($errors as $err): ?>
                        <li><?= h($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" action="checkout.php" class="checkout-wrapper">
            <input type="hidden" name="action" value="place_order">

            <div class="checkout-layout">
                <!-- Left Column: Customer & Shipping Info -->
                <div class="checkout-form-card">
                    <section class="checkout-section">
                        <h3>1. Customer &amp; Delivery Details</h3>

                        <div class="form-group">
                            <label for="customer_name">Full Name *</label>
                            <input type="text" id="customer_name" name="customer_name" required
                                   value="<?= h($form['customer_name']) ?>" placeholder="FirstName LastName ">
                        </div>

                        <div class="form-group">
                            <label for="customer_email">Email Address *</label>
                            <input type="email" id="customer_email" name="customer_email" required
                                   value="<?= h($form['customer_email']) ?>" placeholder="name@example.com">
                        </div>

                        <div class="form-group">
                            <label for="shipping_address">Shipping Address *</label>
                            <textarea id="shipping_address" name="shipping_address" rows="4" required
                                      placeholder="360 Martin Luther King Blvd&#10;Newark, NJ 07102"><?= h($form['shipping_address']) ?></textarea>
                        </div>
                    </section>
                </div>

                <!-- Right Column: Order Summary -->
                <aside class="cart-summary checkout-summary-card">
                    <h3>2. Order Summary</h3>

                    <div class="checkout-mini-list">
                        <?php foreach ($summary['items'] as $item): ?>
                            <div class="checkout-mini-item">
                                <img src="images/products/<?= h($item['image']) ?>" alt="<?= h($item['name']) ?>">
                                <div class="checkout-mini-info">
                                    <div class="mini-title"><?= h($item['name']) ?></div>
                                    <?php if ($item['option_label'] !== ''): ?>
                                        <div class="mini-opt"><?= h($item['option_label']) ?></div>
                                    <?php endif; ?>
                                    <div class="mini-qty">Qty: <?= (int) $item['qty'] ?> &times; $<?= number_format($item['unit_price'], 2) ?></div>
                                </div>
                                <div class="mini-price">$<?= number_format($item['line_total'], 2) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <hr class="summary-divider">

                    <div class="summary-line">
                        <span>Subtotal (<?= $summary['count'] ?> item<?= $summary['count'] === 1 ? '' : 's' ?>)</span>
                        <span>$<?= number_format($summary['subtotal'], 2) ?></span>
                    </div>

                    <div class="summary-line">
                        <span>Estimated Tax (6.625%)</span>
                        <span>$<?= number_format($summary['tax'], 2) ?></span>
                    </div>

                    <div class="summary-line">
                        <span>Shipping AND Installation</span>
                        <span class="free-tag">FREE</span>
                    </div>

                    <hr class="summary-divider">

                    <div class="summary-total">
                        <span>Final Total</span>
                        <span>$<?= number_format($summary['total'], 2) ?></span>
                    </div>
                </aside>
            </div>

            <!-- Bottom Submit Bar -->
            <div class="checkout-submit-bar">
                <p class="checkout-note">An order confirmation receipt will be sent to your email address.</p>
                <button type="submit" class="btn-primary checkout-submit-btn">
                    Place Order &bull; $<?= number_format($summary['total'], 2) ?>
                </button>
            </div>
        </form>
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

<?php if ($emailJsPayload !== null): ?>
<script src="https://cdn.jsdelivr.net/npm/@emailjs/browser@4/dist/email.min.js"></script>
<script>
    (function () {
        const PUBLIC_KEY  = 'dllu90vDFzSWpOAki';
        const SERVICE_ID  = 'service_c7bvpwa';
        const TEMPLATE_ID = 'template_5d3yw0q';

        const orderData = <?= json_encode($emailJsPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const sentKey   = 'emailjs_sent_' + orderData.order_number;

        if (!sessionStorage.getItem(sentKey)) {
            emailjs.init({ publicKey: PUBLIC_KEY });
            emailjs.send(SERVICE_ID, TEMPLATE_ID, orderData)
                .then(function () {
                    sessionStorage.setItem(sentKey, '1');
                    console.log('Admin order notification sent via EmailJS.');
                })
                .catch(function (error) {
                    console.error('EmailJS failed:', error);
                });
        }
    })();
</script>
<?php endif; ?>

</body>
</html>
