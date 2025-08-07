<?php
session_start();
require_once '../../config/database.php';
require_once '../../includes/auth_check.php';

if (!in_array($_SESSION['role'], ['admin', 'waiter', 'kitchen'])) {
    header("Location: ../dashboard/dashboard.php");
    exit();
}

// Function to reset order numbers for new day
function resetOrderNumbersIfNewDay($pdo) {
    try {
        // Check if we need to reset (if it's a new day)
        $stmt = $pdo->prepare("SELECT DATE(MAX(order_time)) as last_order_date FROM orders");
        $stmt->execute();
        $result = $stmt->fetch();
        
        $today = date('Y-m-d');
        $lastOrderDate = $result['last_order_date'];
        
        // If last order was not today, reset the auto increment
        if ($lastOrderDate && $lastOrderDate < $today) {
            // Get the highest order ID to reset properly
            $stmt = $pdo->prepare("SELECT MAX(id) as max_id FROM orders");
            $stmt->execute();
            $maxId = $stmt->fetch()['max_id'] ?? 0;
            
            // Reset auto increment to start from 1 for new day
            $newAutoIncrement = $maxId + 1;
            $stmt = $pdo->prepare("ALTER TABLE orders AUTO_INCREMENT = ?");
            $stmt->execute([$newAutoIncrement]);
            
            // Optional: Log the reset
            error_log("Order numbers reset for new day: " . $today);
        }
    } catch (Exception $e) {
        error_log("Error resetting order numbers: " . $e->getMessage());
    }
}

// Call the reset function
resetOrderNumbersIfNewDay($pdo);

// Handle manual reset
if (isset($_POST['manual_reset']) && $_SESSION['role'] == 'admin') {
    try {
        // Get current max ID
        $stmt = $pdo->prepare("SELECT MAX(id) as max_id FROM orders");
        $stmt->execute();
        $maxId = $stmt->fetch()['max_id'] ?? 0;
        
        // Set next auto increment to max_id + 1 (effectively resets daily numbering)
        $newAutoIncrement = $maxId + 1;
        $stmt = $pdo->prepare("ALTER TABLE orders AUTO_INCREMENT = ?");
        $stmt->execute([$newAutoIncrement]);
        
        // Add success message
        $_SESSION['reset_message'] = "Nomor order berhasil direset! Order selanjutnya akan dimulai dari nomor baru.";
        header("Location: Pesanan.php?success=" . urlencode($_SESSION['reset_message']));
        unset($_SESSION['reset_message']);
        exit();
    } catch (Exception $e) {
        header("Location: Pesanan.php?error=" . urlencode("Gagal mereset nomor order: " . $e->getMessage()));
        exit();
    }
}

