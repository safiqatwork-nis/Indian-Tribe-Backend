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

include "../../../config/database.php";  // change path based on your structure

// Check required values
if (!isset($_POST["segments"]) || !isset($_POST["product_id"])) {
    echo json_encode([
        "status" => false,
        "message" => "Missing required fields (segments or product_id)"
    ]);
    exit;
}

$product_id = intval($_POST["product_id"]);
$segments = json_decode($_POST["segments"], true);

if (!is_array($segments)) {
    echo json_encode([
        "status" => false,
        "message" => "Invalid segments format"
    ]);
    exit;
}

// Insert Query
$query = $conn->prepare("INSERT INTO taste_segment (title, description, product_id) VALUES (?, ?, ?)");

foreach ($segments as $seg) {
    $title = trim($seg["title"] ?? "");
    $description = trim($seg["description"] ?? "");

    // Skip empty rows
    if ($title === "" && $description === "") continue;

    $query->bind_param("ssi", $title, $description, $product_id);
    $query->execute();
}

echo json_encode([
    "status" => true,
    "message" => "Taste segments saved successfully"
]);
