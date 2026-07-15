<?php
header('Content-Type: application/json; charset=UTF-8');
// Include DB config
require __DIR__.'/../../../config/db.php';
if (isset($conn) && $conn->connect_error) {
    // Connection failed (handled in db.php with response, but ensure safe JSON)
    echo json_encode([
        'success' => false,
        'step' => 'db_connection',
        'message' => 'safe error'
    ]);
    exit;
}
// If we reach here, connection is ok
echo json_encode([
    'success' => true,
    'message' => 'Database connected'
]);
?>
