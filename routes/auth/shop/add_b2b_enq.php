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
date_default_timezone_set('Asia/Kolkata');

require_once '../../../config/db.php';

/* ===============================
   INPUTS
================================ */
$user_id            = intval($_POST['user_id'] ?? 0);
$company_name       = trim($_POST['company_name'] ?? '');
$contact_name       = trim($_POST['contact_person'] ?? '');
$email              = trim($_POST['email'] ?? '');
$phone              = preg_replace('/\D/', '', trim($_POST['phone'] ?? ''));
$product_id         = intval($_POST['product_id'] ?? 0);
$quantity            = trim($_POST['quantity'] ?? '');
$gst_no              = trim($_POST['gst'] ?? '');
$delivery_location   = trim($_POST['location'] ?? '');
$notes               = trim($_POST['requirements'] ?? '');
$preferred_contact   = trim($_POST['contact_method'] ?? 'Email');

/* ===============================
   VALIDATION
================================ */
if (
    $user_id <= 0 ||
    $company_name === '' ||
    $contact_name === '' ||
    $email === '' ||
    $phone === '' ||
    $product_id === 0 ||
    $delivery_location === ''
) {
    echo json_encode([
        "success" => false,
        "message" => "Required fields missing"
    ]);
    exit;
}

if (!preg_match('/^[0-9]{10}$/', $phone)) {
    echo json_encode([
        "success" => false,
        "message" => "Phone number must be exactly 10 digits"
    ]);
    exit;
}

/* ===============================
   INSERT
================================ */
$stmt = $conn->prepare("
    INSERT INTO b2b_enq
    (
        user_id,
        company_name,
        contact_name,
        email,
        phone,
        product_id,
        quantity,
        gst_no,
        delivery_location,
        notes,
        preferred_contact
    )
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");

$stmt->bind_param(
    "issssisssss",
    $user_id,
    $company_name,
    $contact_name,
    $email,
    $phone,
    $product_id,
    $quantity,
    $gst_no,
    $delivery_location,
    $notes,
    $preferred_contact
);

if (!$stmt->execute()) {
    echo json_encode([
        "success" => false,
        "message" => "Insert failed",
        "error" => $stmt->error
    ]);
    exit;
}

echo json_encode([
    "success" => true,
    "message" => "B2B enquiry submitted successfully"
]);

$stmt->close();
$conn->close();
