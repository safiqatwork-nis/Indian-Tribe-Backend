<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

header("Content-Type: application/json; charset=UTF-8");

function safe_response($data, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode($data, JSON_PRETTY_PRINT);
    exit;
}

register_shutdown_function(function () {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        if (!headers_sent()) {
            header("Content-Type: application/json; charset=UTF-8");
            http_response_code(500);
        }
        echo json_encode([
            "success" => false,
            "step" => "fatal_error",
            "message" => "PHP fatal error. Check server error log.",
            "error_type" => $error['type']
        ], JSON_PRETTY_PRINT);
    }
});

try {
    $user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;
    if ($user_id <= 0) {
        safe_response([
            "success" => false,
            "step" => "user_id",
            "message" => "Missing or invalid user_id"
        ], 400);
    }

    $dbPath = __DIR__ . '/../../../config/db.php';
    if (!file_exists($dbPath)) {
        safe_response([
            "success" => false,
            "step" => "db_file",
            "message" => "db.php file not found",
            "expected_path" => $dbPath
        ], 500);
    }
    require_once $dbPath;

    if (!isset($conn) || !($conn instanceof mysqli)) {
        safe_response([
            "success" => false,
            "step" => "db_connection_object",
            "message" => "Database connection object not found"
        ], 500);
    }
    if ($conn->connect_error) {
        safe_response([
            "success" => false,
            "step" => "db_connection",
            "message" => "Database connection failed"
        ], 500);
    }

    $table = 'cart';
    $column = 'quantity';
    $checkCol = $conn->query("SHOW COLUMNS FROM `$table` LIKE '$column'");
    if ($checkCol && $checkCol->num_rows === 0) {
        $conn->query("ALTER TABLE `$table` ADD COLUMN `$column` INT NOT NULL DEFAULT 1");
    }

    $userStmt = $conn->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
    if (!$userStmt) {
        safe_response([
            "success" => false,
            "step" => "user_prepare",
            "message" => "User query prepare failed"
        ], 500);
    }
    $userStmt->bind_param("i", $user_id);
    $userStmt->execute();
    $userResult = $userStmt->get_result();
    $userExists = $userResult && $userResult->num_rows > 0;
    $userStmt->close();

    if (!$userExists) {
        safe_response([
            "success" => true,
            "user_id" => $user_id,
            "user_exists" => false,
            "cart_count" => 0,
            "cart_total" => 0,
            "message" => "User not found"
        ]);
    }

    $cartStmt = $conn->prepare("SELECT COUNT(c.id) AS cart_count, COALESCE(SUM(c.quantity * p.price), 0) AS cart_total FROM cart c INNER JOIN products p ON p.id = c.product_id WHERE c.user_id = ?");
    if (!$cartStmt) {
        safe_response([
            "success" => false,
            "step" => "cart_prepare",
            "message" => "Cart query prepare failed"
        ], 500);
    }
    $cartStmt->bind_param("i", $user_id);
    $cartStmt->execute();
    $cartResult = $cartStmt->get_result();
    $cartData = $cartResult ? $cartResult->fetch_assoc() : null;
    $cartStmt->close();

    safe_response([
        "success" => true,
        "user_id" => $user_id,
        "user_exists" => true,
        "cart_count" => intval($cartData['cart_count'] ?? 0),
        "cart_total" => floatval($cartData['cart_total'] ?? 0)
    ]);

} catch (Throwable $e) {
    safe_response([
        "success" => false,
        "step" => "exception",
        "message" => $e->getMessage()
    ], 500);
}
?>
