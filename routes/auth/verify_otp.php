<?php
// ==================================================
// ERROR REPORTING (DEV ONLY)
// ==================================================
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ==================================================
// CORS HANDLING (centralized)
// ==================================================
require_once __DIR__ . '/../../config/cors.php';

// ALLOW ONLY POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Only POST method allowed"]);
    exit;
}

// DB CONNECTION
require_once "../../../config/db.php";
require_once "otp_helper.php";

if (!isset($conn)) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Database connection failed"]);
    exit;
}

// READ JSON INPUT
$raw = file_get_contents("php://input");
$data = json_decode($raw, true);

if (!$data) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Invalid JSON input"]);
    exit;
}

// VALIDATE INPUT
$email = trim($data['email'] ?? '');
$otp = trim($data['otp'] ?? '');

if (!$email || !$otp) {
    http_response_code(422);
    echo json_encode(["success" => false, "message" => "Email and OTP are required"]);
    exit;
}

// VERIFY OTP
if (verifyOtp($email, $otp)) {
    // Update user as verified
    // We update is_verified = 1. Assuming the column exists in `users` table as per standard schema.
    $stmt = $conn->prepare("UPDATE users SET is_verified = 1 WHERE email = ?");
    $stmt->bind_param("s", $email);
    
    if ($stmt->execute()) {
        echo json_encode(["success" => true, "message" => "Email verified successfully"]);
    } else {
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Failed to update user status"]);
    }
} else {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Invalid or expired OTP"]);
}
?>
