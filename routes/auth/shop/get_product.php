<?php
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

/* ==========================================================
   DB CONNECTION
========================================================== */
require_once '../../../config/db.php';

/* ==========================================================
   METHOD CHECK
========================================================== */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    echo json_encode([
        "success" => false,
        "message" => "Invalid request method"
    ]);
    exit;
}

/* ==========================================================
   VALIDATE INPUT
========================================================== */
$product_id = isset($_GET['product_id']) ? intval($_GET['product_id']) : 0;

if ($product_id === 0) {
    echo json_encode([
        "success" => false,
        "message" => "product_id is required"
    ]);
    exit;
}

/* ==========================================================
   BASE URLS
========================================================== */
$PRODUCT_IMAGE_URL = "https://indiantribedemo.brandmindz.com/routes/uploads/products/";
$TASTE_ICON_URL    = "https://indiantribedemo.brandmindz.com/routes/uploads/taste_segments/";

/* ==========================================================
   FETCH PRODUCT + CATEGORY (🔥 kids_age ADDED)
========================================================== */
$stmt = $conn->prepare("
    SELECT 
        p.id,
        p.name,
        p.slug,
        p.description,
        p.product_description,
        p.benefits,
        p.how_to_use,
        p.price,
        p.variations,
        p.stock,
        p.is_new_arrival,
        p.status,
        p.kids_age,          -- 🔥 NEW FIELD
        p.category_id,

        c.name AS category_name,
        c.slug AS category_slug,
        c.shop_id AS category_shop_id

    FROM products p
    LEFT JOIN categories c 
        ON c.id = p.category_id
    WHERE p.id = ?
");

$stmt->bind_param("i", $product_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode([
        "success" => false,
        "message" => "Product not found"
    ]);
    exit;
}

$product = $result->fetch_assoc();
$stmt->close();

/* ==========================================================
   FIX VARIATIONS JSON
========================================================== */
if (!empty($product['variations'])) {
    $decoded = json_decode($product['variations'], true);
    if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
        $decoded = json_decode(stripslashes($product['variations']), true);
    }
    $product['variations'] = $decoded ?? [];
} else {
    $product['variations'] = [];
}

/* ==========================================================
   FETCH PRODUCT IMAGES
========================================================== */
$img_stmt = $conn->prepare("
    SELECT image_path, position
    FROM product_images 
    WHERE product_id = ?
    ORDER BY position ASC
");
$img_stmt->bind_param("i", $product_id);
$img_stmt->execute();
$img_result = $img_stmt->get_result();

$images = [null, null, null, null];
$images_full = [null, null, null, null];

while ($row = $img_result->fetch_assoc()) {
    $pos = intval($row['position']);
    if ($pos >= 0 && $pos < 4) {
        $images[$pos] = $row['image_path'];
        $images_full[$pos] = $PRODUCT_IMAGE_URL . $row['image_path'];
    }
}
$img_stmt->close();

$product['images'] = $images;
$product['images_full'] = $images_full;

/* ==========================================================
   FETCH TASTE SEGMENTS
========================================================== */
$taste_stmt = $conn->prepare("
    SELECT id, title, description, icon 
    FROM taste_segment 
    WHERE product_id = ?
");
$taste_stmt->bind_param("i", $product_id);
$taste_stmt->execute();
$taste_res = $taste_stmt->get_result();

$taste_segments = [];
while ($ts = $taste_res->fetch_assoc()) {
    $ts['icon_url'] = $ts['icon'] ? $TASTE_ICON_URL . $ts['icon'] : "";
    $taste_segments[] = $ts;
}
$taste_stmt->close();

$product['taste_segments'] = $taste_segments;

/* ==========================================================
   FETCH REVIEWS
========================================================== */
$reviews = [];

try {
    $rev_stmt = $conn->prepare("
        SELECT 
            r.rating,
            r.comment AS review_text,
            r.created_at,
            u.name AS user_name
        FROM reviews r
        LEFT JOIN users u ON r.user_id = u.id
        WHERE r.product_id = ?
        ORDER BY r.created_at DESC
    ");
    $rev_stmt->bind_param("i", $product_id);
    $rev_stmt->execute();

    $rev_result = $rev_stmt->get_result();
    while ($row = $rev_result->fetch_assoc()) {
        $reviews[] = $row;
    }
    $rev_stmt->close();
} catch (Exception $e) {
    $reviews = [];
}

$product['reviews'] = $reviews;

/* ==========================================================
   CALCULATE AGGREGATES
========================================================== */
$total_ratings = count($reviews);
$total_text_reviews = 0;
$sum_ratings = 0;

foreach ($reviews as $rev) {
    if (!empty($rev['review_text'])) {
        $total_text_reviews++;
    }
    $sum_ratings += floatval($rev['rating']);
}

$average_rating = $total_ratings > 0 ? round($sum_ratings / $total_ratings, 1) : 0;

$product['total_ratings'] = $total_ratings;
$product['total_text_reviews'] = $total_text_reviews;
$product['average_rating'] = strval($average_rating);

/* ==========================================================
   FINAL RESPONSE
========================================================== */
echo json_encode([
    "success" => true,
    "product" => $product
]);

$conn->close();
