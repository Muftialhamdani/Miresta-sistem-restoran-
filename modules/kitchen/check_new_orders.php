<?php
session_start();
require_once '../../config/database.php';
require_once '../../includes/auth_check.php';

// Check if user has kitchen access
if (!in_array($_SESSION['role'], ['admin', 'kitchen'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

try {
    // Get current orders count and IDs
    $stmt = $pdo->query("
        SELECT o.id, o.status, o.order_time
        FROM orders o
        WHERE o.status IN ('pending', 'cooking')
        ORDER BY o.order_time ASC
    ");
    
    $orders = $stmt->fetchAll();
    
    // Count pending orders
    $pending_count = 0;
    $order_ids = [];
    
    foreach ($orders as $order) {
        $order_ids[] = (int)$order['id'];
        if ($order['status'] == 'pending') {
            $pending_count++;
        }
    }
    
    // Return data
    header('Content-Type: application/json');
    echo json_encode([
        'success' => true,
        'pending_count' => $pending_count,
        'total_orders' => count($orders),
        'order_ids' => $order_ids,
        'timestamp' => date('Y-m-d H:i:s')
    ]);
    
} catch (Exception $e) {
    header('Content-Type: application/json');
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>