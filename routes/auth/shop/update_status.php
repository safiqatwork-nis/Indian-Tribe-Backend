         // $conn = Database::getConnection();

$product_id = isset($_POST['product_id']) ? intval($_POST['product_id']) : 0;
$status     = isset($_POST['status']) ? $_POST['status'] : '';

if ($product_id === 0 || ($status !== 'active' && $status !== 'inactive')) {
    echo json_encode(["success" => false, "message" => "Invalid input"]);
    exit;
}

$stmt = $conn->prepare("UPDATE products SET status = ? WHERE id = ?");
$stmt->bind_param("si", $status, $product_id);

if ($stmt->execute()) {
    echo json_encode(["success" => true, "message" => "Product status updated to $status"]);
} else {
    echo json_encode(["success" => false, "message" => "Error: " . $stmt->error]);
}

$stmt->close();
$conn->close();
};
