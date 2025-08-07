<?php
session_start();
require_once '../../config/database.php';
require_once '../../includes/auth_check.php';

if (!in_array($_SESSION['role'], ['admin', 'waiter', 'kitchen', 'cashier'])) {
    header("Location: ../dashboard/dashboard.php");
    exit();
}

// Get order ID from URL
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: Pesanan.php?error=ID pesanan tidak valid");
    exit();
}

$order_id = $_GET['id'];

// PENDEKATAN BARU: Ambil order dulu, lalu hitung daily_order_number secara terpisah
$stmt = $pdo->prepare("
    SELECT o.*, t.table_number, u.full_name as waiter_name
    FROM orders o 
    JOIN tables t ON o.table_id = t.id 
    JOIN users u ON o.waiter_id = u.id 
    WHERE o.id = ?
");
$stmt->execute([$order_id]);
$order = $stmt->fetch();

if (!$order) {
    header("Location: Pesanan.php?error=Pesanan tidak ditemukan");
    exit();
}

// Hitung daily_order_number dengan cara yang sama seperti di Pesanan.php
$stmt = $pdo->prepare("
    SELECT COUNT(*) + 1 as daily_order_number
    FROM orders 
    WHERE DATE(order_time) = DATE(?) 
    AND id < ?
");
$stmt->execute([$order['order_time'], $order['id']]);
$daily_number = $stmt->fetch()['daily_order_number'];

// Tambahkan daily_order_number ke array order
$order['daily_order_number'] = $daily_number;

// Get order items
$stmt = $pdo->prepare("
    SELECT order_items.*, m.name as menu_name, m.price as menu_price
    FROM order_items order_items 
    JOIN menu_items m ON order_items.menu_item_id = m.id 
    WHERE order_items.order_id = ?
");
$stmt->execute([$order_id]);
$order_items = $stmt->fetchAll();

// DEBUG: Uncomment baris ini untuk debug
// echo "<!-- DEBUG: Order ID: " . $order['id'] . ", Daily Number: " . $order['daily_order_number'] . ", Date: " . $order['order_time'] . " -->";
?>
<!DOCTYPE html>
<html>
<head>
    <title>Detail Pesanan #<?php echo $order['daily_order_number']; ?> - MIRESTA</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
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
                    <div class="breadcrumb">
                        <a href="Pesanan.php"><i class="fas fa-arrow-left"></i> Kembali ke Pesanan</a>
                    </div>
                    <h1><i class="fas fa-receipt"></i> Detail Pesanan #<?php echo $order['daily_order_number']; ?></h1>
                    <p class="header-subtitle">Informasi lengkap pesanan dan item yang dipesan</p>
                </div>
                <div class="order-status-badge">
                    <?php 
                    $status_icons = [
                        'pending' => 'fas fa-clock',
                        'cooking' => 'fas fa-fire',
                        'ready' => 'fas fa-bell',
                        'served' => 'fas fa-check',
                        'paid' => 'fas fa-credit-card'
                    ];
                    $status_text = [
                        'pending' => 'Pending',
                        'cooking' => 'Sedang Dimasak',
                        'ready' => 'Siap Disajikan',
                        'served' => 'Sudah Disajikan',
                        'paid' => 'Sudah Dibayar'
                    ];
                    $status_class = $order['status'];
                    ?>
                    <div class="status-badge large <?php echo $status_class; ?>">
                        <i class="<?php echo $status_icons[$order['status']] ?? 'fas fa-info'; ?>"></i>
                        <?php echo $status_text[$order['status']] ?? ucfirst($order['status']); ?>
                    </div>
                </div>
            </div>
            
            <div class="detail-container">
                <!-- Order Information Card -->
                <div class="info-card">
                    <div class="card-header">
                        <h3><i class="fas fa-info-circle"></i> Informasi Pesanan</h3>
                    </div>
                    <div class="card-content">
                        <div class="info-grid">
                            <div class="info-item">
                                <div class="info-label"><i class="fas fa-hashtag"></i> Nomor Pesanan</div>
                                <div class="info-value">#<?php echo $order['daily_order_number']; ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label"><i class="fas fa-database"></i> ID Database</div>
                                <div class="info-value"><?php echo $order['id']; ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label"><i class="fas fa-chair"></i> Nomor Meja</div>
                                <div class="info-value"><?php echo $order['table_number']; ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label"><i class="fas fa-user-tie"></i> Pelayan</div>
                                <div class="info-value"><?php echo $order['waiter_name']; ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label"><i class="fas fa-calendar-alt"></i> Tanggal</div>
                                <div class="info-value"><?php echo date('d/m/Y', strtotime($order['order_time'])); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label"><i class="fas fa-clock"></i> Waktu</div>
                                <div class="info-value"><?php echo date('H:i:s', strtotime($order['order_time'])); ?></div>
                            </div>
                            <div class="info-item total">
                                <div class="info-label"><i class="fas fa-money-bill-wave"></i> Total Pembayaran</div>
                                <div class="info-value">Rp <?php echo number_format($order['total_amount'], 0, ',', '.'); ?></div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Order Items Card -->
                <div class="items-card">
                    <div class="card-header">
                        <h3><i class="fas fa-utensils"></i> Item Pesanan</h3>
                        <div class="item-count"><?php echo count($order_items); ?> Item</div>
                    </div>
                    <div class="card-content">
                        <?php if (!empty($order_items)): ?>
                            <div class="items-table">
                                <div class="table-header">
                                    <div class="col-item">Item</div>
                                    <div class="col-price">Harga Satuan</div>
                                    <div class="col-qty">Jumlah</div>
                                    <div class="col-total">Subtotal</div>
                                </div>
                                <?php foreach ($order_items as $item): ?>
                                    <div class="table-row">
                                        <div class="col-item">
                                            <div class="item-name"><?php echo htmlspecialchars($item['menu_name']); ?></div>
                                        </div>
                                        <div class="col-price">
                                            Rp <?php echo number_format($item['menu_price'], 0, ',', '.'); ?>
                                        </div>
                                        <div class="col-qty">
                                            <span class="qty-badge"><?php echo $item['quantity']; ?></span>
                                        </div>
                                        <div class="col-total">
                                            <strong>Rp <?php echo number_format($item['price'], 0, ',', '.'); ?></strong>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                                
                                <div class="table-footer">
                                    <div class="total-row">
                                        <div class="total-label">Total Keseluruhan:</div>
                                        <div class="total-value">Rp <?php echo number_format($order['total_amount'], 0, ',', '.'); ?></div>
                                    </div>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="no-items">
                                <i class="fas fa-utensils"></i>
                                <p>Tidak ada item dalam pesanan ini</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Action Buttons -->
                <div class="action-buttons">
                    <?php if ($_SESSION['role'] == 'kitchen' && $order['status'] == 'pending'): ?>
                        <a href="update_status.php?id=<?php echo $order['id']; ?>&status=cooking&redirect=detail" 
                           class="btn btn-cooking">
                            <i class="fas fa-play"></i>
                            Mulai Masak
                        </a>
                    <?php elseif ($_SESSION['role'] == 'kitchen' && $order['status'] == 'cooking'): ?>
                        <a href="update_status.php?id=<?php echo $order['id']; ?>&status=ready&redirect=detail" 
                           class="btn btn-ready">
                            <i class="fas fa-check"></i>
                            Selesai Masak
                        </a>
                    <?php elseif ($_SESSION['role'] == 'waiter' && $order['status'] == 'ready'): ?>
                        <a href="update_status.php?id=<?php echo $order['id']; ?>&status=served&redirect=detail" 
                           class="btn btn-served">
                            <i class="fas fa-utensils"></i>
                            Sudah Disajikan
                        </a>
                    <?php elseif (($_SESSION['role'] == 'cashier' || $_SESSION['role'] == 'admin') && $order['status'] == 'served'): ?>
                        <a href="../cashier/payment.php?order_id=<?php echo $order['id']; ?>" 
                           class="btn btn-payment">
                            <i class="fas fa-credit-card"></i>
                            Proses Pembayaran
                        </a>
                    <?php endif; ?>
                    
                    <a href="Pesanan.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left"></i>
                        Kembali
                    </a>
                </div>
            </div>
        </main>
    </div>
    
    <style>
        .breadcrumb {
            margin-bottom: 15px;
        }
        
        .breadcrumb a {
            color: #6c757d;
            text-decoration: none;
            font-size: 14px;
            transition: color 0.3s ease;
        }
        
        .breadcrumb a:hover {
            color: #007bff;
        }
        
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #f8f9fa;
        }
        
        .order-status-badge .status-badge.large {
            padding: 12px 20px;
            font-size: 16px;
            font-weight: 600;
            border-radius: 25px;
        }
        
        .detail-container {
            display: grid;
            gap: 25px;
        }
        
        .info-card, .items-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .card-header {
            background: linear-gradient(135deg, #007bff, #0056b3);
            color: white;
            padding: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .card-header h3 {
            margin: 0;
            font-size: 18px;
        }
        
        .item-count {
            background: rgba(255,255,255,0.2);
            padding: 5px 12px;
            border-radius: 15px;
            font-size: 14px;
        }
        
        .card-content {
            padding: 25px;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }
        
        .info-item {
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
            border-left: 4px solid #007bff;
        }
        
        .info-item.total {
            border-left-color: #28a745;
            background: linear-gradient(135deg, #d4edda, #c3e6cb);
        }
        
        .info-label {
            font-size: 14px;
            color: #6c757d;
            margin-bottom: 5px;
        }
        
        .info-value {
            font-size: 16px;
            font-weight: 600;
            color: #333;
        }
        
        .info-item.total .info-value {
            font-size: 18px;
            color: #155724;
        }
        
        .items-table {
            width: 100%;
        }
        
        .table-header, .table-row {
            display: grid;
            grid-template-columns: 2fr 1fr 0.5fr 1fr;
            gap: 15px;
            padding: 15px 0;
            align-items: center;
        }
        
        .table-header {
            font-weight: 600;
            color: #495057;
            border-bottom: 2px solid #dee2e6;
            margin-bottom: 10px;
        }
        
        .table-row {
            border-bottom: 1px solid #f1f3f4;
            transition: background-color 0.2s ease;
        }
        
        .table-row:hover {
            background-color: #f8f9fa;
        }
        
        .item-name {
            font-weight: 500;
            color: #333;
        }
        
        .qty-badge {
            background: #007bff;
            color: white;
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 500;
        }
        
        .table-footer {
            margin-top: 20px;
            padding-top: 20px;
            border-top: 2px solid #dee2e6;
        }
        
        .total-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 18px;
            font-weight: 600;
        }
        
        .total-value {
            color: #28a745;
        }
        
        .no-items {
            text-align: center;
            padding: 40px;
            color: #6c757d;
        }
        
        .no-items i {
            font-size: 48px;
            margin-bottom: 15px;
            opacity: 0.5;
        }
        
        .action-buttons {
            display: flex;
            gap: 15px;
            justify-content: center;
            margin-top: 30px;
            padding: 20px;
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        
        .btn-cooking {
            background: #fd7e14;
            color: white;
        }
        
        .btn-ready {
            background: #28a745;
            color: white;
        }
        
        .btn-served {
            background: #20c997;
            color: white;
        }
        
        .btn-payment {
            background: #6f42c1;
            color: white;
        }
        
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.2);
        }
        
        /* Status badge colors */
        .status-badge.pending {
            background: #fff3cd;
            color: #856404;
            border: 1px solid #ffeaa7;
        }
        
        .status-badge.cooking {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .status-badge.ready {
            background: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
        }
        
        .status-badge.served {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .status-badge.paid {
            background: #e2e3e5;
            color: #383d41;
            border: 1px solid #d6d8db;
        }
        
        @media (max-width: 768px) {
            .page-header {
                flex-direction: column;
                gap: 15px;
            }
            
            .info-grid {
                grid-template-columns: 1fr;
            }
            
            .table-header, .table-row {
                grid-template-columns: 1fr;
                gap: 10px;
            }
            
            .action-buttons {
                flex-direction: column;
            }
        }
    </style>
</body>
</html>