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

// 2. Database & Helpers
require_once "../../../config/db.php";
// We rely on otp_helper.php for the send/verify logic functions
require_once "otp_helper.php";

if (!isset($conn)) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Database connection failed"]);
    exit;
}

// 3. Read Input
$raw = file_get_contents("php://input");
$data = json_decode($raw, true);

if (!$data) {
    echo json_encode(["success" => false, "message" => "Invalid JSON input"]);
    exit;
}

// determine action: 'initiate', 'verify', or 'resend'
$action = $data['action'] ?? 'initiate';

// =================================================================
// ACTION: INITIATE (Step 1: Check available, Send OTP)
// =================================================================
if ($action === 'initiate') {
    $name  = trim($data['name'] ?? '');
    $email = trim($data['email'] ?? '');
    $phone = trim($data['phone'] ?? '');
    $pass  = $data['password'] ?? '';

    if (!$name || !$email || !$phone || !$pass) {
        echo json_encode(["success" => false, "message" => "All fields are required"]);
        exit;
    }

    // Check if email already exists
    $check = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $check->bind_param("s", $email);
    $check->execute();
    if ($check->get_result()->num_rows > 0) {
        echo json_encode(["success" => false, "message" => "Email already registered"]);
        exit;
    }

    // Send OTP
    if (sendOtp($email, $name)) {
        echo json_encode(["success" => true, "message" => "OTP Sent. Please verify."]);
    } else {
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Failed to send OTP"]);
    }
    exit;
}

// =================================================================
// ACTION: VERIFY (Step 2: Verify OTP, Then Create User)
// =================================================================
elseif ($action === 'verify') {
    $email = trim($data['email'] ?? '');
    $otp   = trim($data['otp'] ?? '');
    $name  = trim($data['name'] ?? '');
    $phone = trim($data['phone'] ?? '');
    $pass  = $data['password'] ?? '';

    if (!$email || !$otp || !$name || !$pass) {
        echo json_encode(["success" => false, "message" => "Missing verification data"]);
        exit;
    }

    // Verify OTP
    if (verifyOtp($email, $otp)) {
        // OTP Success -> NOW we insert the user
        
        // Double check duplicate
        $check = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $check->bind_param("s", $email);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            echo json_encode(["success" => false, "message" => "User already created"]);
            exit;
        }

        $hash = password_hash($pass, PASSWORD_BCRYPT);
        $role = 'user';
        $verified = 1;
        $terms = 1;

        $stmt = $conn->prepare("INSERT INTO users (name, phone, email, role, password_hash, is_verified, agreed_terms) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssssis", $name, $phone, $email, $role, $hash, $verified, $terms);

        if ($stmt->execute()) {
            echo json_encode(["success" => true, "message" => "Account created successfully"]);
        } else {
            http_response_code(500);
            echo json_encode(["success" => false, "message" => "DB Error: " . $stmt->error]);
        }
    } else {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Invalid or expired OTP"]);
    }
    exit;
}

// =================================================================
// ACTION: RESEND (Resend OTP to email)
// =================================================================
elseif ($action === 'resend') {
    $email = trim($data['email'] ?? '');
    $name  = trim($data['name'] ?? 'User');

    if (!$email) {
        echo json_encode(["success" => false, "message" => "Email required"]);
        exit;
    }

    if (sendOtp($email, $name)) {
        echo json_encode(["success" => true, "message" => "OTP resent successfully"]);
    } else {
        echo json_encode(["success" => false, "message" => "Failed to send OTP"]);
    }
    exit;
}

else {
    echo json_encode(["success" => false, "message" => "Invalid action"]);
    exit;
}
?>
