<?php
require_once '../../config/db.php';
require_once '../controllers/AuthController.php';

require_once __DIR__ . '/../../config/cors.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $_POST['email'] ?? null;

    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['status' => 'error', 'message' => 'Valid email is required']);
        exit;
    }

    $auth = new AuthController($conn);
    $result = $auth->sendForgotPasswordOTP($email);

    echo json_encode($result);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
}
?> 