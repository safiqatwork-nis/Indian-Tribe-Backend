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

// Accept both JSON body and FormData
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';

if (strpos($contentType, 'application/json') !== false) {
    $data = json_decode(file_get_contents("php://input"), true);
    $order_id = $data['order_id'] ?? null;
} else {
    // FormData / URL-encoded
    $order_id = $_POST['order_id'] ?? null;
}

if (!$order_id) {
    echo json_encode(["success" => false, "message" => "Missing order_id"]);
    exit;
}

$order_id = intval($order_id);

$conn->begin_transaction();

try {
    // 1️⃣ Delete order items first (foreign key constraint)
    $delItems = $conn->prepare("DELETE FROM order_items WHERE order_id = ?");
    $delItems->bind_param("i", $order_id);
    $delItems->execute();

    // 2️⃣ Delete the order from orders table
    // Some IDs might be stored in 'id' or 'order_id' column, checking both for robustness
    $delOrder = $conn->prepare("DELETE FROM orders WHERE id = ? OR order_id = ?");
    $delOrder->bind_param("ii", $order_id, $order_id);
    $delOrder->execute();

    if ($delOrder->affected_rows > 0) {
        $conn->commit();
        echo json_encode([
            "success"  => true,
            "message"  => "Order #$order_id deleted successfully",
            "order_id" => $order_id
        ]);
    } else {
        throw new Exception("No order found with ID $order_id");
    }

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(["success" => false, "message" => $e->getMessage()]);
}

$conn->close();
?>
