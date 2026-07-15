        //Changes made on (July 8, 2026 for Confirm Order Mail Sent to Customer Issue)
<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

require_once __DIR__ . '/../../../config/cors.php';
require_once __DIR__ . '/../../../config/db.php';

header('Content-Type: application/json');

function callback_log($message, $extra = []) {
    $logDir = __DIR__ . '/../../../logs';

    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }

    $logEntry = [
        'timestamp' => date('c'),
        'message' => $message,
        'extra' => $extra
    ];

    @file_put_contents($logDir . '/phonepe_callback.log', json_encode($logEntry) . PHP_EOL, FILE_APPEND);
}

$rawBody = file_get_contents('php://input');
$headers = getallheaders();

callback_log('PhonePe callback received', [
    'headers' => $headers,
    'body' => $rawBody
]);

echo json_encode([
    'success' => true,
    'message' => 'Callback received'
]);