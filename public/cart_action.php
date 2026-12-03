<?php
declare(strict_types=1);
session_start();

require __DIR__ . '/../includes/db.php';

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

$isAjax    = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
$action    = $_POST['action'] ?? 'add';
$productId = (int) ($_POST['product_id'] ?? 0);
$optionId  = (int) ($_POST['option_id'] ?? 0);
$cartKey   = $_POST['cart_key'] ?? ($productId . ':' . $optionId);
$qty       = max(1, (int) ($_POST['qty'] ?? $_POST['quantity'] ?? 1));
$redirect  = $_POST['redirect'] ?? 'cart.php';

if (str_starts_with($redirect, 'http') || str_starts_with($redirect, '//')) {
    $redirect = 'cart.php';
}

$ok      = false;
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'add' && $productId > 0) {
        $optCheck = $pdo->prepare('SELECT COUNT(*) FROM product_options WHERE product_id = :pid');
        $optCheck->execute([':pid' => $productId]);
        $hasOptions = (int) $optCheck->fetchColumn() > 0;

        if ($hasOptions) {
            if ($optionId <= 0) {
                $message  = 'Please select an option before adding to cart.';
                $redirect = 'product.php?id=' . $productId;
            } else {
                $stmt = $pdo->prepare('
                    SELECT p.name, po.option_id, po.label, po.stock
                    FROM products p
                    JOIN product_options po ON po.product_id = p.product_id
                    WHERE p.product_id = :pid AND po.option_id = :oid
                ');
                $stmt->execute([':pid' => $productId, ':oid' => $optionId]);
                $item = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($item && (int) $item['stock'] > 0) {
                    $key        = $productId . ':' . (int) $item['option_id'];
                    $currentQty = (int) ($_SESSION['cart'][$key] ?? 0);
                    $_SESSION['cart'][$key] = min((int) $item['stock'], $currentQty + $qty);
                    $ok      = true;
                    $message = 'Added "' . $item['name'] . ' (' . $item['label'] . ')" to your cart.';
                } else {
                    $message  = 'Sorry, that selected option is currently out of stock.';
                    $redirect = 'product.php?id=' . $productId;
                }
            }
        } else {
            $stmt = $pdo->prepare('SELECT product_id, name, stock FROM products WHERE product_id = :pid');
            $stmt->execute([':pid' => $productId]);
            $product = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($product && (int) $product['stock'] > 0) {
                $key        = $productId . ':0';
                $currentQty = (int) ($_SESSION['cart'][$key] ?? 0);
                $_SESSION['cart'][$key] = min((int) $product['stock'], $currentQty + $qty);
                $ok      = true;
                $message = 'Added "' . $product['name'] . '" to your cart.';
            } else {
                $message = 'Sorry, that item is currently out of stock.';
            }
        }
    } elseif ($action === 'update' && str_contains($cartKey, ':')) {
        [$pidStr, $oidStr] = explode(':', $cartKey, 2);
        $pid          = (int) $pidStr;
        $oid          = (int) $oidStr;
        $requestedQty = (int) ($_POST['qty'] ?? 0);

        if ($requestedQty <= 0) {
            unset($_SESSION['cart'][$cartKey]);
        } else {
            if ($oid > 0) {
                $stmt = $pdo->prepare('SELECT stock FROM product_options WHERE product_id = :pid AND option_id = :oid');
                $stmt->execute([':pid' => $pid, ':oid' => $oid]);
            } else {
                $stmt = $pdo->prepare('SELECT stock FROM products WHERE product_id = :pid');
                $stmt->execute([':pid' => $pid]);
            }
            $stock = (int) $stmt->fetchColumn();

            if ($stock > 0) {
                $_SESSION['cart'][$cartKey] = min($stock, $requestedQty);
            } else {
                unset($_SESSION['cart'][$cartKey]);
            }
        }
        $ok = true;
    } elseif ($action === 'remove' && $cartKey !== '') {
        unset($_SESSION['cart'][$cartKey]);
        $ok = true;
    } elseif ($action === 'clear') {
        $_SESSION['cart'] = [];
        $ok = true;
    }
}

if ($isAjax) {
    header('Content-Type: application/json');
    echo json_encode([
        'ok'         => $ok,
        'message'    => $message,
        'cart_count' => array_sum($_SESSION['cart']),
    ]);
    exit;
}

if ($message !== '') {
    $_SESSION['flash'] = $message;
}
header('Location: ' . $redirect);
exit;