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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    throw new Exception("Invalid request method");
}

/* =========================================================
   DB CONNECTION
========================================================= */
require_once '../../../config/db.php';

if (!isset($conn) || $conn->connect_error) {
    throw new Exception("Database connection failed");
}

/* =========================================================
   INPUTS
========================================================= */
$product_id = intval($_POST['product_id'] ?? 0);
$shop_id = intval($_POST['shop_id'] ?? 0);
$category_id = intval($_POST['category_id'] ?? 0);

$subcategory_id = isset($_POST['subcategory_id']) && intval($_POST['subcategory_id']) > 0
    ? intval($_POST['subcategory_id'])
    : null;

$kids_age = trim($_POST['kids_age'] ?? '');
$name = trim($_POST['name'] ?? '');
$slug = trim($_POST['slug'] ?? '');

$product_description = trim($_POST['product_description'] ?? '');
$benefits = trim($_POST['benefits'] ?? '');
$how_to_use = trim($_POST['how_to_use'] ?? '');

$price = floatval($_POST['price'] ?? 0);
$stock = intval($_POST['stock'] ?? 0);

$is_new_arrival = !empty($_POST['is_new_arrival']) ? 1 : 0;
$is_best_seller = !empty($_POST['is_best_seller']) ? 1 : 0;
$on_sale        = !empty($_POST['on_sale']) ? 1 : 0;

$status = in_array($_POST['status'] ?? 'active', ['active','inactive'])
    ? $_POST['status']
    : 'active';

$variations_raw = $_POST['variations'] ?? '[]';

/* =========================================================
   VALIDATION
========================================================= */
if ($product_id <= 0) throw new Exception("Invalid product ID");
if ($name === '' || $price <= 0 || $category_id <= 0)
    throw new Exception("Required fields missing");

/* =========================================================
   AUTO SLUG
========================================================= */
if ($slug === '') {
    $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $name), '-'));
}

/* =========================================================
   SLUG UNIQUE CHECK
========================================================= */
$slugChk = $conn->prepare("SELECT id FROM products WHERE slug = ? AND id != ?");
$slugChk->bind_param("si", $slug, $product_id);
$slugChk->execute();
$slugChk->store_result();
if ($slugChk->num_rows > 0) {
    throw new Exception("Slug already exists");
}
$slugChk->close();

/* =========================================================
   VALIDATE VARIATIONS JSON
========================================================= */
$decoded = json_decode($variations_raw, true);
if (!is_array($decoded)) {
    throw new Exception("Invalid variations JSON");
}
$variations = json_encode($decoded, JSON_UNESCAPED_UNICODE);

/* =========================================================
   UPDATE PRODUCT
========================================================= */
$update = $conn->prepare("
    UPDATE products SET
        shop_id = ?,
        category_id = ?,
        subcategory_id = ?,
        kids_age = ?,
        name = ?,
        slug = ?,
        price = ?,
        stock = ?,
        product_description = ?,
        benefits = ?,
        how_to_use = ?,
        variations = ?,
        is_new_arrival = ?,
        is_best_seller = ?,
        on_sale = ?,
        status = ?
    WHERE id = ?
");

$update->bind_param(
    "iiisssdissssiiisi",
    $shop_id,
    $category_id,
    $subcategory_id,
    $kids_age,
    $name,
    $slug,
    $price,
    $stock,
    $product_description,
    $benefits,
    $how_to_use,
    $variations,
    $is_new_arrival,
    $is_best_seller,
    $on_sale,
    $status,
    $product_id
);

$update->execute();
$update->close();

/* =========================================================
   SLOT-BASED IMAGE UPDATE
========================================================= */
$upload_dir = __DIR__ . "/../../uploads/products/";
if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

$allowed = ['jpg','jpeg','png','webp'];

for ($i = 0; $i < 4; $i++) {

    $hasNewFile = isset($_FILES["image_$i"]) && !empty($_FILES["image_$i"]['name']);

    if ($hasNewFile && $_FILES["image_$i"]['error'] === UPLOAD_ERR_OK) {

        $ext = strtolower(pathinfo($_FILES["image_$i"]['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed)) continue;

        /* 1️⃣ Delete old image (file + DB) */
        $oldQ = $conn->prepare("SELECT image_path FROM product_images WHERE product_id = ? AND position = ?");
        $oldQ->bind_param("ii", $product_id, $i);
        $oldQ->execute();
        $oldRes = $oldQ->get_result();

        if ($row = $oldRes->fetch_assoc()) {
            $oldFile = $upload_dir . $row['image_path'];
            if (is_file($oldFile)) unlink($oldFile);
        }
        $oldQ->close();

        $del = $conn->prepare("DELETE FROM product_images WHERE product_id = ? AND position = ?");
        $del->bind_param("ii", $product_id, $i);
        $del->execute();
        $del->close();

        /* 2️⃣ Insert new image */
        $imgName = "prod_{$product_id}_" . time() . "_{$i}_" . bin2hex(random_bytes(3)) . "." . $ext;
        $target = $upload_dir . $imgName;

        if (move_uploaded_file($_FILES["image_$i"]['tmp_name'], $target)) {

            $imgStmt = $conn->prepare("
                INSERT INTO product_images (product_id, image_path, position)
                VALUES (?, ?, ?)
            ");
            $imgStmt->bind_param("isi", $product_id, $imgName, $i);
            $imgStmt->execute();
            $imgStmt->close();
        }
    }
}

/* =========================================================
   SUCCESS RESPONSE
========================================================= */
echo json_encode([
    "success" => true,
    "message" => "Product updated successfully"
]);
exit;