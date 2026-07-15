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
   PREFLIGHT
===================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

/* =====================================================
   EXISTING CODE (UNCHANGED)
===================================================== */

require_once "../../../config/db.php";

$viewBy = $_GET['viewBy'] ?? null;
$start  = $_GET['start'] ?? null;
$end    = $_GET['end'] ?? null;

$start = ($start === '') ? null : $start;
$end   = ($end === '') ? null : $end;

try {

    /* =========================
       DATE FILTER
    ========================= */

    $dateSql = "";

    if ($start && $end) {
        $dateSql = " AND DATE(o.created_at) BETWEEN '$start' AND '$end'";
    } 
    else if ($viewBy) {
        switch ($viewBy) {
            case "weekly":
                $dateSql = " AND o.created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
                break;

            case "monthly":
                $dateSql = " AND o.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
                break;

            case "yearly":
                $dateSql = " AND o.created_at >= DATE_SUB(CURDATE(), INTERVAL 1 YEAR)";
                break;
        }
    }

    /* =========================
       KPI METRICS
    ========================= */

    // ✅ Total Orders
    $ordersRes = mysqli_query($conn, "
        SELECT COUNT(DISTINCT o.id) AS total_orders
        FROM orders o
        WHERE 1 $dateSql
    ");
    $totalOrders = (int)mysqli_fetch_assoc($ordersRes)['total_orders'];

    // ✅ User Orders
    $userOrdersRes = mysqli_query($conn, "
        SELECT COUNT(DISTINCT o.id) AS user_orders
        FROM orders o
        JOIN users u ON u.id = o.user_id
        WHERE u.role = 'user' $dateSql
    ");
    $userOrders = (int)mysqli_fetch_assoc($userOrdersRes)['user_orders'];

    // ✅ Total Sales Amount
    $salesRes = mysqli_query($conn, "
        SELECT IFNULL(SUM(oi.price * oi.quantity), 0) AS total_sales
        FROM order_items oi
        JOIN orders o ON o.id = oi.order_id
        WHERE 1 $dateSql
    ");
    $totalSales = (float)mysqli_fetch_assoc($salesRes)['total_sales'];

    /* =========================
       TOTAL PRODUCTS SOLD
    ========================= */
    $productsRes = mysqli_query($conn, "
        SELECT IFNULL(SUM(oi.quantity), 0) AS total_products
        FROM order_items oi
        JOIN orders o ON o.id = oi.order_id
        WHERE 1 $dateSql
    ");
    $totalProducts = (int)mysqli_fetch_assoc($productsRes)['total_products'];

    // ✅ Total Customers
    $customersRes = mysqli_query($conn, "
        SELECT COUNT(DISTINCT u.id) AS total_customers
        FROM users u
        JOIN orders o ON o.user_id = u.id
        WHERE u.role = 'user' $dateSql
    ");
    $totalCustomers = (int)mysqli_fetch_assoc($customersRes)['total_customers'];

    /* =========================
       TOP 5 ORDERED PRODUCTS
    ========================= */

    $topRes = mysqli_query($conn, "
        SELECT 
            p.name,
            SUM(oi.quantity) AS total_sold
        FROM order_items oi
        JOIN orders o ON o.id = oi.order_id
        JOIN products p ON p.id = oi.product_id
        WHERE 1 $dateSql
        GROUP BY p.id
        ORDER BY total_sold DESC
        LIMIT 5
    ");

    $topProducts = [];
    while ($row = mysqli_fetch_assoc($topRes)) {
        $topProducts[] = $row;
    }

    /* =========================
       FINAL RESPONSE
    ========================= */
    echo json_encode([
        "success" => true,
        "metrics" => [
            "total_orders"    => $totalOrders,
            "user_orders"     => $userOrders,
            "total_products"  => $totalProducts,
            "total_sales"     => $totalSales,
            "total_customers" => $totalCustomers
        ],
        "top_products" => $topProducts
    ]);

} catch (Exception $e) {

    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);
}
