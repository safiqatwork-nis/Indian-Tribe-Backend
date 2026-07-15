<?php
/* =========================================================
   CORS (centralized)
========================================================= */
require_once __DIR__ . '/../../../config/cors.php';

/* =========================================================
   ERROR REPORTING (DEV MODE)
========================================================= */
error_reporting(E_ALL);
ini_set('display_errors', 1);

/* =========================================================
   DB CONNECTION
========================================================= */
require_once '../../../config/db.php';

if (!isset($conn) || $conn->connect_error) {
    echo json_encode([
        "success" => false,
        "message" => "Database connection failed"
    ]);
    exit;
}

/* =========================================================
   METHOD CHECK
========================================================= */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode([
        "success" => false,
        "message" => "Invalid request method"
    ]);
    exit;
}

/* =========================================================
   INPUT
========================================================= */
$name      = trim($_POST['name'] ?? '');
$phone     = trim($_POST['phone'] ?? '');
$email     = trim($_POST['email'] ?? '');
$password  = $_POST['password'] ?? '';
$shop_name = trim($_POST['shop_name'] ?? '');

/* =========================================================
   VALIDATION
========================================================= */
if (!$name || !$phone || !$email || !$password || !$shop_name) {
    echo json_encode([
        "success" => false,
        "message" => "All fields are required"
    ]);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode([
        "success" => false,
        "message" => "Invalid email address"
    ]);
    exit;
}

/* =========================================================
   DUPLICATE CHECK
========================================================= */
$stmt = $conn->prepare("SELECT id FROM users WHERE email = ? OR phone = ?");
$stmt->bind_param("ss", $email, $phone);
$stmt->execute();
$stmt->store_result();

if ($stmt->num_rows > 0) {
    echo json_encode([
        "success" => false,
        "message" => "Email or phone already exists"
    ]);
    exit;
}
$stmt->close();

/* =========================================================
   PASSWORD HASH
========================================================= */
$password_hash = password_hash($password, PASSWORD_BCRYPT);

/* =========================================================
   TRANSACTION START
========================================================= */
$conn->begin_transaction();

try {

    /* ---------- INSERT USER ---------- */
    $userStmt = $conn->prepare("
        INSERT INTO users
        (name, phone, email, role, password_hash, is_verified, agreed_terms, status)
        VALUES (?, ?, ?, 'admin', ?, 1, 1, 'active')
    ");

    $userStmt->bind_param("ssss", $name, $phone, $email, $password_hash);
    $userStmt->execute();

    if ($userStmt->affected_rows === 0) {
        throw new Exception("User creation failed");
    }

    $user_id = $userStmt->insert_id;
    $userStmt->close();

    /* ---------- INSERT SHOP ---------- */
    $shopStmt = $conn->prepare("
        INSERT INTO shops (name, description, user_id)
        VALUES (?, 'New shop created', ?)
    ");

    $shopStmt->bind_param("si", $shop_name, $user_id);
    $shopStmt->execute();

    if ($shopStmt->affected_rows === 0) {
        throw new Exception("Shop creation failed");
    }

    $shop_id = $shopStmt->insert_id;
    $shopStmt->close();

    /* ---------- COMMIT ---------- */
    $conn->commit();

    echo json_encode([
        "success" => true,
        "message" => "Admin registered successfully",
        "data" => [
            "user_id"   => (int)$user_id,
            "name"      => $name,
            "email"     => $email,
            "phone"     => $phone,
            "role"      => "admin",
            "shop_id"   => (int)$shop_id,
            "shop_name" => $shop_name
        ]
    ]);
    exit;

} catch (Exception $e) {

    $conn->rollback();

    echo json_encode([
        "success" => false,
        "message" => "Registration failed",
        "error"   => $e->getMessage()
    ]);
    exit;
}

/* =========================================================
   CLOSE CONNECTION
========================================================= */
$conn->close();
