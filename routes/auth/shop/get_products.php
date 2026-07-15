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

/* ======================================================
   DEBUG
====================================================== */
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

/* ======================================================
   DB CONNECTION
====================================================== */
require_once '../../../config/db.php';

try {
    /* ======================================================
       INPUTS
    ====================================================== */
    $category_id    = isset($_GET['category_id']) ? intval($_GET['category_id']) : null;
    $subcategory_id = isset($_GET['subcategory_id']) ? intval($_GET['subcategory_id']) : null;
    $min_price      = isset($_GET['min_price']) ? intval($_GET['min_price']) : null;
    $max_price      = isset($_GET['max_price']) ? intval($_GET['max_price']) : null;
    $kids_age       = isset($_GET['kids_age']) ? trim($_GET['kids_age']) : null;

    $page   = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
    $limit  = isset($_GET['limit']) ? max(1, intval($_GET['limit'])) : 8;
    $offset = ($page - 1) * $limit;

    $imageBaseURL = "https://indiantribe.brandmindz.com/routes/uploads/products/";

    /* ======================================================
       WHERE CONDITIONS
    ====================================================== */
    $where = " WHERE 1=1 ";

    if (!empty($category_id)) {
        $where .= " AND p.category_id = " . intval($category_id) . " ";
    }

    if (!empty($subcategory_id)) {
        $where .= " AND p.subcategory_id = " . intval($subcategory_id) . " ";
    }

    if (!empty($kids_age)) {
        $kids_age_safe = mysqli_real_escape_string($conn, $kids_age);
        $where .= " AND p.kids_age = '$kids_age_safe' ";
    }

    /* ======================================================
       TOTAL COUNT
    ====================================================== */
    $countQuery = "
        SELECT COUNT(DISTINCT p.id) AS total
        FROM products p
        $where
    ";

    $countResult = mysqli_query($conn, $countQuery);
    if (!$countResult) {
        throw new Exception("Count query failed: " . mysqli_error($conn));
    }

    $total = mysqli_fetch_assoc($countResult)['total'] ?? 0;

    /* ======================================================
       PRODUCT QUERY
    ====================================================== */
    $productQuery = "
        SELECT 
            p.*,
            c.id   AS category_id,
            c.name AS category_name,
            c.slug AS category_slug,
            COUNT(r.id) AS total_reviews,
            COALESCE(SUM(r.rating), 0) AS sum_ratings,
            ROUND(AVG(r.rating), 1) AS average_rating,
            SUM(CASE WHEN r.is_verified_purchase = 1 THEN 1 ELSE 0 END) AS verified_reviews
        FROM products p
        LEFT JOIN categories c 
            ON c.id = p.category_id
        LEFT JOIN reviews r 
            ON r.product_id = p.id
            AND r.status = 'approved'
        $where
        GROUP BY p.id
        ORDER BY p.id DESC
        LIMIT $offset, $limit
    ";

    $result = mysqli_query($conn, $productQuery);
    if (!$result) {
        throw new Exception("Product query failed: " . mysqli_error($conn));
    }

    $products = [];

    while ($row = mysqli_fetch_assoc($result)) {
        $row['variations'] = !empty($row['variations'])
            ? json_decode($row['variations'], true)
            : [];

        if (!empty($min_price) || !empty($max_price)) {
            $row['variations'] = array_filter($row['variations'], function ($v) use ($min_price, $max_price) {
                if (!empty($min_price) && $v['amount'] < $min_price) return false;
                if (!empty($max_price) && $v['amount'] > $max_price) return false;
                return true;
            });

            if (empty($row['variations'])) {
                continue;
            }
        }

        $img_q = mysqli_query(
            $conn,
            "SELECT image_path FROM product_images WHERE product_id = " . intval($row['id'])
        );

        if (!$img_q) {
            throw new Exception("Image query failed: " . mysqli_error($conn));
        }

        $images = [];
        while ($img = mysqli_fetch_assoc($img_q)) {
            $images[] = $imageBaseURL . $img['image_path'];
        }

        if (empty($images)) {
            $images[] = $imageBaseURL . "no-image.png";
        }

        $row['images'] = $images;
        $row['total_reviews']    = (int) $row['total_reviews'];
        $row['sum_ratings']      = (int) $row['sum_ratings'];
        $row['verified_reviews'] = (int) $row['verified_reviews'];
        $row['average_rating']   = $row['average_rating'] !== null
            ? number_format($row['average_rating'], 1)
            : "0.0";

        $products[] = $row;
    }

    echo json_encode([
        "success"  => true,
        "total"    => (int) $total,
        "page"     => (int) $page,
        "limit"    => (int) $limit,
        "products" => $products
    ]);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);
}

if (isset($conn) && $conn) {
    mysqli_close($conn);
}