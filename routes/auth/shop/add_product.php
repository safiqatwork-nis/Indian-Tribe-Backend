<?php
/* =========================================================
   GLOBAL SAFE ERROR MODE
========================================================= */
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
error_reporting(0);
ini_set('display_errors', 0);

/* =========================================================
   CORS CONFIGURATION
========================================================= */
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
$shop_id     = intval($_POST['shop_id'] ?? 0);
$user_id     = intval($_POST['user_id'] ?? 0);
$category_id = intval($_POST['category_id'] ?? 0);
$subcategory_id = intval($_POST['subcategory_id'] ?? 0) ?: null;

$kids_age = trim($_POST['kids_age'] ?? '');
$name     = trim($_POST['name'] ?? '');
$slug     = trim($_POST['slug'] ?? '');

$product_description = trim($_POST['product_description'] ?? '');
$benefits   = trim($_POST['benefits'] ?? '');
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
   REPAIR MISSING SHOP FOR LEGACY ADMIN ACCOUNTS
========================================================= */
if ($shop_id <= 0) {
    if ($user_id <= 0) {
        throw new Exception("Admin session is invalid. Please log in again.");
    }

    $adminStmt = $conn->prepare("SELECT name FROM users WHERE id = ? AND role = 'admin' LIMIT 1");
    $adminStmt->bind_param("i", $user_id);
    $adminStmt->execute();
    $admin = $adminStmt->get_result()->fetch_assoc();
    $adminStmt->close();

    if (!$admin) {
        throw new Exception("Valid admin account not found.");
    }

    $shopStmt = $conn->prepare("SELECT id FROM shops WHERE user_id = ? LIMIT 1");
    $shopStmt->bind_param("i", $user_id);
    $shopStmt->execute();
    $shop = $shopStmt->get_result()->fetch_assoc();
    $shopStmt->close();

    if ($shop) {
        $shop_id = (int)$shop['id'];
    } else {
        $shopName = trim($admin['name']) !== '' ? $admin['name'] . ' Shop' : 'Indian Tribe Shop';
        $description = 'Shop automatically created for existing admin account';
        $createShop = $conn->prepare("INSERT INTO shops (name, description, user_id) VALUES (?, ?, ?)");
        $createShop->bind_param("ssi", $shopName, $description, $user_id);
        $createShop->execute();
        $shop_id = (int)$createShop->insert_id;
        $createShop->close();
    }
}

/* =========================================================
   VALIDATION
========================================================= */
if ($shop_id <= 0) throw new Exception("A valid shop ID is required. Please log in again.");
if ($category_id <= 0) throw new Exception("A valid category is required.");
if ($name === '') throw new Exception("Product name is required.");
if ($price <= 0) throw new Exception("Product base price must be greater than zero.");

/* =========================================================
   AUTO SLUG
========================================================= */
if ($slug === '') {
    $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $name), '-'));
}

/* =========================================================
   SLUG UNIQUE CHECK
========================================================= */
$slugChk = $conn->prepare("SELECT id FROM products WHERE slug = ?");
$slugChk->bind_param("s", $slug);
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
   INSERT PRODUCT
========================================================= */
$stmt = $conn->prepare("
    INSERT INTO products (
        shop_id, category_id, subcategory_id, kids_age,
        name, slug, price, stock,
        product_description, benefits, how_to_use, variations,
        is_new_arrival, is_best_seller, on_sale, status
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");

$stmt->bind_param(
    "iiisssdissssiiis",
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
    $status
);

$stmt->execute();
$product_id = $stmt->insert_id;
$stmt->close();

/* =========================================================
   PRODUCT IMAGES (SLOT-BASED MAX 4)
========================================================= */
$upload_dir = __DIR__ . "/../../uploads/products/";
if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

$allowed = ['jpg','jpeg','png','webp'];

for ($i = 0; $i < 4; $i++) {
    $field_name = "image_$i";
    
    if (isset($_FILES[$field_name]) && $_FILES[$field_name]['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES[$field_name];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        
        if (!in_array($ext, $allowed)) continue;

        $imgName = "prod_{$product_id}_" . time() . "_{$i}_" . bin2hex(random_bytes(3)) . "." . $ext;
        $target  = $upload_dir . $imgName;

        if (move_uploaded_file($file['tmp_name'], $target)) {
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
   TASTE SEGMENTS
========================================================= */
$taste_dir = __DIR__ . "/../../uploads/taste_segments/";
if (!is_dir($taste_dir)) mkdir($taste_dir, 0755, true);

if (!empty($_POST['taste_segments']) && is_array($_POST['taste_segments'])) {

    foreach ($_POST['taste_segments'] as $index => $seg) {

        $title = trim($seg['title'] ?? '');
        $desc  = trim($seg['description'] ?? '');
        $icon  = '';

        $icon_key = "taste_icon_" . $index;

        if (isset($_FILES[$icon_key]) && $_FILES[$icon_key]['error'] === UPLOAD_ERR_OK) {
            $icon = "taste_" . time() . "_" . bin2hex(random_bytes(3)) . ".png";
            move_uploaded_file($_FILES[$icon_key]['tmp_name'], $taste_dir . $icon);
        }

        if ($title || $desc || $icon) {
            $ts = $conn->prepare("
                INSERT INTO taste_segment (title, description, icon, product_id)
                VALUES (?, ?, ?, ?)
            ");
            $ts->bind_param("sssi", $title, $desc, $icon, $product_id);
            $ts->execute();
            $ts->close();
        }
    }
}

/* =========================================================
   SUCCESS RESPONSE
========================================================= */
echo json_encode([
    "success" => true,
    "message" => "Product added successfully",
    "product_id" => $product_id,
    "shop_id" => $shop_id
]);
exit;

} catch (Throwable $e) {

http_response_code(400);
echo json_encode([
    "success" => false,
    "message" => $e->getMessage()
]);
exit;
}
