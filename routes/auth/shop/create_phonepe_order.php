<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

require_once __DIR__ . '/../../../config/cors.php';
require_once __DIR__ . '/../../../config/db.php';

header('Content-Type: application/json');

// Step tracking variable
$currentStep = 'start';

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

// Sanitizer to redact secrets from messages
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

// Helper to sanitize outputs for errors
function sanitizeText($text) {
    return htmlspecialchars($text ?? '', ENT_QUOTES, 'UTF-8');
}

function errorResponse($msg, $code = 400, $step = null, $phonepe = []) {
    http_response_code($code);
    $response = ['success' => false, 'message' => $msg];
    if ($step !== null) {
        $response['step'] = $step;
    }
    echo json_encode($response);
    // Log the error safely
    $safeMsg = sanitize_message($msg, $phonepe);
    phonepe_log($step ?? 'unknown', $safeMsg, ['http_code' => $code]);
    exit;
}

// Load PhonePe config
$phonepe = [];
$phonepeConfigPath = __DIR__ . '/../../../config/phonepe.php';
if (!file_exists($phonepeConfigPath)) {
    errorResponse('PhonePe configuration not found.', 500, $currentStep, $phonepe);
}
$phonepe = include $phonepeConfigPath;
if (!is_array($phonepe)) {
    errorResponse('PhonePe configuration is invalid.', 500, $currentStep, []);
}

// Helper function to send error response
// Helper function to send error response (merged with enhanced version above)
// No separate simple errorResponse needed; use the enhanced one defined earlier.


// Get raw POST JSON
$currentStep = 'read_input';
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    errorResponse('Invalid JSON payload.', 400, $currentStep, $phonepe);
}

// Validate required fields
$currentStep = 'validate_input';
$required = ['user_id', 'firstName', 'lastName', 'email', 'phoneNumber', 'city', 'apartment', 'postal'];
foreach ($required as $field) {
    if (empty($input[$field])) {
        errorResponse("Field '$field' is required.", 400, $currentStep, $phonepe);
    }
}

$input['email'] = trim($input['email']);
$input['phoneNumber'] = preg_replace('/\D/', '', $input['phoneNumber']);
$input['postal'] = preg_replace('/\D/', '', $input['postal']);

if (!filter_var($input['email'], FILTER_VALIDATE_EMAIL)) {
    errorResponse('Please enter a valid email address.', 400, $currentStep, $phonepe);
}

if (!preg_match('/^[0-9]{10}$/', $input['phoneNumber'])) {
    errorResponse('Phone number must be exactly 10 digits.', 400, $currentStep, $phonepe);
}

if (!preg_match('/^[0-9]{6}$/', $input['postal'])) {
    errorResponse('Postal code must be exactly 6 digits.', 400, $currentStep, $phonepe);
}

$user_id = $input['user_id'];

$currentStep = 'check_user';
// Verify user exists
$userStmt = $conn->prepare('SELECT id FROM users WHERE id = ?');
$userStmt->bind_param('i', $user_id);
$userStmt->execute();
$userResult = $userStmt->get_result();
if ($userResult->num_rows === 0) {
    errorResponse('User not found.', 404, $currentStep, $phonepe);
}
$userStmt->close();

$buy_now_product_id = $input['buy_now_product_id'] ?? null;
$buy_now_price = $input['buy_now_price'] ?? null;
$paymentMethod = 'PhonePe';

if (!empty($buy_now_product_id)) {
    $currentStep = 'fetch_buy_now_product';
    $prodStmt = $conn->prepare('SELECT price, name FROM products WHERE id = ?');
    $prodStmt->bind_param('i', $buy_now_product_id);
    $prodStmt->execute();
    $prodResult = $prodStmt->get_result();
    if ($prodResult->num_rows === 0) {
        $prodStmt->close();
        errorResponse('Product not found for Buy Now.', 404, $currentStep, $phonepe);
    }
    $prodRow = $prodResult->fetch_assoc();
    $prodStmt->close();

    $price = !empty($buy_now_price) ? floatval($buy_now_price) : floatval($prodRow['price']);
    $totalAmount = $price; // quantity is 1 for Buy Now
    $orderItems = [[
        'product_id' => intval($buy_now_product_id),
        'quantity' => 1,
        'price' => $price
    ]];
    $paymentMethod = 'PhonePe_BuyNow';
} else {
    $currentStep = 'fetch_cart';
    // Fetch cart items for the user
    $cartStmt = $conn->prepare('SELECT c.product_id, c.quantity, p.price, p.name FROM cart c JOIN products p ON c.product_id = p.id WHERE c.user_id = ?');
    $cartStmt->bind_param('i', $user_id);
    $cartStmt->execute();
    $cartItems = $cartStmt->get_result();
    if ($cartItems->num_rows === 0) {
        errorResponse('Cart is empty.', 400, $currentStep, $phonepe);
    }

    $currentStep = 'calculate_total';
    $totalAmount = 0.0;
    $orderItems = [];
    while ($row = $cartItems->fetch_assoc()) {
        $lineTotal = $row['price'] * $row['quantity'];
        $totalAmount += $lineTotal;
        $orderItems[] = [
            'product_id' => $row['product_id'],
            'quantity'   => $row['quantity'],
            'price'      => $row['price']
        ];
    }
    $cartStmt->close();
}

