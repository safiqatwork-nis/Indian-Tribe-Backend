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

/* ===============================
   LOAD DB (AFTER CORS)
================================ */
require_once '../../../config/db.php';

/* ===============================
   ALLOW ONLY POST
================================ */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode([
        "success" => false,
        "message" => "Invalid request method"
    ]);
    exit;
}

/* ===============================
   INPUTS
================================ */
$title       = trim($_POST['title'] ?? '');
$description = trim($_POST['description'] ?? '');
$published   = isset($_POST['published']) ? intval($_POST['published']) : 0;
$created_at  = $_POST['created_at'] ?? date('Y-m-d');

/* ===============================
   VALIDATION
================================ */
if ($title === '') {
    echo json_encode([
        "success" => false,
        "message" => "Offer title is required"
    ]);
    exit;
}

/* ===============================
   INSERT OFFER
================================ */
$stmt = $conn->prepare("
    INSERT INTO offers
    (title, description, published, created_at)
    VALUES (?, ?, ?, ?)
");

$stmt->bind_param(
    "ssis",
    $title,
    $description,
    $published,
    $created_at
);

if (!$stmt->execute()) {
    echo json_encode([
        "success" => false,
        "message" => $stmt->error
    ]);
    exit;
}

$offer_id = $stmt->insert_id;
$stmt->close();

/* ===============================
   FINAL RESPONSE
================================ */
echo json_encode([
    "success"  => true,
    "message"  => "Offer added successfully",
    "offer_id" => $offer_id
]);

$conn->close();
