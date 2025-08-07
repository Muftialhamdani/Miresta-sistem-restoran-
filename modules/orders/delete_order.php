<?php
session_start();
require_once '../../config/database.php';
require_once '../../includes/auth_check.php';

// Check if user has permission to delete orders
if (!in_array($_SESSION['role'], ['admin', 'waiter'])) {
    header("Location: ../dashboard/dashboard.php");
    exit();
}

// Check if order ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: Pesanan.php?error=ID pesanan tidak valid");
    exit();
}

$order_id = (int)$_GET['id'];

try {
    // Start transaction
    $pdo->beginTransaction();
    
    // Check if order exists and is paid
    $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
    $stmt->execute([$order_id]);
    $order = $stmt->fetch();
    
    if (!$order) {
        throw new Exception("Pesanan tidak ditemukan");
    }
    
    if ($order['status'] !== 'paid') {
        throw new Exception("Hanya pesanan yang sudah dibayar yang dapat dihapus");
    }
    
    // Delete related records in correct order (foreign key constraints)
    
    // 1. Delete payments first
    $stmt = $pdo->prepare("DELETE FROM payments WHERE order_id = ?");
    $stmt->execute([$order_id]);
    
    // 2. Delete order items
    $stmt = $pdo->prepare("DELETE FROM order_items WHERE order_id = ?");
    $stmt->execute([$order_id]);
    
    // 3. Delete any other related records if exists
    // Check if there are other tables referencing orders
    $other_tables = ['order_modifications', 'order_notes', 'order_history'];
    foreach ($other_tables as $table) {
        try {
            $stmt = $pdo->prepare("DELETE FROM $table WHERE order_id = ?");
            $stmt->execute([$order_id]);
        } catch (PDOException $e) {
            // Table might not exist, continue
            continue;
        }
    }
    
    // 4. Finally delete the order
    $stmt = $pdo->prepare("DELETE FROM orders WHERE id = ?");
    $stmt->execute([$order_id]);
    
    // Update table status to available if needed
    $stmt = $pdo->prepare("UPDATE tables SET status = 'available' WHERE id = ? AND status != 'available'");
    $stmt->execute([$order['table_id']]);
    
    // Store order info for logging before commit
    $order_info = [
        'id' => $order_id,
        'total_amount' => $order['total_amount']
    ];
    
    // Commit transaction
    $pdo->commit();
    
    // Log the deletion AFTER commit (in separate try-catch to avoid rollback issues)
    try {
        $log_stmt = $pdo->prepare("
            INSERT INTO activity_logs (user_id, action, description, created_at) 
            VALUES (?, 'delete_order', ?, NOW())
        ");
        $log_stmt->execute([
            $_SESSION['user_id'], 
            "Menghapus pesanan #" . $order_info['id'] . " (Total: Rp " . number_format($order_info['total_amount'], 0, ',', '.') . ")"
        ]);
    } catch (Exception $log_error) {
        // Log error but don't stop execution since main operation succeeded
        error_log("Error logging order deletion: " . $log_error->getMessage());
    }
    
    header("Location: Pesanan.php?success=Pesanan #$order_id berhasil dihapus");
    exit();
    
} catch (Exception $e) {
    // Rollback transaction on error (only if transaction is active)
    if ($pdo->inTransaction()) {
        $pdo->rollback();
    }
    
    // Log the error
    error_log("Error deleting order $order_id: " . $e->getMessage());
    
    header("Location: Pesanan.php?error=" . urlencode($e->getMessage()));
    exit();
}
?>