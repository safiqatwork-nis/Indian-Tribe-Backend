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

// Get seasonal products (latest 3)
$query = "
    SELECT 
        p.id, 
        p.name, 
        p.price, 
        p.description,
        CONCAT(
            'https://narpavihoney.brandmindz.com/routes/uploads/products/', 
            (SELECT image_path FROM product_images WHERE product_id = p.id LIMIT 1)
        ) AS image
    FROM products p
    ORDER BY p.created_at DESC
    LIMIT 3
";

$result = mysqli_query($conn, $query);
$response = [];

if (mysqli_num_rows($result) > 0) {
    $products = [];

    while ($row = mysqli_fetch_assoc($result)) {
        // If no image found, give default no-image
        if (!$row['image'] || !str_contains($row['image'], '.')) {
            $row['image'] = "https://narpavihoney.brandmindz.com/routes/uploads/products/no-image.png";
        }

        $products[] = $row;
    }

    echo json_encode([
        "success" => true,
        "products" => $products
    ]);
} else {
    echo json_encode([
        "success" => false,
        "message" => "No products found"
    ]);
}
?>
