<?php
header('Content-Type: application/json; charset=UTF-8');
$targetUrl = 'https://indiantribe.brandmindz.com/routes/auth/shop/test_phonepe_order.php';
$query = $_SERVER['QUERY_STRING'];
if ($query) {
    $targetUrl .= '?' . $query;
}
$response = @file_get_contents($targetUrl);
if ($response === false) {
    $error = error_get_last();
    echo json_encode([
        'success' => false,
        'step' => 'proxy_fetch',
        'message' => 'Unable to fetch test endpoint.',
        'debug_hint' => $error['message'] ?? 'unknown error'
    ]);
    exit;
}
// Pass through the response (already JSON)
echo $response;
?>
