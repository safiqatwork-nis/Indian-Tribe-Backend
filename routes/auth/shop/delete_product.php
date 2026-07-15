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

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception("Invalid request method");
    }

    require_once '../../../config/db.php';

    /* ========================================================
       INPUT
    ======================================================== */
    $product_id = intval($_POST['product_id'] ?? 0);
    if ($product_id <= 0) {
        throw new Exception("product_id is required");
    }

    /* ========================================================
       DELETE TASTE SEGMENTS (FILES + DB)
    ======================================================== */
    $taste_stmt = $conn->prepare("
        SELECT icon FROM taste_segment WHERE product_id = ?
    ");
    $taste_stmt->bind_param("i", $product_id);
    $taste_stmt->execute();
    $taste_res = $taste_stmt->get_result();

    $taste_dir = __DIR__ . "/../../../uploads/taste_segments/";

    while ($row = $taste_res->fetch_assoc()) {
        if (!empty($row['icon'])) {
            $file = $taste_dir . $row['icon'];
            if (file_exists($file)) {
                unlink($file);
            }
        }
    }
    $taste_stmt->close();

    $delTaste = $conn->prepare("
        DELETE FROM taste_segment WHERE product_id = ?
    ");
    $delTaste->bind_param("i", $product_id);
    $delTaste->execute();
    $delTaste->close();

    /* ========================================================
       DELETE PRODUCT IMAGES (FILES + DB)
    ======================================================== */
    $img_stmt = $conn->prepare("
        SELECT image_path FROM product_images WHERE product_id = ?
    ");
    $img_stmt->bind_param("i", $product_id);
    $img_stmt->execute();
    $img_res = $img_stmt->get_result();

    $img_dir = __DIR__ . "/../../../uploads/products/";

    while ($row = $img_res->fetch_assoc()) {
        if (!empty($row['image_path'])) {
            $file = $img_dir . $row['image_path'];
            if (file_exists($file)) {
                unlink($file);
            }
        }
    }
    $img_stmt->close();

    $delImgs = $conn->prepare("
        DELETE FROM product_images WHERE product_id = ?
    ");
    $delImgs->bind_param("i", $product_id);
    $delImgs->execute();
    $delImgs->close();

    /* ========================================================
       DELETE PRODUCT
    ======================================================== */
    $prod_stmt = $conn->prepare("
        DELETE FROM products WHERE id = ?
    ");
    $prod_stmt->bind_param("i", $product_id);
    $prod_stmt->execute();

    if ($prod_stmt->affected_rows === 0) {
        throw new Exception("Product not found or already deleted");
    }

    $prod_stmt->close();

    /* ========================================================
       SUCCESS
    ======================================================== */
    echo json_encode([
        "success" => true,
        "message" => "Product deleted successfully"
    ]);

    if (isset($conn)) {
        $conn->close();
    }
    exit;

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);
    if (isset($conn) && $conn) {
        $conn->close();
    }
    exit;
}
?>
