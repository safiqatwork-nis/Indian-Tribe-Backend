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
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    echo json_encode([
        "success" => false,
        "message" => "Invalid request method"
    ]);
    exit;
}

/* =====================================================
   DB CONNECTION
===================================================== */
require_once '../../../config/db.php';

if (!$conn) {
    echo json_encode([
        "success" => false,
        "message" => "Database connection failed"
    ]);
    exit;
}

/* =====================================================
   FETCH ALL ORDERS (NO shop_id, NO user_id)
===================================================== */
$order_stmt = $conn->prepare("
    SELECT 
        o.id AS order_id,
        o.total_amount,
        o.status,
        o.created_at,
        o.address1,
        o.address2,
        o.city,
        o.state,
        o.phone,
        o.pincode,
        o.landmark,
        o.shipping_address,
        u.name AS customer_name,
        u.email AS customer_email,
        u.phone AS user_phone
    FROM orders o
    LEFT JOIN users u ON o.user_id = u.id
    ORDER BY o.created_at DESC
");

if (!$order_stmt || !$order_stmt->execute()) {
    echo json_encode([
        "success" => false,
        "message" => "Failed to fetch orders"
    ]);
    exit;
}

$order_result = $order_stmt->get_result();

/* =====================================================
   PROCESS ORDERS
===================================================== */
$orders = [];

while ($order = $order_result->fetch_assoc()) {

    $order_id = $order['order_id'];
    $shipping = json_decode($order['shipping_address'] ?? '', true);
    if (!is_array($shipping)) {
        $shipping = [];
    }

    $shippingName = trim(($shipping['firstName'] ?? '') . ' ' . ($shipping['lastName'] ?? ''));
    $shippingAddressLine = trim($shipping['apartment'] ?? '');
    $shippingCityLine = trim(implode(', ', array_filter([
        $shipping['city'] ?? '',
        $shipping['country'] ?? '',
        $shipping['postal'] ?? ''
    ])));

    $order['customer_name'] = $shippingName ?: ($order['customer_name'] ?? 'N/A');
    $order['customer_email'] = $shipping['email'] ?? ($order['customer_email'] ?? 'N/A');
    $order['customer_phone'] = $shipping['phoneNumber'] ?? ($order['phone'] ?: ($order['user_phone'] ?? 'N/A'));
    $order['address1'] = trim($order['address1'] ?? '') ?: $shippingAddressLine;
    $order['address2'] = trim($order['address2'] ?? '') ?: $shippingCityLine;
    $order['city'] = $order['city'] ?: ($shipping['city'] ?? '');
    $order['state'] = $order['state'] ?: ($shipping['country'] ?? '');
    $order['pincode'] = $order['pincode'] ?: ($shipping['postal'] ?? '');
    unset($order['shipping_address'], $order['user_phone']);

    /* ---------- FETCH ORDER ITEMS ---------- */
    $items_stmt = $conn->prepare("
        SELECT 
            oi.product_id,
            oi.quantity,
            oi.price,
            p.name AS product_name,
            p.slug
        FROM order_items oi
        INNER JOIN products p ON oi.product_id = p.id
        WHERE oi.order_id = ?
    ");

    $items = [];
    $items_count = 0;

    if ($items_stmt) {
        $items_stmt->bind_param("i", $order_id);
        if ($items_stmt->execute()) {
            $items_result = $items_stmt->get_result();
            while ($item = $items_result->fetch_assoc()) {
                $items[] = $item;
                $items_count += (int)$item['quantity'];
            }
        }
        $items_stmt->close();
    }

    $order['items'] = $items;
    $order['items_count'] = $items_count;

    $orders[] = $order;
}

/* =====================================================
   FINAL RESPONSE
===================================================== */
if (!empty($orders)) {
    echo json_encode([
        "success" => true,
        "count"   => count($orders),
        "orders"  => $orders
    ]);
} else {
    echo json_encode([
        "success" => false,
        "message" => "No orders found"
    ]);
}

$order_stmt->close();
$conn->close();