// Build shipping address (JSON string for flexibility)
$shippingAddress = json_encode([
    'firstName'   => $input['firstName'],
    'lastName'    => $input['lastName'],
    'email'       => $input['email'],
    'phoneNumber' => $input['phoneNumber'],
    'region'      => $input['region'],
    'city'        => $input['city'],
    'apartment'   => $input['apartment'],
    'country'     => $input['country'],
    'postal'      => $input['postal'],
    'note'        => $input['note']
]);

// Begin transaction
$currentStep = 'start_transaction';
$conn->begin_transaction();
try {
    // Insert order
    $currentStep = 'insert_order';
    $orderStmt = $conn->prepare('INSERT INTO orders (user_id, total_amount, status, shipping_address, payment_method) VALUES (?, ?, ?, ?, ?)');
    $status = 'Pending';
    $orderStmt->bind_param('idsss', $user_id, $totalAmount, $status, $shippingAddress, $paymentMethod);
    $orderStmt->execute();
    $order_id = $orderStmt->insert_id;
    $orderStmt->close();

    // Insert order items
    $currentStep = 'insert_order_items';
    $itemStmt = $conn->prepare('INSERT INTO order_items (order_id, product_id, quantity, price) VALUES (?, ?, ?, ?)');
    foreach ($orderItems as $item) {
        $itemStmt->bind_param('iiid', $order_id, $item['product_id'], $item['quantity'], $item['price']);
        $itemStmt->execute();
    }
    $itemStmt->close();

    // Generate merchant order id
    $currentStep = 'insert_payment';
    $timestamp = time();
    $merchant_order_id = "TIT_ORDER_{$order_id}_{$timestamp}";

    // Insert payment record
    $paymentStmt = $conn->prepare('INSERT INTO payments (order_id, merchant_order_id, amount, payment_status) VALUES (?, ?, ?, ?)');
    $payment_status = 'PENDING';
    $paymentStmt->bind_param('isds', $order_id, $merchant_order_id, $totalAmount, $payment_status);
    $paymentStmt->execute();
    $paymentStmt->close();

    // Verify PhonePe V2 credentials and environment
    $currentStep = 'validate_phonepe_config';
    if (
        empty($phonepe['PHONEPE_CLIENT_ID']) ||
        empty($phonepe['PHONEPE_CLIENT_SECRET']) ||
        $phonepe['PHONEPE_CLIENT_SECRET'] === 'HIDDEN_CLIENT_SECRET' ||
        $phonepe['PHONEPE_CLIENT_SECRET'] === 'PASTE_CLIENT_SECRET_HERE' ||
        $phonepe['PHONEPE_CLIENT_SECRET'] === 'PASTE_TEST_CLIENT_SECRET_HERE' ||
        $phonepe['PHONEPE_CLIENT_SECRET'] === 'PASTE_LIVE_CLIENT_SECRET_HERE'
    ) {
        $conn->rollback();
        errorResponse('PhonePe V2 credentials are not configured.', 500, $currentStep, $phonepe);
    }
    // Environment and base URL consistency check
    if (
        ($phonepe['PHONEPE_ENV'] === 'sandbox' && strpos($phonepe['PHONEPE_AUTH_BASE_URL'], 'api-preprod.phonepe.com/apis/pg-sandbox') === false) ||
        ($phonepe['PHONEPE_ENV'] === 'production' && strpos($phonepe['PHONEPE_AUTH_BASE_URL'], 'api.phonepe.com') === false)
    ) {
        $conn->rollback();
        errorResponse('PhonePe environment and base URL mismatch', 500, $currentStep, $phonepe);
    }
    // Strict production URL checks
    if ($phonepe['PHONEPE_ENV'] === 'production') {
        if (strpos($phonepe['PHONEPE_AUTH_BASE_URL'], 'apis/identity-manager') === false) {
            $conn->rollback();
            errorResponse('Production Auth Base URL must be the identity-manager endpoint.', 500, $currentStep, $phonepe);
        }
        if (strpos($phonepe['PHONEPE_PG_BASE_URL'], 'apis/pg') === false) {
            $conn->rollback();
            errorResponse('Production PG Base URL must be the apis/pg endpoint.', 500, $currentStep, $phonepe);
        }
    }

$currentStep = "phonepe_auth_request";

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
    CURLOPT_TIMEOUT => 45,
    CURLOPT_SSL_VERIFYPEER => true,
]);

$authResponse = curl_exec($ch);
$authCurlError = curl_error($ch);
$authHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

curl_close($ch);

