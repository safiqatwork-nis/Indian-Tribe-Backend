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

/* =====================================================
   METHOD CHECK
===================================================== */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode([
        "success" => false,
        "message" => "Invalid request method"
    ]);
    exit;
}

/* =====================================================
   DB CONNECTION
===================================================== */
require_once "../../../config/db.php";

if (!$conn) {
    echo json_encode([
        "success" => false,
        "message" => "Database connection failed"
    ]);
    exit;
}

/* =====================================================
   INPUTS
===================================================== */
$shop_id     = isset($_POST['shop_id']) ? intval($_POST['shop_id']) : null; // OPTIONAL
$category_id = isset($_POST['category_id']) ? intval($_POST['category_id']) : 0; // REQUIRED
$name        = trim($_POST['name'] ?? '');
$slug        = trim($_POST['slug'] ?? '');

/* =====================================================
   VALIDATION
===================================================== */
if ($category_id === 0 || $name === '' || $slug === '') {
    echo json_encode([
        "success" => false,
        "message" => "category_id, subcategory name and slug are required"
    ]);
    exit;
}

/* =====================================================
   INSERT SUBCATEGORY
===================================================== */

// Case 1: shop_id provided
if (!empty($shop_id)) {

    $stmt = $conn->prepare("
        INSERT INTO subcategories (shop_id, category_id, name, slug)
        VALUES (?, ?, ?, ?)
    ");
    $stmt->bind_param("iiss", $shop_id, $category_id, $name, $slug);

// Case 2: shop_id not provided
} else {

    $stmt = $conn->prepare("
        INSERT INTO subcategories (category_id, name, slug)
        VALUES (?, ?, ?)
    ");
    $stmt->bind_param("iss", $category_id, $name, $slug);
}

if ($stmt->execute()) {
    echo json_encode([
        "success" => true,
        "message" => "Subcategory added successfully",
        "subcategory_id" => $stmt->insert_id
    ]);
} else {
    echo json_encode([
        "success" => false,
        "message" => "Database error"
    ]);
}

$stmt->close();
$conn->close();
