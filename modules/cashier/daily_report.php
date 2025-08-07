<?php
session_start();
require_once '../../config/database.php';
require_once '../../includes/auth_check.php';

if (!in_array($_SESSION['role'], ['admin', 'cashier'])) {
    header("Location: ../dashboard/index.php");
    exit();
}

// Get selected date or use today
$selected_date = $_GET['date'] ?? date('Y-m-d');
$formatted_date = date('d/m/Y', strtotime($selected_date));

// Get daily statistics
$stmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total_transactions,
        COALESCE(SUM(amount), 0) as total_revenue,
        COALESCE(AVG(amount), 0) as avg_transaction,
        MIN(amount) as min_transaction,
        MAX(amount) as max_transaction
    FROM payments 
    WHERE DATE(payment_time) = ?
");
$stmt->execute([$selected_date]);
$daily_stats = $stmt->fetch();

// Get payment methods breakdown
$stmt = $pdo->prepare("
    SELECT 
        payment_method,
        COUNT(*) as count,
        SUM(amount) as total
    FROM payments 
    WHERE DATE(payment_time) = ?
    GROUP BY payment_method
    ORDER BY total DESC
");
$stmt->execute([$selected_date]);
$payment_methods = $stmt->fetchAll();

// Get hourly sales
$stmt = $pdo->prepare("
    SELECT 
        HOUR(payment_time) as hour,
        COUNT(*) as transactions,
        SUM(amount) as revenue
    FROM payments 
    WHERE DATE(payment_time) = ?
    GROUP BY HOUR(payment_time)
    ORDER BY hour
");
$stmt->execute([$selected_date]);
$hourly_sales = $stmt->fetchAll();

// Get top selling items for the day
$stmt = $pdo->prepare("
    SELECT 
        mi.name,
        SUM(oi.quantity) as total_quantity,
        SUM(oi.quantity * oi.price) as total_revenue
    FROM order_items oi
    JOIN menu_items mi ON oi.menu_item_id = mi.id
    JOIN orders o ON oi.order_id = o.id
    JOIN payments p ON o.id = p.order_id
    WHERE DATE(p.payment_time) = ?
    GROUP BY mi.id, mi.name
    ORDER BY total_quantity DESC
    LIMIT 10
");
$stmt->execute([$selected_date]);
$top_items = $stmt->fetchAll();

// Get cashier performance
$stmt = $pdo->prepare("
    SELECT 
        u.full_name,
        COUNT(*) as transactions,
        SUM(p.amount) as total_revenue
    FROM payments p
    JOIN users u ON p.cashier_id = u.id
    WHERE DATE(p.payment_time) = ?
    GROUP BY u.id, u.full_name
    ORDER BY total_revenue DESC
");
$stmt->execute([$selected_date]);
$cashier_performance = $stmt->fetchAll();

// Get recent transactions - FIXED: Use daily_order_number instead of order.id
$stmt = $pdo->prepare("
    SELECT 
        p.*,
        o.daily_order_number,
        t.table_number,
        u.full_name as cashier_name
    FROM payments p
    JOIN orders o ON p.order_id = o.id
    JOIN tables t ON o.table_id = t.id
    JOIN users u ON p.cashier_id = u.id
    WHERE DATE(p.payment_time) = ?
    ORDER BY p.payment_time DESC
    LIMIT 20
");
$stmt->execute([$selected_date]);
$recent_transactions = $stmt->fetchAll();

// Function to ensure daily_order_number exists for all orders
function ensureDailyOrderNumber($pdo, $order_id, $order_date)
{
    // Check if daily_order_number exists
    $stmt = $pdo->prepare("SELECT daily_order_number FROM orders WHERE id = ?");
    $stmt->execute([$order_id]);
    $current_number = $stmt->fetchColumn();

    if (!$current_number) {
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

    return $current_number;
}

// Ensure all transactions have daily_order_number
foreach ($recent_transactions as &$transaction) {
    if (!$transaction['daily_order_number']) {
        $order_date = date('Y-m-d', strtotime($transaction['payment_time']));
        $transaction['daily_order_number'] = ensureDailyOrderNumber($pdo, $transaction['order_id'], $order_date);
    }
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Harian - MIRESTA</title>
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
                    <li><a href="../cashier/index.php">💰 Kasir</a></li>
                <?php endif; ?>

                <li><a href="../auth/logout.php">🚪 Logout</a></li>
            </ul>
        </nav>

        <main class="content">
            <div class="report-header">
                <h1>📊 Laporan Harian</h1>
                <div class="date-selector">
                    <form method="GET" class="date-form">
                        <label for="date">Pilih Tanggal:</label>
                        <input type="date" name="date" id="date" value="<?php echo $selected_date; ?>" onchange="this.form.submit()">
                        <button type="button" onclick="setToday()" class="btn btn-secondary">Hari Ini</button>
                    </form>
                </div>
            </div>

            <div class="report-date">
                <h2>Tanggal: <?php echo $formatted_date; ?></h2>
            </div>

            <!-- Daily Statistics -->
            <div class="stats-section">
                <h3>📈 Ringkasan Harian</h3>
                <div class="stats">
                    <div class="stat-card">
                        <h4>Total Transaksi</h4>
                        <p class="stat-number"><?php echo number_format($daily_stats['total_transactions']); ?></p>
                    </div>
                    <div class="stat-card">
                        <h4>Total Pendapatan</h4>
                        <p class="stat-number">Rp <?php echo number_format($daily_stats['total_revenue'], 0, ',', '.'); ?></p>
                    </div>
                    <div class="stat-card">
                        <h4>Rata-rata Transaksi</h4>
                        <p class="stat-number">Rp <?php echo number_format($daily_stats['avg_transaction'], 0, ',', '.'); ?></p>
                    </div>
                    <div class="stat-card">
                        <h4>Transaksi Tertinggi</h4>
                        <p class="stat-number">Rp <?php echo number_format($daily_stats['max_transaction'], 0, ',', '.'); ?></p>
                    </div>
                </div>
            </div>

            <!-- Payment Methods -->
            <div class="payment-methods-section">
                <h3>💳 Metode Pembayaran</h3>
                <?php if (!empty($payment_methods)): ?>
                    <div class="payment-methods-grid">
                        <?php foreach ($payment_methods as $method): ?>
                            <div class="payment-method-card">
                                <h4><?php echo ucfirst($method['payment_method']); ?></h4>
                                <p><strong><?php echo $method['count']; ?> transaksi</strong></p>
                                <p>Rp <?php echo number_format($method['total'], 0, ',', '.'); ?></p>
                                <div class="percentage">
                                    <?php
                                    $percentage = ($daily_stats['total_revenue'] > 0) ?
                                        ($method['total'] / $daily_stats['total_revenue']) * 100 : 0;
                                    echo number_format($percentage, 1);
                                    ?>%
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="no-data">Tidak ada data pembayaran untuk tanggal ini.</p>
                <?php endif; ?>
            </div>

            <!-- Top Selling Items -->
            <div class="top-items-section">
                <h3>🍽 Menu Terlaris</h3>
                <?php if (!empty($top_items)): ?>
                    <div class="top-items-table">
                        <table>
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Nama Menu</th>
                                    <th>Jumlah Terjual</th>
                                    <th>Total Pendapatan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($top_items as $index => $item): ?>
                                    <tr>
                                        <td><?php echo $index + 1; ?></td>
                                        <td><?php echo htmlspecialchars($item['name']); ?></td>
                                        <td><?php echo $item['total_quantity']; ?></td>
                                        <td>Rp <?php echo number_format($item['total_revenue'], 0, ',', '.'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="no-data">Tidak ada data penjualan untuk tanggal ini.</p>
                <?php endif; ?>
            </div>

            <!-- Cashier Performance -->
            <?php if (!empty($cashier_performance)): ?>
                <div class="cashier-performance-section">
                    <h3>👥 Performa Kasir</h3>
                    <div class="cashier-performance-grid">
                        <?php foreach ($cashier_performance as $cashier): ?>
                            <div class="cashier-card">
                                <h4><?php echo htmlspecialchars($cashier['full_name']); ?></h4>
                                <p><strong><?php echo $cashier['transactions']; ?> transaksi</strong></p>
                                <p>Rp <?php echo number_format($cashier['total_revenue'], 0, ',', '.'); ?></p>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Recent Transactions -->
            <div class="recent-transactions-section">
                <h3>🧾 Transaksi Terbaru</h3>
                <?php if (!empty($recent_transactions)): ?>
                    <div class="transactions-table">
                        <table>
                            <thead>
                                <tr>
                                    <th>Waktu</th>
                                    <th>Order ID</th>
                                    <th>Meja</th>
                                    <th>Total</th>
                                    <th>Metode</th>
                                    <th>Kasir</th>
                                    <th>Pelanggan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_transactions as $transaction): ?>
                                    <tr>
                                        <td><?php echo date('H:i', strtotime($transaction['payment_time'])); ?></td>
                                        <td>#<?php echo str_pad($transaction['daily_order_number'], 3, '0', STR_PAD_LEFT); ?></td>
                                        <td><?php echo $transaction['table_number']; ?></td>
                                        <td>Rp <?php echo number_format($transaction['amount'], 0, ',', '.'); ?></td>
                                        <td><?php echo ucfirst($transaction['payment_method']); ?></td>
                                        <td><?php echo htmlspecialchars($transaction['cashier_name']); ?></td>
                                        <td><?php echo htmlspecialchars($transaction['customer_name'] ?: '-'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="no-data">Tidak ada transaksi untuk tanggal ini.</p>
                <?php endif; ?>
            </div>

            <!-- Action Buttons -->
            <div class="report-actions">
                <button onclick="printReport()" class="btn btn-primary">🖨 Cetak Laporan</button>
                <a href="index.php" class="btn btn-secondary">⬅ Kembali ke Kasir</a>
            </div>
        </main>
    </div>

    <script>
        function setToday() {
            const today = new Date().toISOString().split('T')[0];
            document.getElementById('date').value = today;
            document.querySelector('.date-form').submit();
        }

        function printReport() {
            window.print();
        }
    </script>

    <style>
        .report-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }

        .date-selector {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .date-form {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .date-form label {
            font-weight: 600;
        }

        .date-form input[type="date"] {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
        }

        .report-date {
            text-align: center;
            margin-bottom: 30px;
            padding: 20px;
            background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);
            color: white;
            border-radius: 8px;
        }

        .report-date h2 {
            margin: 0;
            font-size: 24px;
        }

        .stats-section {
            margin-bottom: 40px;
        }

        .stats-section h3 {
            margin-bottom: 20px;
            color: #333;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            text-align: center;
        }

        .stat-card h4 {
            margin: 0 0 10px 0;
            color: #666;
            font-size: 16px;
            font-weight: 500;
        }

        .stat-number {
            font-size: 28px;
            font-weight: bold;
            color: #007bff;
            margin: 0;
        }

        .payment-methods-section,
        .top-items-section,
        .cashier-performance-section,
        .recent-transactions-section {
            margin-bottom: 40px;
        }

        .payment-methods-section h3,
        .top-items-section h3,
        .cashier-performance-section h3,
        .recent-transactions-section h3 {
            margin-bottom: 20px;
            color: #333;
        }

        .payment-methods-grid,
        .cashier-performance-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
        }

        .payment-method-card,
        .cashier-card {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            text-align: center;
        }

        .payment-method-card h4,
        .cashier-card h4 {
            margin: 0 0 10px 0;
            color: #333;
            font-size: 18px;
        }

        .payment-method-card p,
        .cashier-card p {
            margin: 5px 0;
            color: #666;
        }

        .percentage {
            background: #e9ecef;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            color: #495057;
            margin-top: 10px;
        }

        .top-items-table,
        .transactions-table {
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }

        .top-items-table table,
        .transactions-table table {
            width: 100%;
            border-collapse: collapse;
        }

        .top-items-table th,
        .top-items-table td,
        .transactions-table th,
        .transactions-table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        .top-items-table th,
        .transactions-table th {
            background: #f8f9fa;
            font-weight: 600;
            color: #333;
        }

        .top-items-table tbody tr:hover,
        .transactions-table tbody tr:hover {
            background: #f8f9fa;
        }

        .no-data {
            text-align: center;
            color: #666;
            font-style: italic;
            padding: 40px;
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        .report-actions {
            display: flex;
            gap: 15px;
            justify-content: center;
            margin-top: 40px;
            padding: 30px 0;
        }

        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 16px;
            font-weight: 500;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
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

        /* Print Styles */
        @media print {
            .sidebar {
                display: none;
            }

            .content {
                margin: 0;
                padding: 20px;
            }

            .report-actions {
                display: none;
            }

            .date-selector {
                display: none;
            }
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .report-header {
                flex-direction: column;
                gap: 15px;
            }

            .date-form {
                flex-direction: column;
                gap: 10px;
            }

            .stats {
                grid-template-columns: 1fr;
            }

            .payment-methods-grid,
            .cashier-performance-grid {
                grid-template-columns: 1fr;
            }

            .top-items-table,
            .transactions-table {
                overflow-x: auto;
            }

            .report-actions {
                flex-direction: column;
                align-items: center;
            }
        }
    </style>
</body>

</html>