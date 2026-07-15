<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

require_once __DIR__ . '/../../../config/cors.php';
require_once __DIR__ . '/../../../config/db.php';
//Changes made on (July 8, 2026 for Confirm Order Mail Sent to Customer Issue)
require_once __DIR__ . '/../../../config/mail.php';

header('Content-Type: application/json');

// Simple safe logger
function phonepe_log($step, $message, $extra = []) {
    $logEntry = [
        'timestamp' => date('c'),
        'step' => $step,
        'message' => $message
    ];
    if (!empty($extra)) {
        $logEntry = array_merge($logEntry, $extra);
    }
    $logLine = json_encode($logEntry) . PHP_EOL;
    @file_put_contents(__DIR__ . '/../../../logs/phonepe_debug.log', $logLine, FILE_APPEND);
}

// Sanitizer to redact secrets
function sanitize_message($msg, $phonepe) {
    $secrets = [];
    if (isset($phonepe['PHONEPE_CLIENT_SECRET'])) {
        $secrets[] = $phonepe['PHONEPE_CLIENT_SECRET'];
    }
    if (isset($phonepe['PHONEPE_CLIENT_ID'])) {
        $secrets[] = $phonepe['PHONEPE_CLIENT_ID'];
    }
    foreach ($secrets as $secret) {
        if (!empty($secret)) {
            $msg = str_replace($secret, '[REDACTED]', $msg);
        }
    }
    return $msg;
}

function errorResponse($msg, $code = 400, $step = null, $phonepe = []) {
    http_response_code($code);
    $response = ['success' => false, 'message' => $msg];
    if ($step !== null) {
        $response['step'] = $step;
    }
    echo json_encode($response);
    $safeMsg = sanitize_message($msg, $phonepe);
    phonepe_log($step ?? 'unknown', $safeMsg, ['http_code' => $code]);
    exit;
}

$phonepeConfigPath = __DIR__ . '/../../../config/phonepe.php';
if (!file_exists($phonepeConfigPath)) {
    errorResponse('PhonePe configuration not found.', 500, 'start');
}
$phonepe = include $phonepeConfigPath;

$order_id = $_REQUEST['order_id'] ?? null;
$merchant_order_id = $_REQUEST['merchant_order_id'] ?? null;

if (empty($order_id) || empty($merchant_order_id)) {
    errorResponse('order_id and merchant_order_id are required.', 400, 'validate_params', $phonepe);
}


