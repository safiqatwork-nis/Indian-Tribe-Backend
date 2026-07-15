<?php
// CORS Headers
date_default_timezone_set('Asia/Kolkata');


header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
header("Content-Type: application/json");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Include DB connection
require_once '../../config/db.php';

// Read raw POST data
$input = file_get_contents("php://input");
$data = json_decode($input, true);

// Validate JSON
if (!$data) {
    echo json_encode([
        "success" => false,
        "message" => "Invalid request format."
    ]);
    exit;
}

// Extract fields
$name    = $data['name'] ?? '';
$email   = $data['email'] ?? '';
$phone   = preg_replace('/\D/', '', $data['phone'] ?? '');
$message = $data['message'] ?? '';

// Basic validation
if (empty($name) || empty($email) || empty($phone) || empty($message)) {
    echo json_encode([
        "success" => false,
        "message" => "All fields are required."
    ]);
    exit;
}

if (!preg_match('/^[0-9]{10}$/', $phone)) {
    echo json_encode([
        "success" => false,
        "message" => "Phone number must be exactly 10 digits."
    ]);
    exit;
}

// Prepare insert query
$stmt = $conn->prepare("
    INSERT INTO enquiries (name, email, phone, message)
    VALUES (?, ?, ?, ?)
");

if (!$stmt) {
    echo json_encode([
        "success" => false,
        "message" => "Database preparation error."
    ]);
    exit;
}

$stmt->bind_param("ssss", $name, $email, $phone, $message);

if ($stmt->execute()) {
    echo json_encode([
        "success" => true,
        "message" => "Enquiry submitted successfully."
    ]);
} else {
    echo json_encode([
        "success" => false,
        "message" => "Database insertion failed."
    ]);
}

$stmt->close();
$conn->close();
?>
