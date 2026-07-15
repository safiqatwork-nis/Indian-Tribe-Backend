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
} else {
    $data = $_POST;
}

$order_id = $data['order_id'] ?? null;
$address1 = $data['address1'] ?? null;
$address2 = $data['address2'] ?? null;
$status   = $data['status']   ?? null;

if (!$order_id) {
    echo json_encode(["success" => false, "message" => "Missing order_id"]);
    exit;
}

// Check what fields to update
$updateFields = [];
$types = "";
$params = [];

if ($address1 !== null) {
    $updateFields[] = "address1 = ?";
    $types .= "s";
    $params[] = $address1;
}

if ($address2 !== null) {
    $updateFields[] = "address2 = ?";
    $types .= "s";
    $params[] = $address2;
}

if ($status !== null) {
    $updateFields[] = "status = ?";
    $types .= "s";
    $params[] = $status;
}

if (empty($updateFields)) {
    echo json_encode(["success" => false, "message" => "No fields provided to update (address1, address2, status)"]);
    exit;
}

// Construct the SQL
$sql = "UPDATE orders SET " . implode(", ", $updateFields) . " WHERE id = ?";
$types .= "i";
$params[] = intval($order_id);

$stmt = $conn->prepare($sql);
if (!$stmt) {
    echo json_encode(["success" => false, "message" => "DB prepare failed: " . $conn->error]);
    exit;
}

$stmt->bind_param($types, ...$params);

if ($stmt->execute()) {
    if ($stmt->affected_rows > 0) {
        echo json_encode([
            "success" => true, 
            "message" => "Order updated successfully",
            "order_id" => $order_id
        ]);
    } else {
        // Check if the order exists to distinguish between "not found" and "no changes"
        $checkStmt = $conn->prepare("SELECT id FROM orders WHERE id = ?");
        $checkOrderid = intval($order_id);
        $checkStmt->bind_param("i", $checkOrderid);
        $checkStmt->execute();
        $checkRes = $checkStmt->get_result();
        
        if ($checkRes->num_rows > 0) {
            echo json_encode([
                "success" => true, 
                "message" => "Order found, but no changes were made (data is identical)",
                "order_id" => $order_id
            ]);
        } else {
            echo json_encode([
                "success" => false, 
                "message" => "Order not found"
            ]);
        }
        $checkStmt->close();
    }
} else {
    echo json_encode(["success" => false, "message" => "Update failed: " . $stmt->error]);
}

$stmt->close();
$conn->close();
?>
