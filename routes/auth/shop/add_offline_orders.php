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

require_once '../../../config/db.php';

/* =========================
   READ INPUT (JSON)
========================= */
$data = json_decode(file_get_contents("php://input"), true);

/* =========================
   VALIDATE REQUIRED FIELDS
========================= */
if (
    empty($data['product_id']) ||
    empty($data['customer_name']) ||
    empty($data['quantity']) ||
    empty($data['amount'])
) {
    echo json_encode([
        "success" => false,
        "message" => "Required fields missing"
    ]);
    exit;
}

/* =========================
   SANITIZE INPUTS
========================= */
$product_id     = intval($data['product_id']);
$customer_name  = mysqli_real_escape_string($conn, trim($data['customer_name']));
$quantity       = intval($data['quantity']);
$amount         = intval($data['amount']);

$payment_method = !empty($data['payment_method'])
    ? mysqli_real_escape_string($conn, trim($data['payment_method']))
    : null;

$description = !empty($data['description'])
    ? mysqli_real_escape_string($conn, trim($data['description']))
    : null;

/* =========================
   INSERT QUERY (WITH DATE CONDITION)
========================= */
$query = "
    INSERT INTO offline_orders
    (
        product_id,
        customer_name,
        quantity,
        amount,
        payment_method,
        description,
        order_date
    )
    VALUES
    (
        $product_id,
        '$customer_name',
        $quantity,
        $amount,
        " . ($payment_method ? "'$payment_method'" : "NULL") . ",
        " . ($description ? "'$description'" : "NULL") . ",
        NOW()
    )
";

$result = mysqli_query($conn, $query);

/* =========================
   RESPONSE
========================= */
if ($result) {
    echo json_encode([
        "success" => true,
        "message" => "Offline order inserted successfully",
        "offline_order_id" => mysqli_insert_id($conn)
    ]);
} else {
    echo json_encode([
        "success" => false,
        "message" => "Insert failed",
        "error"   => mysqli_error($conn)
    ]);
}

mysqli_close($conn);
