<?php
require_once '../../config/db.php';
require_once '../../controllers/AuthController.php';

require_once __DIR__ . '/../../config/cors.php';

session_start();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';

    if (!$email || !$password) {
        echo json_encode(['status' => 'error', 'message' => 'Email and password are required']);
        exit;
    }

    $auth = new AuthController($conn);
    $result = $auth->login($email, $password);

    if ($result['status'] === 'success') {
        $_SESSION['user_id'] = $result['user_id'];
        $_SESSION['email'] = $email;
    }

    echo json_encode($result);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
}
?>
