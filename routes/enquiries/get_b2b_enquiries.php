<?php
date_default_timezone_set('Asia/Kolkata');

// CORS setup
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
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit; }

require_once '../../config/db.php';

try {
    $sql = "SELECT b.*, b.enq_id AS id, p.name AS product_name 
            FROM b2b_enq b 
            LEFT JOIN products p ON b.product_id = p.id 
            ORDER BY b.enq_id DESC";
    $result = $conn->query($sql);

    $enquiries = [];

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $enquiries[] = $row;
        }
    }

    echo json_encode([
        "success" => true,
        "data" => $enquiries
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Error querying database",
        "error" => $e->getMessage()
    ]);
}

$conn->close();
?>
