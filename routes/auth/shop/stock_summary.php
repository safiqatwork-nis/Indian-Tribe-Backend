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

try {

    /* =========================
       STOCK SUMMARY (LAST 30 DAYS)
    ========================= */

    $res = mysqli_query($conn, "
        SELECT
            p.id,
            p.name AS product_name,
            p.stock AS stock_value,

            IFNULL(SUM(
                CASE 
                    WHEN o.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                    THEN oi.quantity
                    ELSE 0
                END
            ), 0) AS total_30_days_sold

        FROM products p
        LEFT JOIN order_items oi ON oi.product_id = p.id
        LEFT JOIN orders o ON o.id = oi.order_id

        GROUP BY p.id
        ORDER BY p.stock ASC
    ");

    $products = [];

    while ($row = mysqli_fetch_assoc($res)) {

        $avg30 = round($row['total_30_days_sold'] / 30, 2);

        $products[] = [
            "product_id"        => (int)$row['id'],
            "product_name"      => $row['product_name'],
            "stock_value"       => (int)$row['stock_value'],
            "avg_30_days_order" => $avg30
        ];
    }

    echo json_encode([
        "success" => true,
        "products" => $products
    ]);

} catch (Exception $e) {
    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);
}
