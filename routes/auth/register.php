<?php
require_once '../../config/db.php';
require_once '../../controllers/AuthController.php';

require_once __DIR__ . '/../../config/cors.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Collect all POST data into a single array
    $data = [
        'name' => $_POST['name'] ?? '',
        'phone' => $_POST['phone'] ?? '',
        'email' => $_POST['email'] ?? '',
        'password' => $_POST['password'] ?? '',
        'confirm_password' => $_POST['confirm_password'] ?? '',
        'agreed_terms' => $_POST['agreed_terms'] ?? 0,
    ];

    $auth = new AuthController($conn);
    // Pass the single data array to the controller method
    $result = $auth->sendRegistrationOTP($data);
    
    echo json_encode($result);
    exit;
} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
}
?>