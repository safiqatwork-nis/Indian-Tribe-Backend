<?php
header('Content-Type: application/json; charset=UTF-8');
$logFile = __DIR__ . '/phonepe_debug.log';
function logStep($step, $message = '') {
    $entry = [
        'timestamp' => date('c'),
        'step' => $step,
        'message' => $message,
    ];
    file_put_contents($GLOBALS['logFile'], json_encode($entry) . PHP_EOL, FILE_APPEND);
}
try {
    // Get user_id from query string
    $user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : null;
    if (!$user_id) {
        echo json_encode(['success' => false, 'step' => 'user_id_missing', 'message' => 'Missing user_id']);
        exit;
    }
    // Verify required config files exist
    $configPaths = [
        __DIR__ . '/../../../config/db.php',
        __DIR__ . '/../../../config/phonepe.php',
        __DIR__ . '/../../../config/cors.php',
    ];
    foreach ($configPaths as $path) {
        if (!file_exists($path)) {
            echo json_encode(['success' => false, 'step' => 'config_missing', 'message' => "Missing config: $path"]);
            exit;
        }
    }
    // Build payload for the real API
    $payload = [
        'user_id' => $user_id,
        'firstName' => 'Test',
        'lastName' => 'Customer',
        'email' => 'testcustomer@example.com',
        'phoneNumber' => '9876543210',
        'region' => 'Tamil Nadu',
        'city' => 'Tirunelveli',
        'apartment' => 'Test Address',
        'country' => 'India',
        'postal' => '627011',
        'note' => 'PhonePe test order',
    ];
    $apiUrl = 'https://indiantribe.brandmindz.com/routes/auth/shop/create_phonepe_order.php';
    $payloadJson = json_encode($payload);
    // Send request to create_phonepe_order.php
    if (function_exists('curl_version')) {
        $ch = curl_init($apiUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payloadJson,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Content-Length: ' . strlen($payloadJson)
            ]
        ]);
        $response = curl_exec($ch);
        if (curl_errno($ch)) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new Exception('cURL error: ' . $error);
        }
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        logStep('curl_called', "HTTP $httpCode");
    } else {
        $options = [
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\nContent-Length: " . strlen($payloadJson) . "\r\n",
                'content' => $payloadJson,
                'timeout' => 30,
            ]
        ];
        $context = stream_context_create($options);
        $response = @file_get_contents($apiUrl, false, $context);
        if ($response === false) {
            throw new Exception('file_get_contents failed to reach API endpoint');
        }
        logStep('file_get_contents_called');
    }
    if ($response === false || $response === null || $response === '') {
        throw new Exception('Empty response from create_phonepe_order');
    }
    logStep('response_received');
    echo $response;
    exit;
} catch (Exception $e) {
    logStep('exception', $e->getMessage());
    echo json_encode(['success' => false, 'step' => 'exception', 'message' => $e->getMessage()]);
    exit;
}
?>
