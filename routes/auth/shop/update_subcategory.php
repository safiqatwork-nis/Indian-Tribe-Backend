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

$id = $_POST['id'] ?? null;
$category_id = $_POST['category_id'] ?? null;
$name = $_POST['name'] ?? null;
$slug = $_POST['slug'] ?? null;

$response = ["success" => false];

if (!$id || !$category_id || !$name || !$slug) {
    $response["message"] = "Missing fields";
    echo json_encode($response);
    exit;
}

$sql = "UPDATE subcategories SET category_id=?, name=?, slug=? WHERE id=?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("issi", $category_id, $name, $slug, $id);

if ($stmt->execute()) {
    $response["success"] = true;
    $response["message"] = "Subcategory updated";
} else {
    $response["message"] = "Database error";
}

echo json_encode($response);
?>
