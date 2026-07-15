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

/* ===============================
   DB CONNECTION
================================ */
require_once '../../../config/db.php';

if (!$conn) {
    echo json_encode([
        "success" => false,
        "message" => "Database connection failed"
    ]);
    exit;
}

/* ===============================
   METHOD CHECK
================================ */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode([
        "success" => false,
        "message" => "Invalid request method"
    ]);
    exit;
}

/* ===============================
   INPUTS
================================ */
$title   = trim($_POST['title'] ?? '');
$slug    = trim($_POST['slug'] ?? '');
$content = trim($_POST['content'] ?? '');
$edit    = $_POST['edit'] ?? '0';
$delete  = $_POST['delete'] ?? '0';
$id      = intval($_POST['id'] ?? 0);
$image_path = null;

/* ===============================
   DELETE MODE
================================ */
if ($delete === '1') {

    if ($id === 0) {
        echo json_encode(["success" => false, "message" => "Blog ID is required for deletion"]);
        exit;
    }

    $stmt = $conn->prepare("DELETE FROM blogs WHERE id = ?");
    $stmt->bind_param("i", $id);

    if ($stmt->execute()) {
        echo json_encode([
            "success" => $stmt->affected_rows > 0,
            "message" => $stmt->affected_rows > 0
                ? "Blog deleted successfully"
                : "Blog not found or already deleted"
        ]);
    } else {
        echo json_encode(["success" => false, "message" => "Delete failed"]);
    }

    $stmt->close();
    $conn->close();
    exit;
}

/* ===============================
   VALIDATION
================================ */
if ($title === '' || $slug === '' || $content === '') {
    echo json_encode([
        "success" => false,
        "message" => "title, slug, and content are required"
    ]);
    exit;
}

/* ===============================
   IMAGE UPLOAD
================================ */
if (!empty($_FILES['image']['name'])) {

    $upload_dir = __DIR__ . "/../../uploads/blogs/";
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }

    $image_name = time() . "_" . basename($_FILES['image']['name']);
    $target_path = $upload_dir . $image_name;

    if (move_uploaded_file($_FILES['image']['tmp_name'], $target_path)) {
        $image_path = $image_name;
    }
}

/* ===============================
   EDIT MODE
================================ */
if ($edit === '1') {

    if ($id === 0) {
        echo json_encode(["success" => false, "message" => "Blog ID is required for editing"]);
        exit;
    }

    if ($image_path) {
        $stmt = $conn->prepare(
            "UPDATE blogs SET title = ?, slug = ?, content = ?, image = ? WHERE id = ?"
        );
        $stmt->bind_param("ssssi", $title, $slug, $content, $image_path, $id);
    } else {
        $stmt = $conn->prepare(
            "UPDATE blogs SET title = ?, slug = ?, content = ? WHERE id = ?"
        );
        $stmt->bind_param("sssi", $title, $slug, $content, $id);
    }

    if ($stmt->execute()) {
        echo json_encode(["success" => true, "message" => "Blog updated successfully"]);
    } else {
        echo json_encode(["success" => false, "message" => "Update failed"]);
    }

} else {
    /* ===============================
       ADD MODE
    ================================ */
    $stmt = $conn->prepare(
        "INSERT INTO blogs (title, slug, content, image) VALUES (?, ?, ?, ?)"
    );
    $stmt->bind_param("ssss", $title, $slug, $content, $image_path);

    if ($stmt->execute()) {
        echo json_encode(["success" => true, "message" => "Blog added successfully"]);
    } else {
        echo json_encode(["success" => false, "message" => "Insert failed"]);
    }
}

$stmt->close();
$conn->close();
