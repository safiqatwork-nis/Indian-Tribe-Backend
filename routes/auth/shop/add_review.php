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
   ERROR REPORTING (AFTER HEADERS)
===================================================== */
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

/* =====================================================
   DB CONNECTION
===================================================== */
require_once '../../../config/db.php';

if (!isset($conn) || $conn->connect_error) {
    echo json_encode([
        "success" => false,
        "message" => "Database connection failed"
    ]);
    exit;
}

/* =====================================================
   INPUTS
===================================================== */
$user_id     = intval($_POST['user_id'] ?? 0);
$product_id  = intval($_POST['product_id'] ?? 0);
$rating      = intval($_POST['rating'] ?? 0);
$review_text = trim($_POST['review_text'] ?? '');

if ($user_id === 0 || $product_id === 0 || $rating < 1 || $rating > 5) {
    echo json_encode([
        "success" => false,
        "message" => "Invalid or missing required fields"
    ]);
    exit;
}

/* =====================================================
   IMAGE UPLOAD
===================================================== */
$photo_name = null;

if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {

    $allowed_ext = ['jpg', 'jpeg', 'png', 'webp'];
    $max_size = 2 * 1024 * 1024; // 2MB

    $file_tmp  = $_FILES['photo']['tmp_name'];
    $file_name = $_FILES['photo']['name'];
    $file_size = $_FILES['photo']['size'];
    $file_ext  = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

    if (!in_array($file_ext, $allowed_ext)) {
        echo json_encode(["success" => false, "message" => "Invalid image type"]);
        exit;
    }

    if ($file_size > $max_size) {
        echo json_encode(["success" => false, "message" => "Image size exceeds 2MB"]);
        exit;
    }

    $upload_dir = __DIR__ . '/../../uploads/reviews/';

    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }

    if (!is_writable($upload_dir)) {
        echo json_encode(["success" => false, "message" => "Upload folder not writable"]);
        exit;
    }

    $photo_name = 'review_' . time() . '_' . $user_id . '.' . $file_ext;
    $target = $upload_dir . $photo_name;

    if (!move_uploaded_file($file_tmp, $target)) {
        echo json_encode(["success" => false, "message" => "Image upload failed"]);
        exit;
    }
}

/* =====================================================
   OPTIONAL PURCHASE VERIFICATION
===================================================== */
$is_verified_purchase = 0;
$check_sql = "
    SELECT o.id
    FROM orders o
    JOIN order_items oi ON o.id = oi.order_id
    WHERE o.user_id = ?
      AND oi.product_id = ?
      AND LOWER(TRIM(o.status)) IN ('delivered', 'completed')
    LIMIT 1
";
$check_stmt = $conn->prepare($check_sql);
if ($check_stmt) {
    $check_stmt->bind_param("ii", $user_id, $product_id);
    $check_stmt->execute();
    $check_res = $check_stmt->get_result();
    $is_verified_purchase = $check_res->num_rows > 0 ? 1 : 0;
    $check_stmt->close();
}

/* Fetch user details for the review */
$user_sql = "SELECT name, email FROM users WHERE id = ? LIMIT 1";
$user_stmt = $conn->prepare($user_sql);
$user_stmt->bind_param("i", $user_id);
$user_stmt->execute();
$user_data = $user_stmt->get_result()->fetch_assoc();
$user_name = $user_data['name'] ?? 'Customer';
$user_email = $user_data['email'] ?? '';
$user_stmt->close();

/* =====================================================
   INSERT REVIEW (MATCHING YOUR TABLE)
===================================================== */
$sql = "
INSERT INTO reviews
(product_id, user_id, rating, review_text, email, photo, is_verified_purchase, status)
VALUES (?, ?, ?, ?, ?, ?, ?, 'approved')
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    echo json_encode([
        "success" => false,
        "message" => "SQL prepare failed",
        "error" => $conn->error
    ]);
    exit;
}

$stmt->bind_param(
    "iiisssi",
    $product_id,
    $user_id,
    $rating,
    $review_text,
    $user_email,
    $photo_name,
    $is_verified_purchase
);

if ($stmt->execute()) {
    echo json_encode([
        "success" => true,
        "message" => "Review added successfully",
        "is_verified_purchase" => $is_verified_purchase
    ]);
} else {
    echo json_encode([
        "success" => false,
        "message" => "Insert failed",
        "error" => $stmt->error
    ]);
}

$stmt->close();
$conn->close();
