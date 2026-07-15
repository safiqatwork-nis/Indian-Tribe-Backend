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

require_once "../../../config/db.php";

// ─── Read input (JSON and FormData) ──────────────────────────────────────────
$inputData = json_decode(file_get_contents("php://input"), true) ?: [];
$data = array_merge($inputData, $_POST);

$action = $data['action'] ?? 'insert';   // 'insert' | 'update_status' | 'delete'


// ═════════════════════════════════════════════════════════════════════════════
// ACTION: INSERT (Place a new order)
// ═════════════════════════════════════════════════════════════════════════════
if ($action === 'insert') {

    $user_id      = $data['user_id']      ?? null;
    $total_amount = $data['total_amount'] ?? 0;

    if (!$user_id) {
        echo json_encode(["success" => false, "message" => "Missing user_id"]);
        exit;
    }
    if ($total_amount <= 0) {
        echo json_encode(["success" => false, "message" => "Invalid total_amount: $total_amount"]);
        exit;
    }

    $conn->begin_transaction();

    try {
        // 1️⃣ INSERT INTO ORDERS
        $stmt = $conn->prepare("
            INSERT INTO orders (user_id, total_amount, status, created_at)
            VALUES (?, ?, 'Pending', NOW())
        ");
        $stmt->bind_param("id", $user_id, $total_amount);
        $stmt->execute();
        $order_id = $conn->insert_id;

        // 2️⃣ GET CART ITEMS
        $cartQuery = $conn->prepare("
            SELECT c.product_id, c.quantity, p.price, p.name as product_name
            FROM cart c
            JOIN products p ON c.product_id = p.id
            WHERE c.user_id = ?
        ");
        $cartQuery->bind_param("i", $user_id);
        $cartQuery->execute();
        $cartItems = $cartQuery->get_result();

        $items_for_response = [];
        if ($cartItems->num_rows === 0) {
            throw new Exception("Cart is empty");
        }

        // 3️⃣ INSERT INTO ORDER_ITEMS
        $itemStmt = $conn->prepare("
            INSERT INTO order_items (order_id, product_id, quantity, price)
            VALUES (?, ?, ?, ?)
        ");

        while ($item = $cartItems->fetch_assoc()) {
            $itemStmt->bind_param(
                "iiid",
                $order_id,
                $item['product_id'],
                $item['quantity'],
                $item['price']
            );
            $itemStmt->execute();
            $items_for_response[] = $item;
        }

        // 4️⃣ REDUCE STOCK for each ordered item
        $stockStmt = $conn->prepare("
            UPDATE products
            SET stock = GREATEST(0, stock - ?)
            WHERE id = ?
        ");
        foreach ($items_for_response as $item) {
            $stockStmt->bind_param("ii", $item['quantity'], $item['product_id']);
            $stockStmt->execute();
        }
        $stockStmt->close();

        // 5️⃣ CLEAR CART
        $clearCart = $conn->prepare("DELETE FROM cart WHERE user_id = ?");
        $clearCart->bind_param("i", $user_id);
        $clearCart->execute();

        $conn->commit();

        echo json_encode([
            "success"  => true,
            "message"  => "Order placed successfully",
            "order_id" => $order_id,
            "items"    => $items_for_response
        ]);

    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(["success" => false, "message" => $e->getMessage()]);
    }

// ═════════════════════════════════════════════════════════════════════════════
// ACTION: UPDATE STATUS
// ═════════════════════════════════════════════════════════════════════════════
} elseif ($action === 'update_status') {

    $order_id = intval($data['order_id'] ?? 0);
    $status   = $data['status'] ?? '';

    $allowedStatuses = ['Pending', 'Processing', 'Shipped', 'Delivered', 'Cancelled'];

    if (!$order_id) {
        echo json_encode(["success" => false, "message" => "Missing order_id"]);
        exit;
    }

    if (!in_array($status, $allowedStatuses)) {
        echo json_encode(["success" => false, "message" => "Invalid status: $status"]);
        exit;
    }

    $stmt = $conn->prepare("UPDATE orders SET status = ? WHERE id = ? OR order_id = ?");
    if (!$stmt) {
        echo json_encode(["success" => false, "message" => "DB error: " . $conn->error]);
        exit;
    }

    $stmt->bind_param("sii", $status, $order_id, $order_id);
    $stmt->execute();

    if ($stmt->affected_rows > 0) {
        echo json_encode([
            "success"  => true,
            "message"  => "Status updated to '$status'",
            "order_id" => $order_id,
            "status"   => $status
        ]);
    } else {
        echo json_encode([
            "success" => false,
            "message" => "No order found with ID $order_id, or status unchanged"
        ]);
    }

// ═════════════════════════════════════════════════════════════════════════════
// ACTION: DIRECT INSERT (Single Product - e.g., WhatsApp Buy Now)
// ═════════════════════════════════════════════════════════════════════════════
} elseif ($action === 'direct_insert') {

    $user_id      = $data['user_id']      ?? null;
    $product_id   = $data['product_id']   ?? null;
    $quantity     = intval($data['quantity'] ?? 1);
    $price        = floatval($data['price'] ?? 0);
    $total_amount = $price * $quantity;

    if (!$user_id) {
        echo json_encode(["success" => false, "message" => "Missing user_id for direct_insert"]);
        exit;
    }
    if (!$product_id) {
        echo json_encode(["success" => false, "message" => "Missing product_id for direct_insert"]);
        exit;
    }
    if ($total_amount <= 0) {
        echo json_encode(["success" => false, "message" => "Invalid total_amount for direct_insert: $total_amount (Price: $price, Qty: $quantity)"]);
        exit;
    }

    $conn->begin_transaction();

    try {
        // 1️⃣ INSERT INTO ORDERS
        $stmt = $conn->prepare("
            INSERT INTO orders (user_id, total_amount, status, created_at)
            VALUES (?, ?, 'WhatsApp Intent', NOW())
        ");
        $stmt->bind_param("id", $user_id, $total_amount);
        $stmt->execute();
        $order_id = $conn->insert_id;

        // 2️⃣ INSERT INTO ORDER_ITEMS
        $itemStmt = $conn->prepare("
            INSERT INTO order_items (order_id, product_id, quantity, price)
            VALUES (?, ?, ?, ?)
        ");
        $itemStmt->bind_param("iiid", $order_id, $product_id, $quantity, $price);
        $itemStmt->execute();

        $conn->commit();

        echo json_encode([
            "success"  => true,
            "message"  => "WhatsApp order intent recorded",
            "order_id" => $order_id
        ]);

    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(["success" => false, "message" => $e->getMessage()]);
    }

// ═════════════════════════════════════════════════════════════════════════════
// ACTION: DELETE
// ═════════════════════════════════════════════════════════════════════════════
} elseif ($action === 'delete') {

    $order_id = intval($data['order_id'] ?? 0);

    if (!$order_id) {
        echo json_encode(["success" => false, "message" => "Missing order_id"]);
        exit;
    }

    $conn->begin_transaction();

    try {
        // Delete order items first (foreign key constraint)
        $delItems = $conn->prepare("DELETE FROM order_items WHERE order_id = ?");
        $delItems->bind_param("i", $order_id);
        $delItems->execute();

        // Delete the order
        $delOrder = $conn->prepare("DELETE FROM orders WHERE id = ? OR order_id = ?");
        $delOrder->bind_param("ii", $order_id, $order_id);
        $delOrder->execute();

        if ($delOrder->affected_rows > 0) {
            $conn->commit();
            echo json_encode([
                "success"  => true,
                "message"  => "Order #$order_id deleted successfully",
                "order_id" => $order_id
            ]);
        } else {
            throw new Exception("No order found with ID $order_id");
        }

    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(["success" => false, "message" => $e->getMessage()]);
    }

// ═════════════════════════════════════════════════════════════════════════════
// UNKNOWN ACTION
// ═════════════════════════════════════════════════════════════════════════════
} else {
    echo json_encode([
        "success" => false,
        "message" => "Unknown action '$action'. Use: insert | update_status | delete"
    ]);
}

$conn->close();
