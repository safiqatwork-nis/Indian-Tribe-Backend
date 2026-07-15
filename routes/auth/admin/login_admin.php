<?php
// Always load CORS first
require_once __DIR__ . '/../../../config/cors.php';
require_once __DIR__ . '/../../../config/db.php';

try {
    // Allow only POST request
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode([
            "success" => false,
            "message" => "Invalid request method"
        ]);
        exit;
    }

    // Accept both form-data and raw JSON input
    $input = json_decode(file_get_contents("php://input"), true);

    $email = trim($_POST['email'] ?? $input['email'] ?? '');
    $password = $_POST['password'] ?? $input['password'] ?? '';

    // Validate input
    if (empty($email) || empty($password)) {
        http_response_code(400);
        echo json_encode([
            "success" => false,
            "message" => "Email and password are required"
        ]);
        exit;
    }

    // Validate email format
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode([
            "success" => false,
            "message" => "Please enter a valid email address"
        ]);
        exit;
    }

    // Find admin user
    $stmt = $conn->prepare("
        SELECT id, name, email, password_hash, is_verified, role 
        FROM users 
        WHERE email = ? AND role = 'admin'
        LIMIT 1
    ");

    if (!$stmt) {
        throw new Exception("Database prepare failed: " . $conn->error);
    }

    $stmt->bind_param("s", $email);

    if (!$stmt->execute()) {
        throw new Exception("Database execute failed: " . $stmt->error);
    }

    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        echo json_encode([
            "success" => false,
            "message" => "Invalid email or password"
        ]);
        exit;
    }

    $user = $result->fetch_assoc();
    $stmt->close();

    // Verify password
    if (!password_verify($password, $user['password_hash'])) {
        echo json_encode([
            "success" => false,
            "message" => "Invalid email or password"
        ]);
        exit;
    }

    // Check account verification
    if ((int)$user['is_verified'] !== 1) {
        echo json_encode([
            "success" => false,
            "message" => "Account not verified. Please verify your email first."
        ]);
        exit;
    }

    // Find shop linked to this admin user
    $shop_stmt = $conn->prepare("
        SELECT id, name 
        FROM shops 
        WHERE user_id = ? 
        LIMIT 1
    ");

    if (!$shop_stmt) {
        throw new Exception("Shop query prepare failed: " . $conn->error);
    }

    $shop_stmt->bind_param("i", $user['id']);

    if (!$shop_stmt->execute()) {
        throw new Exception("Shop query execute failed: " . $shop_stmt->error);
    }

    $shop_result = $shop_stmt->get_result();
    $shop = $shop_result->fetch_assoc();
    $shop_stmt->close();

    // Repair legacy admin accounts that do not yet have a linked shop.
    if (!$shop) {
        $shop_name = trim($user['name']) !== '' ? $user['name'] . ' Shop' : 'Indian Tribe Shop';
        $description = 'Shop automatically created for existing admin account';
        $create_shop = $conn->prepare("INSERT INTO shops (name, description, user_id) VALUES (?, ?, ?)");
        $create_shop->bind_param("ssi", $shop_name, $description, $user['id']);
        $create_shop->execute();
        $shop = ['id' => (int)$create_shop->insert_id, 'name' => $shop_name];
        $create_shop->close();
    }

    // Success response
    echo json_encode([
        "success" => true,
        "message" => "Login successful",
        "user" => [
            "id" => (int)$user['id'],
            "name" => $user['name'],
            "email" => $user['email'],
            "role" => $user['role'],
            "shop_id" => $shop ? (int)$shop['id'] : null,
            "shop_name" => $shop ? $shop['name'] : null
        ]
    ]);
    exit;

} catch (Exception $e) {
    error_log("Admin login error: " . $e->getMessage());

    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Login failed. Please try again later."
    ]);
    exit;

} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
