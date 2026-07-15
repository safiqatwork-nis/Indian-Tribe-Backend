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

require_once __DIR__ . '/../../../config/db.php';

// ==================================================
// ALLOW ONLY POST
// ==================================================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "Only POST method allowed"
    ]);
    exit;
}

try {
    // ==================================================
    // READ JSON INPUT
    // ==================================================
    $raw = file_get_contents("php://input");
    $data = json_decode($raw, true);

    if (!$data) {
        echo json_encode([
            "success" => false,
            "message" => "Invalid JSON input"
        ]);
        exit;
    }

    $email = trim($data['email'] ?? '');
    $password = $data['password'] ?? '';

    // ==================================================
    // VALIDATION
    // ==================================================
    if (!$email || !$password) {
        echo json_encode([
            "success" => false,
            "message" => "Email and password are required"
        ]);
        exit;
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode([
            "success" => false,
            "message" => "Invalid email format"
        ]);
        exit;
    }

    // ==================================================
    // FETCH USER (ROLE = user)
// ==================================================
    $stmt = $conn->prepare("
        SELECT id, name, email, password_hash, is_verified, role
        FROM users
        WHERE email = ? AND role = 'user'
        LIMIT 1
    ");

    if (!$stmt) {
        throw new Exception("Prepare failed");
    }

    $stmt->bind_param("s", $email);
    $stmt->execute();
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

    // ==================================================
    // VERIFY PASSWORD
    // ==================================================
    if (!password_verify($password, $user['password_hash'])) {
        echo json_encode([
            "success" => false,
            "message" => "Invalid email or password"
        ]);
        exit;
    }

    // ==================================================
    // CHECK VERIFIED STATUS
    // ==================================================
    if ((int)$user['is_verified'] !== 1) {
        echo json_encode([
            "success" => false,
            "message" => "Account not verified"
        ]);
        exit;
    }

    // ==================================================
    // SUCCESS RESPONSE
    // ==================================================
    echo json_encode([
        "success" => true,
        "message" => "Login successful",
        "user" => [
            "id" => (int)$user['id'],
            "name" => $user['name'],
            "email" => $user['email'],
            "role" => $user['role']
        ]
    ]);
    exit;

} catch (Exception $e) {
    error_log("User login error: " . $e->getMessage());

    echo json_encode([
        "success" => false,
        "message" => "Login failed. Please try again later."
    ]);
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
