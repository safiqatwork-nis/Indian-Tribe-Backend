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

$viewBy = $_GET['viewBy'] ?? 'monthly';
$start  = $_GET['start'] ?? null;
$end    = $_GET['end'] ?? null;

/* Normalize empty values */
$start = ($start === '') ? null : $start;
$end   = ($end === '') ? null : $end;

try {

    /* =========================
       DATE FILTER LOGIC
    ========================= */
    $dateSql = "";

    if ($start && $end) {
        $dateSql = " AND DATE(o.created_at) BETWEEN '$start' AND '$end'";
    } else {
        switch ($viewBy) {
            case "weekly":
                $dateSql = " AND o.created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
                break;
            case "monthly":
                $dateSql = " AND MONTH(o.created_at) = MONTH(CURDATE())
                             AND YEAR(o.created_at) = YEAR(CURDATE())";
                break;
            case "yearly":
                $dateSql = " AND YEAR(o.created_at) = YEAR(CURDATE())";
                break;
        }
    }

    /* =========================
       KPI CARDS DATA
    ========================= */

    // 1️⃣ Total Orders
    $ordersRes = mysqli_query($conn, "
        SELECT COUNT(*) AS total_orders
        FROM orders o
        WHERE 1 $dateSql
    ");
    $totalOrders = mysqli_fetch_assoc($ordersRes)['total_orders'];

    // 2️⃣ Total Sales Amount
    $salesRes = mysqli_query($conn, "
        SELECT IFNULL(SUM(o.total_amount),0) AS total_sales
        FROM orders o
        WHERE 1 $dateSql
    ");
    $totalSales = mysqli_fetch_assoc($salesRes)['total_sales'];

    // 3️⃣ Total Customers Purchased (role = user)
    $customersRes = mysqli_query($conn, "
        SELECT COUNT(DISTINCT u.id) AS total_customers
        FROM users u
        JOIN orders o ON o.user_id = u.id
        WHERE u.role = 'user' $dateSql
    ");
    $totalCustomers = mysqli_fetch_assoc($customersRes)['total_customers'];

    /* =========================
       TOP SOLD PRODUCTS (kids_age added)
    ========================= */
    $topRes = mysqli_query($conn, "
        SELECT 
            p.name,
            p.kids_age,                -- 🔥 NEW COLUMN
            SUM(oi.quantity) AS total_sold
        FROM order_items oi
        JOIN orders o ON o.id = oi.order_id
        JOIN products p ON p.id = oi.product_id
        WHERE 1 $dateSql
        GROUP BY p.id
        ORDER BY total_sold DESC
        LIMIT 5
    ");

    $top = [];
    while ($row = mysqli_fetch_assoc($topRes)) {
        $top[] = $row;
    }

    /* =========================
       LEAST SOLD PRODUCTS (kids_age added)
    ========================= */
    $leastRes = mysqli_query($conn, "
        SELECT 
            p.name,
            p.kids_age,                -- 🔥 NEW COLUMN
            IFNULL(SUM(oi.quantity),0) AS total_sold
        FROM products p
        LEFT JOIN order_items oi ON oi.product_id = p.id
        LEFT JOIN orders o ON o.id = oi.order_id $dateSql
        GROUP BY p.id
        ORDER BY total_sold ASC
        LIMIT 5
    ");

    $least = [];
    while ($row = mysqli_fetch_assoc($leastRes)) {
        $least[] = $row;
    }

    echo json_encode([
        "success" => true,
        "metrics" => [
            "total_orders"    => (int)$totalOrders,
            "total_sales"     => (float)$totalSales,
            "total_customers" => (int)$totalCustomers
        ],
        "top"   => $top,
        "least" => $least
    ]);

} catch (Exception $e) {
    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);
}
