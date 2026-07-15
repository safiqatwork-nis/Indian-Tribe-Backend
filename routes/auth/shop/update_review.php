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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(["success" => false, "message" => "Invalid request method"]);
    exit;
}

$review_id  = intval($_POST['review_id'] ?? 0);
$rating     = intval($_POST['rating'] ?? 0);
$review_text = trim($_POST['review_text'] ?? '');
$status     = $_POST['status'] ?? 'pending';

/* Validation */
if ($review_id <= 0 || $rating < 1 || $rating > 5) {
    echo json_encode(["success" => false, "message" => "Invalid input"]);
    exit;
}

/* Photo upload (optional) */
$photoSql = "";
$params = [];
$types = "";

if (!empty($_FILES['photo']['name'])) {
    $uploadDir = "../../../uploads/reviews/";
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

    $photoName = time() . "_" . basename($_FILES['photo']['name']);
    move_uploaded_file($_FILES['photo']['tmp_name'], $uploadDir . $photoName);

    $photoSql = ", photo = ?";
    $params[] = $photoName;
    $types .= "s";
}

$sql = "
    UPDATE reviews SET
        rating = ?,
        review_text = ?,
        status = ?
        $photoSql
    WHERE id = ?
";

$stmt = $conn->prepare($sql);

$types = "iss" . $types . "i";
$params = array_merge([$rating, $review_text, $status], $params, [$review_id]);

$stmt->bind_param($types, ...$params);
$stmt->execute();
$stmt->close();
$conn->close();

echo json_encode([
    "success" => true,
    "message" => "Review updated successfully"
]);
