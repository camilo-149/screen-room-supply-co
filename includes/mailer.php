<?php
declare(strict_types=1);

function sendOrderEmails(array $order, array $items): bool
{
    $apiKey      = getenv('BREVO_API_KEY');
    $senderEmail = getenv('STORE_SENDER_EMAIL');

    if (!$apiKey || !$senderEmail) {
        error_log('Email skipped: BREVO_API_KEY or STORE_SENDER_EMAIL not set.');
        return false;
    }

    $orderNumber  = htmlspecialchars((string) ($order['order_number'] ?? ''), ENT_QUOTES, 'UTF-8');
    $customerName = htmlspecialchars((string) ($order['customer_name'] ?? 'Valued Customer'), ENT_QUOTES, 'UTF-8');
    $customerMail = trim((string) ($order['customer_email'] ?? ''));
    $shippingHtml = nl2br(htmlspecialchars((string) ($order['shipping_address'] ?? ''), ENT_QUOTES, 'UTF-8'));

    $subtotal = number_format((float) ($order['subtotal'] ?? 0), 2);
    $tax      = number_format((float) ($order['tax_amount'] ?? 0), 2);
    $total    = number_format((float) ($order['grand_total'] ?? 0), 2);

    if (!filter_var($customerMail, FILTER_VALIDATE_EMAIL)) {
        error_log("Invalid customer email for order {$orderNumber}");
        return false;
    }

    $rowsHtml = '';
    foreach ($items as $item) {
        $name    = htmlspecialchars((string) ($item['name'] ?? 'Item'), ENT_QUOTES, 'UTF-8');
        $variant = !empty($item['option_label'])
            ? ' <span style="color:#e5c158;">(' . htmlspecialchars((string) $item['option_label'], ENT_QUOTES, 'UTF-8') . ')</span>'
            : '';
        $qty       = (int) ($item['qty'] ?? 1);
        $lineTotal = number_format((float) ($item['line_total'] ?? 0), 2);

        $rowsHtml .= "
            <tr>
                <td style='padding:12px; border-bottom:1px solid #2a3142; color:#f3f4f6;'>{$name}{$variant}</td>
                <td style='padding:12px; border-bottom:1px solid #2a3142; color:#d1d5db; text-align:center;'>{$qty}</td>
                <td style='padding:12px; border-bottom:1px solid #2a3142; color:#ffffff; text-align:right; font-weight:700;'>\${$lineTotal}</td>
            </tr>";
    }

    $htmlBody = "
    <div style='background:#0d1017; padding:32px 16px; font-family:Arial, sans-serif;'>
        <div style='max-width:600px; margin:0 auto; background:#141821; border:2px solid #e5c158; border-radius:12px; overflow:hidden;'>
            <div style='background:#1b2130; padding:24px; text-align:center; border-bottom:1px solid #2a3142;'>
                <h1 style='margin:0; color:#e5c158; font-size:24px; letter-spacing:1px;'>SCREEN ROOM SUPPLY CO.</h1>
                <p style='margin:6px 0 0; color:#9ca3af; font-size:14px;'>Official Order Confirmation &bull; {$orderNumber}</p>
            </div>
            <div style='padding:24px; color:#f3f4f6;'>
                <p style='font-size:16px; margin-top:0;'>Hi <strong>{$customerName}</strong>,</p>
                <p style='color:#d1d5db; line-height:1.5;'>Thank you for your order! Your screening room equipment is confirmed and queued for fulfillment.</p>

                <div style='background:#1b2130; border-radius:8px; padding:14px 16px; margin:16px 0; font-size:14px; color:#d1d5db;'>
                    <strong style='color:#e5c158;'>Shipping To:</strong><br>
                    {$customerName}<br>
                    {$shippingHtml}
                </div>

                <table style='width:100%; border-collapse:collapse; margin:20px 0; font-size:15px;'>
                    <thead>
                        <tr style='background:#1b2130; color:#e5c158; text-align:left;'>
                            <th style='padding:10px 12px;'>Item</th>
                            <th style='padding:10px 12px; text-align:center;'>Qty</th>
                            <th style='padding:10px 12px; text-align:right;'>Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>{$rowsHtml}</tbody>
                    <tfoot>
                        <tr>
                            <td colspan='2' style='padding:10px 12px 4px; text-align:right; color:#9ca3af;'>Subtotal:</td>
                            <td style='padding:10px 12px 4px; text-align:right; color:#f3f4f6;'>\${$subtotal}</td>
                        </tr>
                        <tr>
                            <td colspan='2' style='padding:4px 12px; text-align:right; color:#9ca3af;'>Sales Tax (6.625%):</td>
                            <td style='padding:4px 12px; text-align:right; color:#f3f4f6;'>\${$tax}</td>
                        </tr>
                        <tr>
                            <td colspan='2' style='padding:4px 12px 10px; text-align:right; color:#9ca3af;'>Shipping &amp; Installation:</td>
                            <td style='padding:4px 12px 10px; text-align:right; color:#4ade80; font-weight:700;'>FREE</td>
                        </tr>
                        <tr>
                            <td colspan='2' style='padding:12px; text-align:right; color:#e5c158; font-weight:700; font-size:17px; border-top:1px solid #2a3142;'>Final Total:</td>
                            <td style='padding:12px; text-align:right; color:#ffffff; font-weight:800; font-size:18px; border-top:1px solid #2a3142;'>\${$total}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>";

    $payload = json_encode([
        'sender' => [
            'name'  => 'Screen Room Supply Co.',
            'email' => $senderEmail,
        ],
        'to' => [
            [
                'email' => $customerMail,
                'name'  => $order['customer_name'] ?? $customerMail,
            ],
        ],
        'bcc' => [
            [
                'email' => $senderEmail,
                'name'  => 'Screen Room Supply Admin',
            ],
        ],
        'subject'     => "Order Confirmation {$orderNumber} — Screen Room Supply Co.",
        'htmlContent' => $htmlBody,
    ]);

    $ch = curl_init('https://api.brevo.com/v3/smtp/email');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_HTTPHEADER     => [
            'accept: application/json',
            'api-key: ' . $apiKey,
            'content-type: application/json',
        ],
        CURLOPT_POSTFIELDS     => $payload,
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($curlErr || $httpCode < 200 || $httpCode >= 300) {
        error_log("Brevo send failed (HTTP $httpCode): $curlErr $response");
        return false;
    }

    return true;
}