// Get all orders with table and waiter info, showing daily order number
$stmt = $pdo->query("
    SELECT o.*, 
           t.table_number, 
           u.full_name as waiter_name,
           ROW_NUMBER() OVER (PARTITION BY DATE(o.order_time) ORDER BY o.id) as daily_order_number
    FROM orders o 
    JOIN tables t ON o.table_id = t.id 
    JOIN users u ON o.waiter_id = u.id 
    ORDER BY o.order_time DESC
");
$orders = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Pesanan - MIRESTA</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <script src="../../assets/js/refresh.js"></script>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body>
    <div class="dashboard">
        <nav class="sidebar">
            <h3>MIRESTA</h3>
            <ul>
                <li><a href="../dashboard/dashboard.php">🏠 Dashboard</a></li>
                <?php if ($_SESSION['role'] == 'admin' || $_SESSION['role'] == 'waiter'): ?>
                <li><a href="../tables/meja.php">🪑 Manajemen Meja</a></li>
                <li><a href="Pesanan.php">📝 Pesanan</a></li>
                <?php endif; ?>
                
                <?php if ($_SESSION['role'] == 'admin' || $_SESSION['role'] == 'kitchen'): ?>
                <li><a href="../kitchen/index.php">🍳 Dapur</a></li>
                <?php endif; ?>
                
                <?php if ($_SESSION['role'] == 'admin'): ?>
                <li><a href="../menu/index.php">📋 Menu</a></li>
                <li><a href="../reports/index.php">📊 Laporan</a></li>
                <?php endif; ?>
                
                <?php if ($_SESSION['role'] == 'admin' || $_SESSION['role'] == 'cashier'): ?>
                <li><a href="../cashier/index.php">💰 Kasir</a></li>
                <?php endif; ?>
                
                <li><a href="../auth/logout.php">🚪 Logout</a></li>
            </ul>
        </nav>
        
        <main class="content">
            <div class="page-header">
                <div class="header-content">
                    <h1><i class="fas fa-clipboard-list"></i> Manajemen Pesanan</h1>
                    <p class="header-subtitle">Kelola dan pantau status pesanan pelanggan</p>
                </div>
                <div class="header-stats">
                    <div class="stat-card">
                        <div class="stat-number"><?php echo count($orders); ?></div>
                        <div class="stat-label">Total Pesanan</div>
                    </div>
                    <?php if ($_SESSION['role'] == 'admin'): ?>
                    <div class="stat-card">
                        <div class="stat-number"><?php echo count(array_filter($orders, fn($o) => date('Y-m-d', strtotime($o['order_time'])) == date('Y-m-d'))); ?></div>
                        <div class="stat-label">Pesanan Hari Ini</div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <?php if (isset($_GET['success'])): ?>
            <div class="alert alert-success" id="success-alert">
                <i class="fas fa-check-circle"></i>
                <?php echo htmlspecialchars($_GET['success']); ?>
                <button type="button" class="close-alert" onclick="closeAlert()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <?php endif; ?>
            
            <?php if (isset($_GET['error'])): ?>
            <div class="alert alert-error" id="error-alert">
                <i class="fas fa-exclamation-circle"></i>
                <?php echo htmlspecialchars($_GET['error']); ?>
                <button type="button" class="close-alert" onclick="closeAlert()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <?php endif; ?>
            
            <!-- Admin Reset Controls - Fixed Layout -->
            <?php if ($_SESSION['role'] == 'admin'): ?>
            <div class="admin-controls-section">
                <div class="admin-controls">
                    <div class="control-header">
                        <h3><i class="fas fa-cogs"></i> Kontrol Admin</h3>
                        <p>Kelola sistem penomoran order</p>
                    </div>
                    <div class="control-actions">
                        <button onclick="showResetModal()" class="btn btn-warning">
                            <i class="fas fa-redo"></i>
                            Reset Nomor Order Manual
                        </button>
                        <div class="reset-info">
                            <i class="fas fa-info-circle"></i>
                            <span>Nomor order akan reset otomatis setiap hari baru</span>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Filter Section -->
            <div class="filter-section">
                <div class="filter-header">
                    <h3><i class="fas fa-filter"></i> Filter Pesanan</h3>
                </div>
                <div class="filter-tabs">
                    <button class="filter-tab active" onclick="filterOrders('all')">
                        <i class="fas fa-list"></i>
                        <span>Semua</span>
                        <div class="tab-count"><?php echo count($orders); ?></div>
                    </button>
                    <button class="filter-tab" onclick="filterOrders('pending')">
                        <i class="fas fa-clock"></i>
                        <span>Pending</span>
                        <div class="tab-count"><?php echo count(array_filter($orders, fn($o) => $o['status'] == 'pending')); ?></div>
                    </button>
                    <button class="filter-tab" onclick="filterOrders('cooking')">
                        <i class="fas fa-fire"></i>
                        <span>Masak</span>
                        <div class="tab-count"><?php echo count(array_filter($orders, fn($o) => $o['status'] == 'cooking')); ?></div>
                    </button>
                    <button class="filter-tab" onclick="filterOrders('ready')">
                        <i class="fas fa-bell"></i>
                        <span>Siap</span>
                        <div class="tab-count"><?php echo count(array_filter($orders, fn($o) => $o['status'] == 'ready')); ?></div>
                    </button>
                    <button class="filter-tab" onclick="filterOrders('served')">
                        <i class="fas fa-check"></i>
                        <span>Disajikan</span>
                        <div class="tab-count"><?php echo count(array_filter($orders, fn($o) => $o['status'] == 'served')); ?></div>
                    </button>
                    <button class="filter-tab" onclick="filterOrders('paid')">
                        <i class="fas fa-money-bill-wave"></i>
                        <span>Dibayar</span>
                        <div class="tab-count"><?php echo count(array_filter($orders, fn($o) => $o['status'] == 'paid')); ?></div>
                    </button>
                </div>
            </div>
            
            <?php if (empty($orders)): ?>
                <div class="no-orders">
                    <div class="no-orders-icon">
                        <i class="fas fa-clipboard-list"></i>
                    </div>
                    <h3>Belum ada pesanan</h3>
                    <p>Pesanan akan muncul di sini setelah pelanggan melakukan pemesanan</p>
                </div>
            <?php else: ?>
                <div class="orders-grid">
                    <?php foreach ($orders as $order): ?>
                        <div class="order-card <?php echo $order['status']; ?>" data-status="<?php echo $order['status']; ?>">
                            <div class="order-header">
                                <div class="order-title">
                                    <h3>
                                        <i class="fas fa-receipt"></i> 
                                        Order #<?php echo $order['daily_order_number']; ?>
                                        <span class="order-date"><?php echo date('d/m', strtotime($order['order_time'])); ?></span>
                                    </h3>
                                    <div class="order-time">
                                        <i class="fas fa-clock"></i>
                                        <?php echo date('H:i', strtotime($order['order_time'])); ?>
                                    </div>
                                </div>
                                <div class="table-info">
                                    <i class="fas fa-chair"></i>
                                     <?php echo $order['table_number']; ?>
                                </div>
                            </div>
                            
                            <div class="order-status">
                                <div class="status-badge <?php echo $order['status']; ?>">
                                    <?php 
                                    $status_icons = [
                                        'pending' => 'fas fa-clock',
                                        'cooking' => 'fas fa-fire',
                                        'ready' => 'fas fa-bell',
                                        'served' => 'fas fa-check',
                                        'paid' => 'fas fa-money-bill-wave'
                                    ];
                                    $status_text = [
                                        'pending' => 'Pending',
                                        'cooking' => 'Sedang Dimasak',
                                        'ready' => 'Siap Disajikan',
                                        'served' => 'Sudah Disajikan',
                                        'paid' => 'Sudah Dibayar'
                                    ];
                                    ?>
                                    <i class="<?php echo $status_icons[$order['status']] ?? 'fas fa-info'; ?>"></i>
                                    <?php echo $status_text[$order['status']] ?? ucfirst($order['status']); ?>
                                </div>
                            </div>
                            
                            <div class="order-details">
                                <div class="detail-item">
                                    <i class="fas fa-user-tie"></i>
                                    <span><strong>Pelayan:</strong> <?php echo $order['waiter_name']; ?></span>
                                </div>
                                <div class="detail-item">
                                    <i class="fas fa-calendar-alt"></i>
                                    <span><strong>Waktu:</strong> <?php echo date('d/m/Y H:i', strtotime($order['order_time'])); ?></span>
                                </div>
                                <div class="detail-item total-amount">
                                    <i class="fas fa-money-bill-wave"></i>
                                    <span><strong>Total:</strong> Rp <?php echo number_format($order['total_amount'], 0, ',', '.'); ?></span>
                                </div>
                            </div>
                            
                            <div class="order-actions">
                                <a href="detail.php?id=<?php echo $order['id']; ?>" class="btn-detail">
                                    <i class="fas fa-eye"></i>
                                    Detail
                                </a>
                                
                                <?php if ($_SESSION['role'] == 'kitchen' && $order['status'] == 'pending'): ?>
                                    <a href="update_status.php?id=<?php echo $order['id']; ?>&status=cooking" 
                                       class="btn-action cooking">
                                        <i class="fas fa-play"></i>
                                        Mulai Masak
                                    </a>
                                <?php elseif ($_SESSION['role'] == 'kitchen' && $order['status'] == 'cooking'): ?>
                                    <a href="update_status.php?id=<?php echo $order['id']; ?>&status=ready" 
                                       class="btn-action ready">
                                        <i class="fas fa-check"></i>
                                        Selesai
                                    </a>
                                <?php elseif ($_SESSION['role'] == 'waiter' && $order['status'] == 'ready'): ?>
                                    <a href="update_status.php?id=<?php echo $order['id']; ?>&status=served" 
                                       class="btn-action served">
                                        <i class="fas fa-utensils"></i>
                                        Sudah Disajikan
                                    </a>
                                <?php elseif ($order['status'] == 'paid' && ($_SESSION['role'] == 'admin' || $_SESSION['role'] == 'waiter')): ?>
                                    <button onclick="deleteOrder(<?php echo $order['id']; ?>)" 
                                            class="btn-action delete">
                                        <i class="fas fa-trash"></i>
                                        Hapus
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            
            <!-- Action Buttons Section -->
            <?php if ($_SESSION['role'] == 'waiter' || $_SESSION['role'] == 'admin'): ?>
            <div class="admin-actions">
                <div class="action-header">
                    <h3><i class="fas fa-plus-circle"></i> Tindakan</h3>
                    <p>Buat pesanan baru atau kelola pesanan yang ada</p>
                </div>
                <div class="action-buttons">
                    <a href="create.php" class="btn btn-primary">
                        <i class="fas fa-plus"></i>
                        Buat Pesanan Baru
                    </a>
                </div>
            </div>
            <?php endif; ?>
        </main>
    </div>
    
    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-exclamation-triangle"></i> Konfirmasi Hapus</h3>
                <span class="close" onclick="closeDeleteModal()">&times;</span>
            </div>
            <div class="modal-body">
                <p>Apakah Anda yakin ingin menghapus pesanan ini?</p>
                <p class="warning-text">
                    <i class="fas fa-warning"></i>
                    Tindakan ini tidak dapat dibatalkan!
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeDeleteModal()">
                    <i class="fas fa-times"></i> Batal
                </button>
                <button type="button" class="btn btn-danger" onclick="confirmDelete()">
                    <i class="fas fa-trash"></i> Hapus
                </button>
            </div>
        </div>
    </div>
    
    <!-- Reset Order Number Modal -->
    <?php if ($_SESSION['role'] == 'admin'): ?>
    <div id="resetModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-redo"></i> Reset Nomor Order</h3>
                <span class="close" onclick="closeResetModal()">&times;</span>
            </div>
            <div class="modal-body">
                <p>Apakah Anda yakin ingin mereset nomor order?</p>
                <p class="info-text">
                    <i class="fas fa-info-circle"></i>
                    Nomor order akan direset dan pesanan baru akan dimulai dari nomor 1 lagi.
                </p>
                <p class="warning-text">
                    <i class="fas fa-exclamation-triangle"></i>
                    Pastikan ini diperlukan karena akan mempengaruhi sistem penomoran!
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeResetModal()">
                    <i class="fas fa-times"></i> Batal
                </button>
                <form method="POST" style="display: inline;">
                    <button type="submit" name="manual_reset" class="btn btn-warning">
                        <i class="fas fa-redo"></i> Reset Sekarang
                    </button>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <script>
        let orderToDelete = null;
        
        // Function to show delete confirmation modal
        function deleteOrder(orderId) {
            orderToDelete = orderId;
            document.getElementById('deleteModal').style.display = 'block';
        }
        
        // Function to close delete modal
        function closeDeleteModal() {
            document.getElementById('deleteModal').style.display = 'none';
            orderToDelete = null;
        }
        
        // Function to show reset modal
        function showResetModal() {
            document.getElementById('resetModal').style.display = 'block';
        }
        
        // Function to close reset modal
        function closeResetModal() {
            document.getElementById('resetModal').style.display = 'none';
        }
        
        // Function to confirm deletion
        function confirmDelete() {
            if (orderToDelete) {
                // Show loading state
                const deleteBtn = document.querySelector('.btn-danger');
                deleteBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menghapus...';
                deleteBtn.disabled = true;
                
                // Redirect to delete script
                window.location.href = 'delete_order.php?id=' + orderToDelete;
            }
        }
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const deleteModal = document.getElementById('deleteModal');
            const resetModal = document.getElementById('resetModal');
            
            if (event.target == deleteModal) {
                closeDeleteModal();
            }
            if (event.target == resetModal) {
                closeResetModal();
            }
        }
        
        // Function to close alert and clear URL
        function closeAlert() {
            const alert = document.getElementById('success-alert') || document.getElementById('error-alert');
            if (alert) {
                alert.style.opacity = '0';
                alert.style.transform = 'translateY(-10px)';
                setTimeout(() => {
                    alert.style.display = 'none';
                    clearURLParameters();
                }, 300);
            }
        }
        
        // Clear URL parameters without page reload
        function clearURLParameters() {
            if (window.location.search) {
                window.history.replaceState({}, document.title, window.location.pathname);
            }
        }
        
        // Auto-hide success alert after 5 seconds
        document.addEventListener('DOMContentLoaded', function() {
            const successAlert = document.getElementById('success-alert');
            const errorAlert = document.getElementById('error-alert');
            
            [successAlert, errorAlert].forEach(alert => {
                if (alert) {
                    setTimeout(() => {
                        closeAlert();
                    }, 5000);
                    
                    alert.style.opacity = '0';
                    alert.style.transform = 'translateY(-10px)';
                    setTimeout(() => {
                        alert.style.transition = 'all 0.3s ease';
                        alert.style.opacity = '1';
                        alert.style.transform = 'translateY(0)';
                    }, 100);
                }
            });
        });
        
        function filterOrders(status) {
            const cards = document.querySelectorAll('.order-card');
            const tabs = document.querySelectorAll('.filter-tab');
            
            // Update active tab
            tabs.forEach(tab => tab.classList.remove('active'));
            event.target.closest('.filter-tab').classList.add('active');
            
            // Filter cards with animation
            cards.forEach(card => {
                if (status === 'all' || card.dataset.status === status) {
                    card.style.display = 'block';
                    setTimeout(() => {
                        card.style.opacity = '1';
                        card.style.transform = 'translateY(0)';
                    }, 50);
                } else {
                    card.style.opacity = '0';
                    card.style.transform = 'translateY(-10px)';
                    setTimeout(() => {
                        card.style.display = 'none';
                    }, 300);
                }
            });
        }
        
        // Add loading state before refresh
        function showLoadingState() {
            const cards = document.querySelectorAll('.order-card');
            cards.forEach(card => card.classList.add('loading'));
        }
        
        // Auto refresh every 30 seconds with loading animation
        setInterval(function() {
            showLoadingState();
            setTimeout(() => {
                location.reload();
            }, 1000);
        }, 30000);
        
        // Initialize animations on page load
        document.addEventListener('DOMContentLoaded', function() {
            const cards = document.querySelectorAll('.order-card');
            cards.forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                setTimeout(() => {
                    card.style.transition = 'all 0.5s ease';
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, index * 100);
            });
        });
    </script>
    
    <style>
        /* Base styling improvements */
        .content {
            padding: 20px;
            max-width: 100%;
            overflow-x: hidden;
        }
        
        /* Alert styling */
        .alert {
            position: relative;
            padding: 15px 50px 15px 15px;
            margin-bottom: 20px;
            border: 1px solid transparent;
            border-radius: 8px;
            transition: all 0.3s ease;
        }
        
        .alert-success {
            color: #155724;
            background-color: #d4edda;
            border-color: #c3e6cb;
        }
        
        .alert-error {
            color: #721c24;
            background-color: #f8d7da;
            border-color: #f5c6cb;
        }
        
        .close-alert {
            position: absolute;
            top: 50%;
            right: 15px;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: inherit;
            cursor: pointer;
            padding: 5px;
            border-radius: 50%;
            transition: all 0.2s ease;
        }
        
        .close-alert:hover {
            background-color: rgba(0, 0, 0, 0.1);
            transform: translateY(-50%) scale(1.1);
        }
        
        /* Admin Controls Section - Fixed */
        .admin-controls-section {
            margin-bottom: 25px;
            width: 100%;
        }
        
        .admin-controls {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-radius: 12px;
            padding: 20px;
            border: 1px solid #dee2e6;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            width: 100%;
            box-sizing: border-box;
        }
        
        .control-header {
            margin-bottom: 15px;
        }
        
        .control-header h3 {
            color: #495057;
            margin: 0 0 5px 0;
            font-size: 18px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .control-header p {
            color: #6c757d;
            margin: 0;
            font-size: 14px;
        }
        
        .control-actions {
            display: flex;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }
        
        .reset-info {
            display: flex;
            align-items: center;
            gap: 8px;
            color: #6c757d;
            font-size: 14px;
            background: rgba(255, 255, 255, 0.8);
            padding: 10px 15px;
            border-radius: 8px;
            border: 1px solid rgba(23, 162, 184, 0.2);
        }
        
        .reset-info i {
            color: #17a2b8;
        }
        
        /* Filter Section */
        .filter-section {
            margin-bottom: 25px;
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
        
        .filter-header h3 {
            color: #333;
            margin: 0 0 15px 0;
            font-size: 18px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .filter-tabs {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            justify-content: center;
        }
        
        .filter-tab {
            background: white;
            border: 2px solid #e9ecef;
            border-radius: 10px;
            padding: 12px 16px;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
            font-weight: 500;
            min-width: 120px;
            justify-content: center;
        }
        
        .filter-tab:hover {
            border-color: #007bff;
            background-color: #f8f9ff;
            transform: translateY(-2px);
        }
        
        .filter-tab.active {
            background-color: #007bff;
            color: white;
            border-color: #007bff;
        }
        
        .filter-tab i {
            font-size: 14px;
        }
        
        .tab-count {
            background-color: rgba(0, 0, 0, 0.1);
            color: inherit;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: bold;
            min-width: 20px;
            text-align: center;
        }
        
        .filter-tab.active .tab-count {
            background-color: rgba(255, 255, 255, 0.3);
            color: white;
        }
        
        /* Button Styling */
        .btn {
            padding: 12px 20px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 500;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
            text-align: center;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.15);
        }
        
        .btn-primary {
            background-color: #007bff;
            color: white;
        }
        
        .btn-primary:hover {
            background-color: #0056b3;
        }
        
        .btn-warning {
            background-color: #ffc107;
            color: #212529;
        }
        
        .btn-warning:hover {
            background-color: #e0a800;
        }
        
        .btn-secondary {
            background-color: #6c757d;
            color: white;
        }
        
        .btn-secondary:hover {
            background-color: #545b62;
        }
        
        .btn-danger {
            background-color: #dc3545;
            color: white;
        }
        
        .btn-danger:hover {
            background-color: #c82333;
        }
        
        /* Orders Grid */
        .orders-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .order-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            border-left: 4px solid #e9ecef;
            position: relative;
            overflow: hidden;
        }
        
        .order-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }
        
        .order-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(45deg, #007bff, #0056b3);
            transform: scaleX(0);
            transition: transform 0.3s ease;
        }
        
        .order-card:hover::before {
            transform: scaleX(1);
        }
        
        /* Status-based styling */
        .order-card.pending {
            border-left-color: #ffc107;
        }
        
        .order-card.cooking {
            border-left-color: #fd7e14;
        }
        
        .order-card.ready {
            border-left-color: #28a745;
        }
        
        .order-card.served {
            border-left-color: #17a2b8;
        }
        
        .order-card.paid {
            border-left-color: #6f42c1;
        }
        
        .order-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 15px;
        }
        
        .order-title h3 {
            color: #333;
            margin: 0;
            font-size: 18px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .order-date {
            background: #f8f9fa;
            color: #6c757d;
            padding: 4px 8px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: normal;
        }
        
        .order-time {
            color: #6c757d;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 5px;
            margin-top: 5px;
        }
        
        .table-info {
            background: #e9ecef;
            color: #495057;
            padding: 8px 12px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .order-status {
            margin-bottom: 15px;
        }
        
        .status-badge {
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .status-badge.pending {
            background-color: #fff3cd;
            color: #856404;
        }
        
        .status-badge.cooking {
            background-color: #ffeaa7;
            color: #d63031;
        }
        
        .status-badge.ready {
            background-color: #d4edda;
            color: #155724;
        }
        
        .status-badge.served {
            background-color: #cce7ff;
            color: #004085;
        }
        
        .status-badge.paid {
            background-color: #e2e3ff;
            color: #383d41;
        }
        
        .order-details {
            margin-bottom: 20px;
        }
        
        .detail-item {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 8px;
            font-size: 14px;
            color: #495057;
        }
        
        .detail-item i {
            color: #007bff;
            width: 16px;
            text-align: center;
        }
        
        .total-amount {
            background: #f8f9fa;
            padding: 12px;
            border-radius: 8px;
            margin-top: 10px;
            font-weight: 600;
            color: #28a745;
        }
        
        .total-amount i {
            color: #28a745;
        }
        
        .order-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        
        .btn-detail {
            background: #f8f9fa;
            color: #495057;
            padding: 8px 16px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 6px;
            transition: all 0.3s ease;
            border: 1px solid #dee2e6;
        }
        
        .btn-detail:hover {
            background: #e9ecef;
            border-color: #adb5bd;
            transform: translateY(-1px);
        }
        
        .btn-action {
            padding: 8px 16px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 6px;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
        }
        
        .btn-action:hover {
            transform: translateY(-1px);
        }
        
        .btn-action.cooking {
            background: #fd7e14;
            color: white;
        }
        
        .btn-action.cooking:hover {
            background: #e8610e;
        }
        
        .btn-action.ready {
            background: #28a745;
            color: white;
        }
        
        .btn-action.ready:hover {
            background: #218838;
        }
        
        .btn-action.served {
            background: #17a2b8;
            color: white;
        }
        
        .btn-action.served:hover {
            background: #138496;
        }
        
        .btn-action.delete {
            background: #dc3545;
            color: white;
        }
        
        .btn-action.delete:hover {
            background: #c82333;
        }
        
        /* No Orders State */
        .no-orders {
            text-align: center;
            padding: 60px 20px;
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
        
        .no-orders-icon {
            font-size: 64px;
            color: #dee2e6;
            margin-bottom: 20px;
        }
        
        .no-orders h3 {
            color: #6c757d;
            margin: 0 0 10px 0;
            font-size: 24px;
        }
        
        .no-orders p {
            color: #adb5bd;
            margin: 0;
            font-size: 16px;
        }
        
        /* Admin Actions */
        .admin-actions {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            margin-top: 30px;
        }
        
        .action-header h3 {
            color: #333;
            margin: 0 0 5px 0;
            font-size: 18px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .action-header p {
            color: #6c757d;
            margin: 0 0 15px 0;
            font-size: 14px;
        }
        
        .action-buttons {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
        }
        
        /* Modal Styling */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(5px);
        }
        
        .modal-content {
            background-color: white;
            margin: 5% auto;
            padding: 0;
            border-radius: 12px;
            width: 90%;
            max-width: 500px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
            animation: modalSlideIn 0.3s ease-out;
        }
        
        @keyframes modalSlideIn {
            from {
                opacity: 0;
                transform: translateY(-50px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .modal-header {
            padding: 20px;
            border-bottom: 1px solid #dee2e6;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .modal-header h3 {
            margin: 0;
            color: #333;
            font-size: 18px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .close {
            color: #adb5bd;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            transition: color 0.3s ease;
        }
        
        .close:hover {
            color: #495057;
        }
        
        .modal-body {
            padding: 20px;
        }
        
        .modal-body p {
            margin: 0 0 10px 0;
            color: #495057;
            font-size: 16px;
        }
        
        .warning-text {
            color: #856404;
            background-color: #fff3cd;
            padding: 10px 15px;
            border-radius: 6px;
            border-left: 4px solid #ffc107;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .info-text {
            color: #0c5460;
            background-color: #d1ecf1;
            padding: 10px 15px;
            border-radius: 6px;
            border-left: 4px solid #17a2b8;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 10px;
        }
        
        .modal-footer {
            padding: 20px;
            border-top: 1px solid #dee2e6;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }
        
        /* Page Header */
        .page-header {
            background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);
            color: white;
            padding: 30px;
            border-radius: 12px;
            margin-bottom: 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
        }
        
        .header-content h1 {
            margin: 0 0 5px 0;
            font-size: 28px;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .header-subtitle {
            margin: 0;
            font-size: 16px;
            opacity: 0.9;
        }
        
        .header-stats {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
        }
        
        .stat-card {
            background: rgba(255, 255, 255, 0.1);
            padding: 15px 20px;
            border-radius: 10px;
            text-align: center;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        
        .stat-number {
            font-size: 24px;
            font-weight: bold;
            margin-bottom: 5px;
        }
        
        .stat-label {
            font-size: 14px;
            opacity: 0.9;
        }
        
        /* Loading Animation */
        .order-card.loading {
            opacity: 0.6;
            pointer-events: none;
        }
        
        .order-card.loading::after {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 20px;
            height: 20px;
            margin: -10px 0 0 -10px;
            border: 2px solid #f3f3f3;
            border-top: 2px solid #007bff;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        /* Responsive Design */
        @media (max-width: 768px) {
            .content {
                padding: 15px;
            }
            
            .orders-grid {
                grid-template-columns: 1fr;
                gap: 15px;
            }
            
            .page-header {
                flex-direction: column;
                text-align: center;
            }
            
            .header-stats {
                justify-content: center;
            }
            
            .filter-tabs {
                flex-direction: column;
                align-items: center;
            }
            
            .filter-tab {
                width: 100%;
                max-width: 300px;
            }
            
            .control-actions {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .order-actions {
                justify-content: center;
            }
            
            .modal-content {
                width: 95%;
                margin: 10% auto;
            }
        }
        
        @media (max-width: 480px) {
            .order-card {
                padding: 15px;
            }
            
            .order-header {
                flex-direction: column;
                gap: 10px;
            }
            
            .table-info {
                align-self: flex-start;
            }
            
            .btn, .btn-action, .btn-detail {
                font-size: 12px;
                padding: 6px 12px;
            }
        }
    </style>
</body>
</html>