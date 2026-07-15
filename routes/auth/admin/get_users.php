<?php
/* =========================================================
   CORS (centralized)
========================================================= */
require_once __DIR__ . '/../../../config/cors.php';

require_once __DIR__ . '/../../../config/db.php';

if (!isset($conn) || $conn->connect_error) {
    echo json_encode([
        "success" => false,
        "message" => "Database connection failed"
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    echo json_encode([
        "success" => false,
        "message" => "Invalid request method"
    ]);
    exit;
}

try {
    $sql = "SELECT id, name, email, phone, role, 'active' AS status, is_verified, created_at FROM users ORDER BY created_at DESC";
    $result = $conn->query($sql);

    if ($result) {
        $users = [];
        while ($row = $result->fetch_assoc()) {
            $users[] = $row;
        }

        echo json_encode([
            "success" => true,
            "data" => $users
        ]);
    } else {
        throw new Exception($conn->error);
    }

} catch (Exception $e) {
    echo json_encode([
        "success" => false,
        "message" => "Failed to fetch users",
        "error" => $e->getMessage()
    ]);
}

$conn->close();
?>
