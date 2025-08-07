<?php
session_start();
require_once '../../config/database.php';
require_once '../../includes/auth_check.php';

if (!in_array($_SESSION['role'], ['admin', 'cashier'])) {
    header("Location: ../dashboard/index.php");
    exit();
}

// Function to get or assign daily order number
function getDailyOrderNumber($pdo, $order_id) {
    // Check if order already has a daily order number
    $stmt = $pdo->prepare("SELECT daily_order_number FROM orders WHERE id = ?");
    $stmt->execute([$order_id]);
    $existing_number = $stmt->fetchColumn();
    
    if ($existing_number) {
        return $existing_number;
    }
    
    // Get order date
    $stmt = $pdo->prepare("SELECT DATE(order_time) as order_date FROM orders WHERE id = ?");
    $stmt->execute([$order_id]);
    $order_date = $stmt->fetchColumn();
    
    // Get next daily order number for that date
    $stmt = $pdo->prepare("
        SELECT COALESCE(MAX(daily_order_number), 0) + 1 
        FROM orders 
        WHERE DATE(order_time) = ?
    ");
    $stmt->execute([$order_date]);
    $next_number = $stmt->fetchColumn();
    
    // Update the order with the daily order number
    $stmt = $pdo->prepare("UPDATE orders SET daily_order_number = ? WHERE id = ?");
    $stmt->execute([$next_number, $order_id]);
    
    return $next_number;
}

// Get orders ready for payment
$stmt = $pdo->query("
    SELECT o.*, t.table_number, u.full_name as waiter_name,
           GROUP_CONCAT(
               CONCAT(oi.quantity, 'x ', mi.name, ' @ Rp', FORMAT(oi.price, 0))
               SEPARATOR '<br>'
           ) as items_detail
    FROM orders o
    JOIN tables t ON o.table_id = t.id
    JOIN users u ON o.waiter_id = u.id
    LEFT JOIN order_items oi ON o.id = oi.order_id
    LEFT JOIN menu_items mi ON oi.menu_item_id = mi.id
    WHERE o.status = 'served'
    GROUP BY o.id
    ORDER BY o.served_time DESC
");
$orders = $stmt->fetchAll();

// Assign daily order numbers to orders that don't have them
$unpaid_orders = [];
foreach ($orders as $order) {
    $order['daily_order_number'] = getDailyOrderNumber($pdo, $order['id']);
    $unpaid_orders[] = $order;
}

// Handle payment
if ($_POST && isset($_POST['process_payment'])) {
    try {
        $pdo->beginTransaction();
        
        $order_id = $_POST['order_id'];
        $payment_method = $_POST['payment_method'];
        $amount = $_POST['amount'];
        $cashier_id = $_SESSION['user_id'];
        $cash_received = $_POST['cash_received'] ?? 0;
        $customer_name = $_POST['customer_name'] ?? '';
        $notes = $_POST['notes'] ?? '';
        
        // Insert payment with additional fields
        $stmt = $pdo->prepare("INSERT INTO payments (order_id, cashier_id, amount, payment_method, cash_received, customer_name, notes) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$order_id, $cashier_id, $amount, $payment_method, $cash_received, $customer_name, $notes]);
        
        // Update order status
        $stmt = $pdo->prepare("UPDATE orders SET status = 'paid' WHERE id = ?");
        $stmt->execute([$order_id]);
        
        // Free the table
        $stmt = $pdo->prepare("UPDATE tables t JOIN orders o ON t.id = o.table_id SET t.status = 'available' WHERE o.id = ?");
        $stmt->execute([$order_id]);
        
        $pdo->commit();
        
        // Build redirect URL with cash received for receipt
        $redirect_url = "receipt.php?order_id=$order_id&success=Payment+processed";
        if ($payment_method === 'cash' && $cash_received > 0) {
            $redirect_url .= "&cash_received=$cash_received";
        }
        
        header("Location: $redirect_url");
        exit();
        
    } catch (Exception $e) {
        $pdo->rollback();
        $error = "Error processing payment: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kasir MIRESTA</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <div class="dashboard">
        <nav class="sidebar">
            <h3>MIRESTA</h3>
            <ul>
                <li><a href="../dashboard/dashboard.php">🏠 Dashboard</a></li>
                <?php if ($_SESSION['role'] == 'admin' || $_SESSION['role'] == 'waiter'): ?>
                <li><a href="../tables/meja.php">🪑 Manajemen Meja</a></li>
                <li><a href="../orders/Pesanan.php">📝 Pesanan</a></li>
                <?php endif; ?>
                
                <?php if ($_SESSION['role'] == 'admin' || $_SESSION['role'] == 'kitchen'): ?>
                <li><a href="../kitchen/index.php">🍳 Dapur</a></li>
                <?php endif; ?>
                
                <?php if ($_SESSION['role'] == 'admin'): ?>
                <li><a href="../menu/index.php">📋 Menu</a></li>
                <li><a href="../reports/index.php">📊 Laporan</a></li>
                <?php endif; ?>
                
                <?php if ($_SESSION['role'] == 'admin' || $_SESSION['role'] == 'cashier'): ?>
                <li><a href="../cashier/index.php" class="active">💰 Kasir</a></li>
                <?php endif; ?>
                
                <li><a href="../auth/logout.php">🚪 Logout</a></li>
            </ul>
        </nav>
        
        <main class="content">
            <h1>💰 Kasir - Pembayaran</h1>
            
            <?php if (isset($error)): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <div class="stats">
                <div class="stat-card">
                    <h3>Menunggu Pembayaran</h3>
                    <p><?php echo count($unpaid_orders); ?></p>
                </div>
                <div class="stat-card">
                    <h3>Pendapatan Hari Ini</h3>
                    <p>Rp <?php 
                        $stmt = $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE DATE(payment_time) = CURDATE()");
                        echo number_format($stmt->fetchColumn(), 0, ',', '.'); 
                    ?></p>
                </div>
                <div class="stat-card">
                    <h3>Total Transaksi</h3>
                    <p><?php 
                        $stmt = $pdo->query("SELECT COUNT(*) FROM payments WHERE DATE(payment_time) = CURDATE()");
                        echo $stmt->fetchColumn(); 
                    ?></p>
                </div>
                <div class="stat-card">
                    <h3>Status Sistem</h3>
                    <p>🟢 Online</p>
                </div>
            </div>
            
            <div class="payment-section">
                <h3>Pesanan Siap Bayar</h3>
                
                <?php if (empty($unpaid_orders)): ?>
                    <div class="empty-state">
                        <p>Tidak ada pesanan yang menunggu pembayaran</p>
                    </div>
                <?php else: ?>
                    <div class="orders-grid">
                        <?php foreach ($unpaid_orders as $order): ?>
                            <div class="payment-card">
                                <div class="payment-header">
                                    <h4>Order #<?php echo $order['daily_order_number']; ?></h4>
                                    <span class="table-badge"><?php echo $order['table_number']; ?></span>
                                </div>
                                
                                <div class="payment-details">
                                    <div class="order-info">
                                        <p><strong>Pelayan:</strong> <?php echo $order['waiter_name']; ?></p>
                                        <p><strong>Waktu:</strong> <?php echo date('d/m/Y H:i', strtotime($order['order_time'])); ?></p>
                                        <p><strong>Tanggal:</strong> <?php echo date('d/m/Y', strtotime($order['order_time'])); ?></p>
                                    </div>
                                    
                                    <div class="order-items">
                                        <h5>Detail Pesanan:</h5>
                                        <div class="items-list">
                                            <?php echo $order['items_detail']; ?>
                                        </div>
                                    </div>
                                    
                                    <div class="payment-amount">
                                        <h4>Total: Rp <?php echo number_format($order['total_amount'], 0, ',', '.'); ?></h4>
                                    </div>
                                </div>
                                
                                <div class="payment-actions">
                                    <button onclick="openPaymentModal(<?php echo $order['id']; ?>, <?php echo $order['total_amount']; ?>, <?php echo $order['daily_order_number']; ?>)" 
                                            class="btn btn-primary">
                                        Proses Pembayaran
                                    </button>
                                    <a href="../orders/detail.php?id=<?php echo $order['id']; ?>" 
                                       class="btn btn-secondary">
                                        Lihat Detail
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            
            <div class="quick-access">
                <h3>Akses Cepat</h3>
                <div class="quick-access-grid">
                    <a href="daily_report.php" class="quick-access-item">
                        <span class="icon">📊</span>
                        <span class="label">Laporan Harian</span>
                    </a>
                    <a href="payment_history.php" class="quick-access-item">
                        <span class="icon">📋</span>
                        <span class="label">Riwayat Pembayaran</span>
                    </a>
                    <?php if ($_SESSION['role'] == 'admin'): ?>
                    <a href="cash_drawer.php" class="quick-access-item">
                        <span class="icon">💳</span>
                        <span class="label">Kelola Kas</span>
                    </a>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
    
    <!-- Payment Modal -->
    <div id="paymentModal" class="modal">
        <div class="modal-content">
            <span class="close">&times;</span>
            <h2>Proses Pembayaran</h2>
            
            <form method="POST" id="paymentForm">
                <input type="hidden" name="process_payment" value="1">
                <input type="hidden" name="order_id" id="payment_order_id">
                <input type="hidden" name="amount" id="payment_amount">
                
                <div class="form-group">
                    <label>Total Pembayaran:</label>
                    <div class="total-display" id="total_display">Rp 0</div>
                </div>
                
                <div class="form-group">
                    <label for="customer_name">Nama Pelanggan (Opsional):</label>
                    <input type="text" name="customer_name" id="customer_name" placeholder="Masukkan nama pelanggan">
                </div>
                
                <div class="form-group">
                    <label for="payment_method">Metode Pembayaran:</label>
                    <select name="payment_method" id="payment_method" required>
                        <option value="">Pilih Metode</option>
                        <option value="cash">Tunai</option>
                        <option value="debit">Kartu Debit</option>
                        <option value="credit">Kartu Kredit</option>
                        <option value="digital">E-Wallet</option>
                    </select>
                </div>
                
                <div class="form-group cash-only" id="cash_payment" style="display: none;">
                    <label for="cash_received">Uang Diterima:</label>
                    <input type="number" name="cash_received" id="cash_received" min="0" step="1000" placeholder="Masukkan jumlah uang">
                    
                    <div class="quick-cash-buttons">
                        <label>Uang Pas:</label>
                        <button type="button" onclick="setExactAmount()" class="btn-quick">Uang Pas</button>
                        <button type="button" onclick="quickCash(50000)" class="btn-quick">50K</button>
                        <button type="button" onclick="quickCash(100000)" class="btn-quick">100K</button>
                        <button type="button" onclick="quickCash(200000)" class="btn-quick">200K</button>
                        <button type="button" onclick="quickCash(500000)" class="btn-quick">500K</button>
                    </div>
                    
                    <div class="change-calculation" id="change_calculation" style="display: none;">
                        <div class="change-info">
                            <strong>Kembalian: <span id="change_amount">Rp 0</span></strong>
                        </div>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="notes">Catatan (Opsional):</label>
                    <textarea name="notes" id="notes" rows="3" placeholder="Catatan tambahan untuk pembayaran"></textarea>
                </div>
                
                <div class="form-actions">
                    <button type="submit" class="btn btn-success" id="submit_payment">
                        Proses Pembayaran
                    </button>
                    <button type="button" class="btn btn-secondary  btn-batal" onclick="closePaymentModal()">
                        Batal
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        let currentOrderAmount = 0;
        
        // Open payment modal
        function openPaymentModal(orderId, amount, dailyOrderNumber) {
            currentOrderAmount = amount;
            
            document.getElementById('payment_order_id').value = orderId;
            document.getElementById('payment_amount').value = amount;
            document.getElementById('total_display').textContent = 'Rp ' + formatNumber(amount);
            
            // Reset form
            document.getElementById('paymentForm').reset();
            document.getElementById('payment_order_id').value = orderId;
            document.getElementById('payment_amount').value = amount;
            document.getElementById('cash_payment').style.display = 'none';
            document.getElementById('change_calculation').style.display = 'none';
            
            document.getElementById('paymentModal').style.display = 'block';
        }
        
        // Close payment modal
        function closePaymentModal() {
            document.getElementById('paymentModal').style.display = 'none';
        }
        
        // Format number to Indonesian currency format
        function formatNumber(num) {
            return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".");
        }
        
        // Set exact amount (uang pas)
        function setExactAmount() {
            document.getElementById('cash_received').value = currentOrderAmount;
            calculateChange();
        }
        
        // Quick cash buttons
        function quickCash(amount) {
            document.getElementById('cash_received').value = amount;
            calculateChange();
        }
        
        // Calculate change
        function calculateChange() {
            const cashReceived = parseFloat(document.getElementById('cash_received').value) || 0;
            const totalAmount = currentOrderAmount;
            const change = cashReceived - totalAmount;
            
            const changeCalculation = document.getElementById('change_calculation');
            const changeAmount = document.getElementById('change_amount');
            
            if (cashReceived > 0) {
                changeCalculation.style.display = 'block';
                
                if (change >= 0) {
                    changeAmount.textContent = 'Rp ' + formatNumber(change);
                    changeAmount.style.color = '#28a745';
                } else {
                    changeAmount.textContent = 'Kurang Rp ' + formatNumber(Math.abs(change));
                    changeAmount.style.color = '#dc3545';
                }
            } else {
                changeCalculation.style.display = 'none';
            }
        }
        
        // Event listeners
        document.addEventListener('DOMContentLoaded', function() {
            // Payment method change
            document.getElementById('payment_method').addEventListener('change', function() {
                const cashPayment = document.getElementById('cash_payment');
                if (this.value === 'cash') {
                    cashPayment.style.display = 'block';
                } else {
                    cashPayment.style.display = 'none';
                    document.getElementById('change_calculation').style.display = 'none';
                }
            });
            
            // Cash received input
            document.getElementById('cash_received').addEventListener('input', calculateChange);
            
            // Close modal when clicking outside
            window.addEventListener('click', function(event) {
                const modal = document.getElementById('paymentModal');
                if (event.target === modal) {
                    closePaymentModal();
                }
            });
            
            // Close modal with close button
            document.querySelector('.close').addEventListener('click', closePaymentModal);
            
            // Form validation
            document.getElementById('paymentForm').addEventListener('submit', function(e) {
                const paymentMethod = document.getElementById('payment_method').value;
                
                if (!paymentMethod) {
                    e.preventDefault();
                    alert('Silakan pilih metode pembayaran');
                    return;
                }
                
                if (paymentMethod === 'cash') {
                    const cashReceived = parseFloat(document.getElementById('cash_received').value) || 0;
                    if (cashReceived < currentOrderAmount) {
                        e.preventDefault();
                        alert('Uang yang diterima kurang dari total pembayaran');
                        return;
                    }
                }
                
                // Confirm payment
                if (!confirm('Apakah Anda yakin ingin memproses pembayaran ini?')) {
                    e.preventDefault();
                }
            });
        });
    </script>
    
    <style>
        /* Menggunakan style yang sama dengan dashboard */
        .payment-section {
            margin-top: 30px;
        }
        
        .payment-section h3 {
            margin-bottom: 20px;
            color: #333;
        }
        
        .orders-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(400px, 1fr));
            gap: 20px;
        }
        
        .payment-card {
            background: white;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            border: 1px solid #e0e0e0;
        }
        
        .payment-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 1px solid #eee;
        }
        
        .payment-header h4 {
            margin: 0;
            color: #333;
            font-size: 18px;
        }
        
        .table-badge {
            background: #007bff;
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }
        
        .order-info {
            margin-bottom: 15px;
        }
        
        .order-info p {
            margin: 5px 0;
            font-size: 14px;
            color: #666;
        }
        
        .order-items {
            margin-bottom: 15px;
        }
        
        .order-items h5 {
            margin: 0 0 8px 0;
            color: #333;
            font-size: 14px;
        }
        
        .items-list {
            background: #f8f9fa;
            padding: 12px;
            border-radius: 6px;
            font-size: 13px;
            line-height: 1.5;
            color: #555;
        }
        
        .payment-amount {
            text-align: center;
            margin: 20px 0;
            padding: 15px;
            background: linear-gradient(135deg, #e8f5e8 0%, #d4edda 100%);
            border-radius: 8px;
            border: 1px solid #c3e6cb;
        }
        
        .payment-amount h4 {
            margin: 0;
            color: #155724;
            font-size: 20px;
        }
        
        .payment-actions {
            display: flex;
            gap: 10px;
            justify-content: center;
            margin-top: 20px;
        }
        
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 500;
            text-decoration: none;
            display: inline-block;
            text-align: center;
            transition: all 0.3s ease;
        }
        
        .btn-primary {
            background: #007bff;
            color: white;
        }
        
        .btn-primary:hover {
            background: #0056b3;
        }
        
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        
        .btn-secondary:hover {
            background: #545b62;
        }
        
        .btn-success {
            background: #28a745;
            color: white;
        }
        
        .btn-success:hover {
            background: #1e7e34;
        }
        .btn-batal {
        background: #dc3545;
        color: white;
        }

        .btn-batal:hover {
            background: #c82333;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #666;
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        
        .empty-state p {
            font-size: 16px;
            margin: 0;
        }
        
        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }
        
        .modal-content {
            background-color: #fefefe;
            margin: 5% auto;
            padding: 30px;
            border: none;
            border-radius: 12px;
            width: 90%;
            max-width: 500px;
            max-height: 80vh;
            overflow-y: auto;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
        }
        
        .close {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            line-height: 1;
        }
        
        .close:hover {
            color: black;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #333;
        }
        
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 14px;
            transition: border-color 0.3s ease;
            box-sizing: border-box;
        }
        
        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #007bff;
            box-shadow: 0 0 0 3px rgba(0,123,255,0.1);
        }
        
        .total-display {
            font-size: 24px;
            font-weight: bold;
            color: #28a745;
            text-align: center;
            padding: 20px;
            background: linear-gradient(135deg, #e8f5e8 0%, #d4edda 100%);
            border-radius: 8px;
            border: 1px solid #c3e6cb;
        }
        
        .change-calculation {
            margin-top: 15px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 6px;
            border: 1px solid #e9ecef;
        }
        
        .change-info {
            text-align: center;
            font-size: 18px;
        }
        
        .quick-cash-buttons {
            margin-top: 15px;
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        
        .quick-cash-buttons label {
            width: 100%;
            margin-bottom: 8px;
            font-size: 14px;
        }
        
        .btn-quick {
            padding: 8px 16px;
            border: 1px solid #007bff;
            background: white;
            color: #007bff;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12px;
            transition: all 0.3s ease;
        }
        
        .btn-quick:hover {
            background: #007bff;
            color: white;
        }
        
        .form-actions {
            display: flex;
            gap: 15px;
            justify-content: center;
            margin-top: 30px;
        }
        
        .alert {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 6px;
            font-size: 14px;
        }
        
        .alert-error {
            background: #f8d7da;
            border: 1px solid #f5c6cb;
            color: #721c24;
        }
        
        .quick-access {
            margin-top: 40px;
        }
        
        .quick-access h3 {
            margin-bottom: 20px;
            color: #333;
        }
        
        .quick-access-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
        }
        
        .quick-access-item {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 20px;
            background: white;
            border-radius: 8px;
            text-decoration: none;
            color: #333;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            transition: all 0.3s ease;
        }
        
        .quick-access-item:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        
        .quick-access-item .icon {
            font-size: 24px;
        }
        
        .quick-access-item .label {
            font-weight: 500;
        }
        
        /* Responsive Design */
        @media (max-width: 768px) {
            .orders-grid {
                grid-template-columns: 1fr;
            }
            
            .payment-actions {
                flex-direction: column;
            }
            
            .modal-content {
                width: 95%;
                margin: 20px auto;
                padding: 20px;
            }
            
            .form-actions {
                flex-direction: column;
            }
            
            .quick-access-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</body>
</html>