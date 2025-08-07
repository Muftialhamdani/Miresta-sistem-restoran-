<?php
session_start();
require_once '../../config/database.php';

// Pastikan hanya admin atau kitchen yang boleh ubah status
if (!in_array($_SESSION['role'], ['admin', 'kitchen'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Cek data POST
if (!isset($_POST['order_id']) || !isset($_POST['status'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid data']);
    exit;
}

$order_id = intval($_POST['order_id']);
$status = $_POST['status'];

// Validasi status yang boleh diubah
$allowed_statuses = ['pending', 'cooking', 'ready'];
if (!in_array($status, $allowed_statuses)) {
    echo json_encode(['success' => false, 'message' => 'Status tidak valid']);
    exit;
}

try {
    $stmt = $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?");
    $stmt->execute([$status, $order_id]);

    if ($stmt->rowCount()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Tidak ada yang diubah atau ID tidak ditemukan']);
    }
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}
