<?php
session_start();
require_once '../../config/database.php';
require_once '../../includes/auth_check.php';

// Check if user has permission to update order status
if (!in_array($_SESSION['role'], ['admin', 'waiter', 'kitchen', 'cashier'])) {
    header("Location: ../dashboard/dashboard.php");
    exit();
}

// Validate input parameters
if (!isset($_GET['id']) || !isset($_GET['status']) || !is_numeric($_GET['id'])) {
    header("Location: Pesanan.php?error=Parameter tidak valid");
    exit();
}

$order_id = $_GET['id'];
$new_status = $_GET['status'];
$redirect = $_GET['redirect'] ?? 'list'; // 'list' or 'detail'

// Validate status value
$valid_statuses = ['pending', 'cooking', 'ready', 'served', 'paid', 'cancelled'];
if (!in_array($new_status, $valid_statuses)) {
    $redirect_url = ($redirect == 'detail') ? "detail.php?id=$order_id&error=Status tidak valid" : "Pesanan.php?error=Status tidak valid";
    header("Location: $redirect_url");
    exit();
}

// Check if order exists
$stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
$stmt->execute([$order_id]);
$order = $stmt->fetch();

if (!$order) {
    $redirect_url = ($redirect == 'detail') ? "Pesanan.php?error=Pesanan tidak ditemukan" : "Pesanan.php?error=Pesanan tidak ditemukan";
    header("Location: $redirect_url");
    exit();
}

// Check role permissions for status changes
$current_status = $order['status'];
$user_role = $_SESSION['role'];

// Define allowed status transitions per role
$allowed_transitions = [
    'admin' => ['pending', 'cooking', 'ready', 'served', 'paid', 'cancelled'], // Admin can change to any status
    'kitchen' => [
        'pending' => ['cooking'],
        'cooking' => ['ready']
    ],
    'waiter' => [
        'ready' => ['served']
    ],
    'cashier' => [
        'served' => ['paid']
    ]
];

// Validate if user can make this status change
$can_update = false;

if ($user_role == 'admin') {
    $can_update = true;
} else {
    if (isset($allowed_transitions[$user_role])) {
        if (is_array($allowed_transitions[$user_role])) {
            // For non-admin roles, check specific transitions
            if (isset($allowed_transitions[$user_role][$current_status])) {
                $can_update = in_array($new_status, $allowed_transitions[$user_role][$current_status]);
            }
        }
    }
}

if (!$can_update) {
    $error_message = "Anda tidak memiliki izin untuk mengubah status dari '$current_status' ke '$new_status'";
    $redirect_url = ($redirect == 'detail') ? "detail.php?id=$order_id&error=" . urlencode($error_message) : "Pesanan.php?error=" . urlencode($error_message);
    header("Location: $redirect_url");
    exit();
}

try {
    // Update order status
    $stmt = $pdo->prepare("UPDATE orders SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
    $stmt->execute([$new_status, $order_id]);
    
    // Create status change log (optional - if you have a logs table)
    /*
    $stmt = $pdo->prepare("
        INSERT INTO order_status_logs (order_id, old_status, new_status, changed_by, changed_at) 
        VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)
    ");
    $stmt->execute([$order_id, $current_status, $new_status, $_SESSION['user_id']]);
    */
    
    // Prepare success message
    $status_messages = [
        'pending' => 'Pesanan dikembalikan ke status pending',
        'cooking' => 'Pesanan mulai dimasak',
        'ready' => 'Pesanan sudah siap disajikan',
        'served' => 'Pesanan sudah disajikan',
        'paid' => 'Pesanan sudah dibayar',
        'cancelled' => 'Pesanan dibatalkan'
    ];
    
    $success_message = $status_messages[$new_status] ?? "Status pesanan berhasil diperbarui";
    
    // Redirect based on redirect parameter
    if ($redirect == 'detail') {
        header("Location: detail.php?id=$order_id&success=" . urlencode($success_message));
    } else {
        header("Location: Pesanan.php?success=" . urlencode($success_message));
    }
    exit();
    
} catch (PDOException $e) {
    error_log("Error updating order status: " . $e->getMessage());
    $error_message = "Terjadi kesalahan saat memperbarui status pesanan";
    
    $redirect_url = ($redirect == 'detail') ? "detail.php?id=$order_id&error=" . urlencode($error_message) : "Pesanan.php?error=" . urlencode($error_message);
    header("Location: $redirect_url");
    exit();
}
?>