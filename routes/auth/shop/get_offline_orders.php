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
   INPUT PARAMS
========================= */
$page  = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = isset($_GET['limit']) ? max(1, intval($_GET['limit'])) : 10;

$offset = ($page - 1) * $limit;

/* =========================
   TOTAL COUNT
========================= */
$countQuery  = "SELECT COUNT(*) AS total FROM offline_orders";
$countResult = mysqli_query($conn, $countQuery);
$total       = mysqli_fetch_assoc($countResult)['total'];

/* =========================
   FETCH ORDERS
   (Join products if needed)
========================= */
$query = "
    SELECT 
        o.offline_order_id,
        o.product_id,
        p.name,
        o.customer_name,
        o.quantity,
        o.amount,
        o.payment_method,
        o.description,
        o.order_date
    FROM offline_orders o
    LEFT JOIN products p ON p.id = o.product_id
    ORDER BY o.offline_order_id DESC
    LIMIT $offset, $limit
";

$result = mysqli_query($conn, $query);

$orders = [];

while ($row = mysqli_fetch_assoc($result)) {
    $orders[] = $row;
}

/* =========================
   RESPONSE
========================= */
echo json_encode([
    "success" => true,
    "total"   => intval($total),
    "page"    => $page,
    "limit"   => $limit,
    "orders"  => $orders
]);

mysqli_close($conn);
