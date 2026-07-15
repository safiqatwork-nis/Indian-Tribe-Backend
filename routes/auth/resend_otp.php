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

if (!$email) {
    http_response_code(422);
    echo json_encode(["success" => false, "message" => "Email is required"]);
    exit;
}

// GET USER INFO (Name mostly)
$stmt = $conn->prepare("SELECT name FROM users WHERE email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    http_response_code(404);
    echo json_encode(["success" => false, "message" => "User not found"]);
    exit;
}

$user = $result->fetch_assoc();
$name = $user['name'];

// RESEND OTP
if (sendOtp($email, $name)) {
    echo json_encode(["success" => true, "message" => "OTP sent successfully"]);
} else {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Failed to send OTP"]);
}
?>
