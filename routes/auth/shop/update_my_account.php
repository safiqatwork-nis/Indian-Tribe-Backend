<?php
error_reporting(0);
ini_set('display_errors', 0);

/* CORS */
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed_origins = [
    'http://127.0.0.1:5500', 'http://localhost:5500',
    'http://127.0.0.1:5501', 'http://localhost:5501',
    'http://127.0.0.1:5503', 'http://localhost:5503',
    'http://localhost:3000', 'http://localhost:5173', 'http://127.0.0.1:5173',
    'https://indiantribedemo.brandmindz.com',
    'https://indiantribe.brandmindz.com', 'https://www.indiantribe.brandmindz.com',
    'https://indiantribe.brandmindz.in', 'https://www.indiantribe.brandmindz.in',
];
if ($origin && in_array($origin, $allowed_origins)) {
    header("Access-Control-Allow-Origin: $origin");
    header("Access-Control-Allow-Credentials: true");
} else {
    header("Access-Control-Allow-Origin: *");
}
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
header("Access-Control-Max-Age: 86400");
header("Content-Type: application/json; charset=UTF-8");
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

require_once "../../../config/db.php";

/* ================= READ JSON ================= */
$data = json_decode(file_get_contents("php://input"), true);

if (!isset($data['user_id']) || !is_numeric($data['user_id'])) {
    echo json_encode([
        "success" => false,
        "message" => "Unauthorized"
    ]);
    exit;
}

$userId = (int) $data['user_id'];

/* ================= SANITIZE INPUT ================= */
$name   = trim($data['name'] ?? '');
$email  = trim($data['email'] ?? '');
$phone  = trim($data['phone'] ?? '');

$address1 = trim($data['address_line1'] ?? '');
$address2 = trim($data['address_line2'] ?? '');
$city     = trim($data['city'] ?? '');
$state    = trim($data['state'] ?? '');
$pincode  = trim($data['pincode'] ?? '');

/* ================= BASIC VALIDATION ================= */
if ($name === '' || $email === '' || $phone === '') {
    echo json_encode([
        "success" => false,
        "message" => "Name, email and phone are required"
    ]);
    exit;
}

/* ================= UPDATE USERS TABLE ================= */
$sql = "
    UPDATE users SET
        name = ?,
        email = ?,
        phone = ?,
        address_line1 = ?,
        address_line2 = ?,
        city = ?,
        state = ?,
        pincode = ?
    WHERE id = ?
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    echo json_encode([
        "success" => false,
        "message" => "Prepare failed",
        "error" => $conn->error
    ]);
    exit;
}

$stmt->bind_param(
    "ssssssssi",
    $name,
    $email,
    $phone,
    $address1,
    $address2,
    $city,
    $state,
    $pincode,
    $userId
);

$stmt->execute();

if ($stmt->affected_rows >= 0) {
    echo json_encode([
        "success" => true,
        "message" => "Account updated successfully"
    ]);
} else {
    echo json_encode([
        "success" => false,
        "message" => "Update failed"
    ]);
}