if ($authResponse === false || $authResponse === '') {
    throw new Exception(
        "PhonePe auth request failed. HTTP: " . $authHttpCode . ". cURL: " . sanitizeText($authCurlError)
    );
}

$authData = json_decode($authResponse, true);

if (!is_array($authData)) {
    throw new Exception(
        "PhonePe auth returned invalid JSON. HTTP: " . $authHttpCode . ". Response: " . sanitizeText($authResponse)
    );
}

if ($authHttpCode < 200 || $authHttpCode >= 300) {
    throw new Exception(
        "PhonePe auth HTTP " . $authHttpCode . ": " . sanitizeText($authResponse)
    );
}

if (empty($authData['access_token'])) {
    throw new Exception(
        "PhonePe auth token missing. HTTP: " . $authHttpCode . ". Response: " . sanitizeText($authResponse)
    );
}

$accessToken = $authData['access_token'];
    // Step 2: Initiate payment via PhonePe Standard Checkout V2
    $currentStep = 'phonepe_payment_request';
    $paymentPayload = [
        'merchantOrderId' => $merchant_order_id,
        'amount' => (int)($totalAmount * 100), // amount in paise
        'expireAfter' => 1200,
        'metaInfo' => [
            'udf1' => 'Order ID: ' . $order_id,
            'udf2' => 'User ID: ' . $user_id,
            'udf3' => $input['email'],
            'udf4' => $input['phoneNumber'],
            'udf5' => 'The Indian Tribe'
        ],
        'paymentFlow' => [
            'type' => 'PG_CHECKOUT',
            'message' => 'Payment for The Indian Tribe order #' . $order_id,
            'merchantUrls' => [
                'redirectUrl' => $phonepe['PHONEPE_REDIRECT_URL'] . '?order_id=' . urlencode($order_id) . '&merchant_order_id=' . urlencode($merchant_order_id)
            ]
        ]
    ];
    $paymentJson = json_encode($paymentPayload);

    // Set step before making request
    $currentStep = 'curl_called';
    $ch = curl_init($phonepe['PHONEPE_PG_BASE_URL'] . '/checkout/v2/pay');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $paymentJson,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json',
            "Authorization: O-Bearer $accessToken"
        ]
    ]);
    $payResponse = curl_exec($ch);
    $payCurlErr = curl_error($ch);
    $payHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $paymentRawResponse = $payResponse ?? '';
    $paymentHttpCode = intval($payHttpCode ?? 0);

    if ($payCurlErr) {
        throw new Exception("PhonePe payment request failed: " . sanitize_message($payCurlErr, $phonepe));
    }

    if ($paymentHttpCode < 200 || $paymentHttpCode >= 300) {
        throw new Exception(
            "PhonePe payment HTTP " . $paymentHttpCode . ": " . sanitize_message($paymentRawResponse, $phonepe)
        );
    }

    $paymentData = json_decode($paymentRawResponse, true);

    if (!is_array($paymentData)) {
        throw new Exception(
            "Invalid PhonePe payment JSON response: " . sanitize_message($paymentRawResponse, $phonepe)
        );
    }

    $redirectUrl = $paymentData['redirectUrl']
        ?? $paymentData['instrumentResponse']['redirectInfo']['url']
        ?? $paymentData['instrumentResponse']['url']
        ?? $paymentData['data']['instrumentResponse']['redirectInfo']['url']
        ?? $paymentData['data']['instrumentResponse']['url']
        ?? null;

    if (empty($redirectUrl)) {
        throw new Exception(
            "Payment URL missing from PhonePe response: " . sanitize_message($paymentRawResponse, $phonepe)
        );
    }

    $phonepeOrderId = $paymentData['orderId'] ?? null;
    $providerResponse = json_encode($paymentData, JSON_UNESCAPED_SLASHES);

    $currentStep = "update_payment_response";

    $updatePaymentStmt = $conn->prepare("
        UPDATE payments
        SET 
            phonepe_transaction_id = ?,
            payment_status = 'PENDING',
            provider_response = ?
        WHERE merchant_order_id = ?
    ");

    if (!$updatePaymentStmt) {
        throw new Exception("Payment update prepare failed: " . $conn->error);
    }

    $updatePaymentStmt->bind_param(
        "sss",
        $phonepeOrderId,
        $providerResponse,
        $merchant_order_id
    );

    if (!$updatePaymentStmt->execute()) {
        throw new Exception("Payment update failed: " . $updatePaymentStmt->error);
    }

    $updatePaymentStmt->close();

    $currentStep = "commit_transaction";
    $conn->commit();

    echo json_encode([
        "success" => true,
        "order_id" => $order_id,
        "merchant_order_id" => $merchant_order_id,
        "phonepe_order_id" => $phonepeOrderId,
        "payment_status" => "PENDING",
        "payment_url" => $redirectUrl
    ]);
} catch (Exception $e) {
    $conn->rollback();
    $msg = sanitize_message($e->getMessage(), $phonepe);
    errorResponse($msg, 500, $currentStep, $phonepe);
}
?>