// 1. Verify order exists
//Changes made on (July 8, 2026 for Confirm Order Mail Sent to Customer Issue)
$orderStmt = $conn->prepare('
    SELECT o.id, o.user_id, o.status, o.payment_method, o.total_amount, o.shipping_address,
           o.confirmation_email_sent,
           u.name AS customer_name, u.email AS customer_email
    FROM orders o
    JOIN users u ON o.user_id = u.id
    WHERE o.id = ?
');


$orderStmt->bind_param('i', $order_id);
$orderStmt->execute();
$orderResult = $orderStmt->get_result();
if ($orderResult->num_rows === 0) {
    $orderStmt->close();
    errorResponse('Order not found.', 404, 'verify_order', $phonepe);
}
$orderRow = $orderResult->fetch_assoc();
$orderStmt->close();
$user_id = $orderRow['user_id'];
$payment_method = $orderRow['payment_method'] ?? '';

//Changes made on (July 8, 2026 for Confirm Order Mail Sent to Customer Issue)
$customerEmail = $orderRow['customer_email'] ?? '';
$customerName = $orderRow['customer_name'] ?? 'Customer';
$totalAmount = $orderRow['total_amount'] ?? '0.00';

// 2. Verify payment row exists
$paymentStmt = $conn->prepare('SELECT id FROM payments WHERE merchant_order_id = ? AND order_id = ?');
$paymentStmt->bind_param('si', $merchant_order_id, $order_id);
$paymentStmt->execute();
$paymentResult = $paymentStmt->get_result();
if ($paymentResult->num_rows === 0) {
    $paymentStmt->close();
    errorResponse('Payment record not found.', 404, 'verify_payment', $phonepe);
}
$paymentStmt->close();

$currentStep = 'phonepe_auth';

//Changes made on (July 8, 2026 for Confirm Order Mail Sent to Customer Issue)
function sendOrderConfirmationEmail($toEmail, $toName, $orderId, $totalAmount) {
    if (empty($toEmail)) {
        return false;
    }

    try {
        $mail = createMailer();
        $mail->addAddress($toEmail, $toName);
        $mail->Subject = "Order Confirmation - The Indian Tribe #" . $orderId;
        $mail->Body = "
            <h2>Thank you for your order!</h2>
            <p>Hi " . htmlspecialchars($toName) . ",</p>
            <p>Your payment was successful and your order has been confirmed.</p>
            <p><strong>Order ID:</strong> #" . htmlspecialchars($orderId) . "</p>
            <p><strong>Total Amount:</strong> Rs. " . htmlspecialchars($totalAmount) . "</p>
            <p>We will update you once your order is processed.</p>
            <br>
            <p>Regards,<br>The Indian Tribe</p>
        ";
        $mail->AltBody = "Your order #" . $orderId . " has been confirmed. Total Amount: Rs. " . $totalAmount;

        return $mail->send();
    } catch (Exception $e) {
        error_log("Order confirmation email failed for order {$orderId}: " . $e->getMessage());
        return false;
    }
}

// 3. Obtain OAuth access token from PhonePe
try {
    $authUrl = rtrim($phonepe['PHONEPE_AUTH_BASE_URL'], '/') . '/v1/oauth/token';
    $authPayload = [
        'client_id' => trim($phonepe['PHONEPE_CLIENT_ID']),
        'client_version' => trim((string)$phonepe['PHONEPE_CLIENT_VERSION']),
        'client_secret' => trim($phonepe['PHONEPE_CLIENT_SECRET']),
        'grant_type' => 'client_credentials'
    ];
    $authBody = http_build_query($authPayload, '', '&', PHP_QUERY_RFC3986);
    $authHeaders = [
        'Content-Type: application/x-www-form-urlencoded',
        'Accept: application/json'
    ];
    
    $ch = curl_init($authUrl);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $authBody,
        CURLOPT_HTTPHEADER => $authHeaders,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    
    $authResponse = curl_exec($ch);
    $authCurlError = curl_error($ch);
    $authHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($authResponse === false || $authResponse === '') {
        throw new Exception("PhonePe auth request failed: " . $authCurlError);
    }
    
    $authData = json_decode($authResponse, true);
    $accessToken = $authData['access_token'] ?? null;
    
    if (empty($accessToken)) {
        throw new Exception("Access token missing from PhonePe response.");
    }
    
    // 4. Query Order Status API
    $currentStep = 'phonepe_status_request';
    $statusUrl = rtrim($phonepe['PHONEPE_PG_BASE_URL'], '/') . '/checkout/v2/order/' . urlencode($merchant_order_id) . '/status?details=false&errorContext=true';
    
    $ch = curl_init($statusUrl);
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json',
            "Authorization: O-Bearer $accessToken"
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    
    $statusResponse = curl_exec($ch);
    $statusCurlError = curl_error($ch);
    $statusHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($statusResponse === false || $statusResponse === '') {
        throw new Exception("PhonePe status request failed: " . $statusCurlError);
    }
    
    $statusData = json_decode($statusResponse, true);
    if (!is_array($statusData)) {
        throw new Exception("PhonePe status API returned invalid JSON.");
    }
    
    $state = $statusData['state'] ?? 'PENDING';
    $phonepeTxnId = $statusData['paymentDetails']['transactionId'] ?? null;
    $providerResponse = json_encode($statusData, JSON_UNESCAPED_SLASHES);
    
    $conn->begin_transaction();
    
    if ($state === 'COMPLETED') {
        // Confirm Order and Complete Payment record
        $orderStatus = 'Confirmed';
        $paymentStatus = 'COMPLETED';
        
        $uOrder = $conn->prepare('UPDATE orders SET status = ? WHERE id = ?');
        $uOrder->bind_param('si', $orderStatus, $order_id);
        $uOrder->execute();
        $uOrder->close();
        
        $uPay = $conn->prepare('UPDATE payments SET payment_status = ?, phonepe_transaction_id = ?, provider_response = ? WHERE merchant_order_id = ?');
        $uPay->bind_param('ssss', $paymentStatus, $phonepeTxnId, $providerResponse, $merchant_order_id);
        $uPay->execute();
        $uPay->close();
        
        // Clear user's cart if not a Buy Now order
        if (strpos($payment_method, 'BuyNow') === false) {
            $clearCart = $conn->prepare('DELETE FROM cart WHERE user_id = ?');
            $clearCart->bind_param('i', $user_id);
            $clearCart->execute();
            $clearCart->close();
        }

        // Reduce stock for each item in the order
        $orderItemsStmt = $conn->prepare('SELECT product_id, quantity FROM order_items WHERE order_id = ?');
        $orderItemsStmt->bind_param('i', $order_id);
        $orderItemsStmt->execute();
        $orderItemsResult = $orderItemsStmt->get_result();
        $stockStmt = $conn->prepare('UPDATE products SET stock = GREATEST(0, stock - ?) WHERE id = ?');
        while ($oi = $orderItemsResult->fetch_assoc()) {
            $stockStmt->bind_param('ii', $oi['quantity'], $oi['product_id']);
            $stockStmt->execute();
        }
        $stockStmt->close();
        $orderItemsStmt->close();
        
        //Changes made on (July 8, 2026 for Confirm Order Mail Sent to Customer Issue)
        $conn->commit();
        if ((int)($orderRow['confirmation_email_sent'] ?? 0) === 0) {
            if (sendOrderConfirmationEmail($customerEmail, $customerName, $order_id, $totalAmount)) {
                $emailStmt = $conn->prepare('UPDATE orders SET confirmation_email_sent = 1 WHERE id = ?');
                $emailStmt->bind_param('i', $order_id);
                $emailStmt->execute();
                $emailStmt->close();
    }
}
        
        echo json_encode([
            'success' => true,
            'payment_status' => 'COMPLETED',
            'order_status' => 'Confirmed',
            'message' => 'Payment successful'
        ]);
        
    } elseif ($state === 'FAILED') {
        $orderStatus = 'Failed';
        $paymentStatus = 'FAILED';
        
        $uOrder = $conn->prepare('UPDATE orders SET status = ? WHERE id = ?');
        $uOrder->bind_param('si', $orderStatus, $order_id);
        $uOrder->execute();
        $uOrder->close();
        
        $uPay = $conn->prepare('UPDATE payments SET payment_status = ?, phonepe_transaction_id = ?, provider_response = ? WHERE merchant_order_id = ?');
        $uPay->bind_param('ssss', $paymentStatus, $phonepeTxnId, $providerResponse, $merchant_order_id);
        $uPay->execute();
        $uPay->close();
        
        $conn->commit();
        
        echo json_encode([
            'success' => false,
            'payment_status' => 'FAILED',
            'order_status' => 'Failed',
            'message' => 'Payment failed'
        ]);
        
    } else {
        // PENDING state
        $orderStatus = 'Pending';
        $paymentStatus = 'PENDING';
        
        $uPay = $conn->prepare('UPDATE payments SET provider_response = ? WHERE merchant_order_id = ?');
        $uPay->bind_param('ss', $providerResponse, $merchant_order_id);
        $uPay->execute();
        $uPay->close();
        
        $conn->commit();
        
        echo json_encode([
            'success' => false,
            'payment_status' => 'PENDING',
            'order_status' => 'Pending',
            'message' => 'Payment is still processing'
        ]);
    }
    
} catch (Exception $e) {
    if (isset($conn) && $conn->ping()) {
        $conn->rollback();
    }
    $msg = sanitize_message($e->getMessage(), $phonepe);
    errorResponse($msg, 500, $currentStep, $phonepe);
}
