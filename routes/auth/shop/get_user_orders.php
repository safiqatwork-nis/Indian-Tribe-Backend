<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

require_once __DIR__ . '/../../../config/cors.php';
require_once __DIR__ . '/../../../config/db.php';

header('Content-Type: application/json');

$user_id = $_GET['user_id'] ?? null;
if (empty($user_id)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'user_id is required.']);
    exit;
}

try {
    // Fetch orders along with their payment status
    $stmt = $conn->prepare("
        SELECT 
            o.id AS order_id, 
            o.total_amount, 
            o.status AS order_status, 
            o.payment_method, 
            o.created_at,
            p.payment_status,
            p.merchant_order_id,
            p.phonepe_transaction_id
        FROM orders o
        LEFT JOIN payments p ON o.id = p.order_id
        WHERE o.user_id = ?
        ORDER BY o.created_at DESC
    ");
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $ordersResult = $stmt->get_result();
    
    $orders = [];
    
    while ($order = $ordersResult->fetch_assoc()) {
        // Fetch order items with product details
        $itemsStmt = $conn->prepare("
            SELECT 
                oi.product_id, 
                oi.quantity, 
                oi.price, 
                p.name AS product_name,
                (SELECT image_path FROM product_images WHERE product_id = p.id LIMIT 1) AS product_image
            FROM order_items oi
            JOIN products p ON oi.product_id = p.id
            WHERE oi.order_id = ?
        ");
        $itemsStmt->bind_param('i', $order['order_id']);
        $itemsStmt->execute();
        $itemsResult = $itemsStmt->get_result();
        
        $items = [];
        while ($item = $itemsResult->fetch_assoc()) {
            $items[] = [
                'product_id' => $item['product_id'],
                'product_name' => $item['product_name'],
                'quantity' => $item['quantity'],
                'price' => (float)$item['price'],
                'image' => $item['product_image'] ?? 'assets/images/no-image.jpg'
            ];
        }
        $itemsStmt->close();
        
        $order['total_amount'] = (float)$order['total_amount'];
        $order['order_items'] = $items;
        $orders[] = $order;
    }
    
    $stmt->close();
    
    echo json_encode([
        'success' => true,
        'orders' => $orders
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to retrieve orders: ' . $e->getMessage()
    ]);
}
