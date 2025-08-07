<?php
session_start();
require_once '../../config/database.php';
require_once '../../includes/auth_check.php';

if (!in_array($_SESSION['role'], ['admin', 'cashier'])) {
    header("Location: ../dashboard/index.php");
    exit();
}

// Pagination settings
$limit = 10;
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$offset = ($page - 1) * $limit;

// Filter settings
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-01');
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');
$payment_method = isset($_GET['payment_method']) ? $_GET['payment_method'] : '';
$cashier_filter = isset($_GET['cashier']) ? $_GET['cashier'] : '';
$search = isset($_GET['search']) ? $_GET['search'] : '';

// Build WHERE clause
$where_conditions = [];
$params = [];

if ($date_from) {
    $where_conditions[] = "DATE(p.payment_time) >= ?";
    $params[] = $date_from;
}

if ($date_to) {
    $where_conditions[] = "DATE(p.payment_time) <= ?";
    $params[] = $date_to;
}

if ($payment_method) {
    $where_conditions[] = "p.payment_method = ?";
    $params[] = $payment_method;
}

if ($cashier_filter) {
    $where_conditions[] = "p.cashier_id = ?";
    $params[] = $cashier_filter;
}

if ($search) {
    $where_conditions[] = "(p.customer_name LIKE ? OR o.daily_order_number LIKE ? OR t.table_number LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}

$where_clause = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";

// Get payment history with pagination
$sql = "
    SELECT p.*, o.daily_order_number, o.order_time, o.table_id, 
           t.table_number, u.full_name as cashier_name,
           w.full_name as waiter_name,
           GROUP_CONCAT(
               CONCAT(oi.quantity, 'x ', mi.name, ' @ Rp', FORMAT(oi.price, 0))
               SEPARATOR ', '
           ) as items_detail
    FROM payments p
    JOIN orders o ON p.order_id = o.id
    JOIN tables t ON o.table_id = t.id
    JOIN users u ON p.cashier_id = u.id
    LEFT JOIN users w ON o.waiter_id = w.id
    LEFT JOIN order_items oi ON o.id = oi.order_id
    LEFT JOIN menu_items mi ON oi.menu_item_id = mi.id
    $where_clause
    GROUP BY p.id
    ORDER BY p.payment_time DESC
    LIMIT $limit OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$payments = $stmt->fetchAll();

// Count total records for pagination
$count_sql = "
    SELECT COUNT(DISTINCT p.id)
    FROM payments p
    JOIN orders o ON p.order_id = o.id
    JOIN tables t ON o.table_id = t.id
    JOIN users u ON p.cashier_id = u.id
    LEFT JOIN users w ON o.waiter_id = w.id
    $where_clause
";

$count_stmt = $pdo->prepare($count_sql);
$count_stmt->execute($params);
$total_records = $count_stmt->fetchColumn();
$total_pages = ceil($total_records / $limit);

// Get statistics
$stats_sql = "
    SELECT 
        COUNT(*) as total_transactions,
        SUM(amount) as total_amount,
        AVG(amount) as avg_amount,
        COUNT(CASE WHEN payment_method = 'cash' THEN 1 END) as cash_count,
        COUNT(CASE WHEN payment_method = 'debit' THEN 1 END) as debit_count,
        COUNT(CASE WHEN payment_method = 'credit' THEN 1 END) as credit_count,
        COUNT(CASE WHEN payment_method = 'digital' THEN 1 END) as digital_count,
        SUM(CASE WHEN payment_method = 'cash' THEN amount ELSE 0 END) as cash_amount,
        SUM(CASE WHEN payment_method = 'debit' THEN amount ELSE 0 END) as debit_amount,
        SUM(CASE WHEN payment_method = 'credit' THEN amount ELSE 0 END) as credit_amount,
        SUM(CASE WHEN payment_method = 'digital' THEN amount ELSE 0 END) as digital_amount
    FROM payments p
    JOIN orders o ON p.order_id = o.id
    JOIN tables t ON o.table_id = t.id
    JOIN users u ON p.cashier_id = u.id
    LEFT JOIN users w ON o.waiter_id = w.id
    $where_clause
";

$stats_stmt = $pdo->prepare($stats_sql);
$stats_stmt->execute($params);
$stats = $stats_stmt->fetch();

// Get all cashiers for filter
$cashiers_stmt = $pdo->query("SELECT id, full_name FROM users WHERE role IN ('admin', 'cashier') ORDER BY full_name");
$cashiers = $cashiers_stmt->fetchAll();

// Export to Excel functionality
if (isset($_GET['export']) && $_GET['export'] === 'excel') {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="payment_history_' . date('Y-m-d') . '.xls"');
    header('Cache-Control: max-age=0');

    echo "<table border='1'>";
    echo "<tr>";
    echo "<th>No</th>";
    echo "<th>Tanggal</th>";
    echo "<th>Waktu</th>";
    echo "<th>Order #</th>";
    echo "<th>Meja</th>";
    echo "<th>Kasir</th>";
    echo "<th>Pelanggan</th>";
    echo "<th>Metode Pembayaran</th>";
    echo "<th>Total</th>";
    echo "<th>Uang Diterima</th>";
    echo "<th>Kembalian</th>";
    echo "<th>Detail Items</th>";
    echo "<th>Catatan</th>";
    echo "</tr>";

    // Get all data without pagination for export
    $export_sql = str_replace("LIMIT $limit OFFSET $offset", "", $sql);
    $export_stmt = $pdo->prepare($export_sql);
    $export_stmt->execute($params);
    $export_data = $export_stmt->fetchAll();

    $no = 1;
    foreach ($export_data as $row) {
        $change = $row['cash_received'] - $row['amount'];
        echo "<tr>";
        echo "<td>" . $no++ . "</td>";
        echo "<td>" . date('d/m/Y', strtotime($row['payment_time'])) . "</td>";
        echo "<td>" . date('H:i:s', strtotime($row['payment_time'])) . "</td>";
        echo "<td>" . $row['daily_order_number'] . "</td>";
        echo "<td>" . $row['table_number'] . "</td>";
        echo "<td>" . $row['cashier_name'] . "</td>";
        echo "<td>" . htmlspecialchars($row['customer_name']) . "</td>";
        echo "<td>" . ucfirst($row['payment_method']) . "</td>";
        echo "<td>Rp " . number_format($row['amount'], 0, ',', '.') . "</td>";
        echo "<td>Rp " . number_format($row['cash_received'], 0, ',', '.') . "</td>";
        echo "<td>Rp " . number_format($change, 0, ',', '.') . "</td>";
        echo "<td>" . htmlspecialchars($row['items_detail']) . "</td>";
        echo "<td>" . htmlspecialchars($row['notes']) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    exit();
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Pembayaran - MIRESTA</title>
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
            <div class="page-header">
                <h1>📋 Riwayat Pembayaran</h1>
                <div class="page-actions">
                    <a href="index.php" class="btn btn-secondary">← Kembali ke Kasir</a>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['export' => 'excel'])); ?>" class="btn btn-success">📊 Export Excel</a>
                </div>
            </div>

            <!-- Statistics Cards -->
            <div class="stats">
                <div class="stat-card">
                    <h3>Total Transaksi</h3>
                    <p><?php echo number_format($stats['total_transactions']); ?></p>
                    <small>Periode yang dipilih</small>
                </div>
                <div class="stat-card">
                    <h3>Total Pendapatan</h3>
                    <p>Rp <?php echo number_format($stats['total_amount'] ?? 0, 0, ',', '.'); ?></p>
                    <small>Periode yang dipilih</small>
                </div>
                <div class="stat-card">
                    <h3>Rata-rata Transaksi</h3>
                    <p>Rp <?php echo number_format($stats['avg_amount'] ?? 0, 0, ',', '.'); ?></p>
                    <small>Per transaksi</small>
                </div>
                <div class="stat-card">
                    <h3>Metode Terpopuler</h3>
                    <p><?php
                        $methods = [
                            'cash' => $stats['cash_count'] ?? 0,
                            'debit' => $stats['debit_count'] ?? 0,
                            'credit' => $stats['credit_count'] ?? 0,
                            'digital' => $stats['digital_count'] ?? 0
                        ];
                        $popular = array_keys($methods, max($methods))[0];
                        echo ucfirst($popular) . ' (' . max($methods) . ')';
                        ?></p>
                    <small>Paling banyak digunakan</small>
                </div>
            </div>

            <!-- Payment Method Breakdown -->
            <div class="payment-breakdown">
                <h3>Breakdown Metode Pembayaran</h3>
                <div class="breakdown-grid">
                    <div class="breakdown-item">
                        <div class="breakdown-header">
                            <span class="method-icon">💵</span>
                            <span class="method-name">Tunai</span>
                        </div>
                        <div class="breakdown-stats">
                            <div class="stat-value"><?php echo $stats['cash_count'] ?? 0; ?> transaksi</div>
                            <div class="stat-amount">Rp <?php echo number_format($stats['cash_amount'] ?? 0, 0, ',', '.'); ?></div>
                        </div>
                    </div>
                    <div class="breakdown-item">
                        <div class="breakdown-header">
                            <span class="method-icon">💳</span>
                            <span class="method-name">Debit</span>
                        </div>
                        <div class="breakdown-stats">
                            <div class="stat-value"><?php echo $stats['debit_count'] ?? 0; ?> transaksi</div>
                            <div class="stat-amount">Rp <?php echo number_format($stats['debit_amount'] ?? 0, 0, ',', '.'); ?></div>
                        </div>
                    </div>
                    <div class="breakdown-item">
                        <div class="breakdown-header">
                            <span class="method-icon">💳</span>
                            <span class="method-name">Kredit</span>
                        </div>
                        <div class="breakdown-stats">
                            <div class="stat-value"><?php echo $stats['credit_count'] ?? 0; ?> transaksi</div>
                            <div class="stat-amount">Rp <?php echo number_format($stats['credit_amount'] ?? 0, 0, ',', '.'); ?></div>
                        </div>
                    </div>
                    <div class="breakdown-item">
                        <div class="breakdown-header">
                            <span class="method-icon">📱</span>
                            <span class="method-name">E-Wallet</span>
                        </div>
                        <div class="breakdown-stats">
                            <div class="stat-value"><?php echo $stats['digital_count'] ?? 0; ?> transaksi</div>
                            <div class="stat-amount">Rp <?php echo number_format($stats['digital_amount'] ?? 0, 0, ',', '.'); ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filters -->
            <div class="filters-section">
                <h3>Filter & Pencarian</h3>
                <form method="GET" class="filters-form">
                    <div class="filter-row">
                        <div class="filter-group">
                            <label for="date_from">Dari Tanggal:</label>
                            <input type="date" name="date_from" id="date_from" value="<?php echo $date_from; ?>">
                        </div>
                        <div class="filter-group">
                            <label for="date_to">Sampai Tanggal:</label>
                            <input type="date" name="date_to" id="date_to" value="<?php echo $date_to; ?>">
                        </div>
                        <div class="filter-group">
                            <label for="payment_method">Metode Pembayaran:</label>
                            <select name="payment_method" id="payment_method">
                                <option value="">Semua Metode</option>
                                <option value="cash" <?php echo $payment_method === 'cash' ? 'selected' : ''; ?>>Tunai</option>
                                <option value="debit" <?php echo $payment_method === 'debit' ? 'selected' : ''; ?>>Kartu Debit</option>
                                <option value="credit" <?php echo $payment_method === 'credit' ? 'selected' : ''; ?>>Kartu Kredit</option>
                                <option value="digital" <?php echo $payment_method === 'digital' ? 'selected' : ''; ?>>E-Wallet</option>
                            </select>
                        </div>
                        <div class="filter-group">
                            <label for="cashier">Kasir:</label>
                            <select name="cashier" id="cashier">
                                <option value="">Semua Kasir</option>
                                <?php foreach ($cashiers as $cashier): ?>
                                    <option value="<?php echo $cashier['id']; ?>" <?php echo $cashier_filter == $cashier['id'] ? 'selected' : ''; ?>>
                                        <?php echo $cashier['full_name']; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="filter-row">
                        <div class="filter-group search-group">
                            <label for="search">Pencarian:</label>
                            <input type="text" name="search" id="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Cari nama pelanggan, nomor order, atau meja...">
                        </div>
                        <div class="filter-actions">
                            <button type="submit" class="btn btn-primary">🔍 Cari</button>
                            <a href="payment_history.php" class="btn btn-secondary">🔄 Reset</a>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Payment History Table -->
            <div class="history-section">
                <div class="section-header">
                    <h3>Daftar Riwayat Pembayaran</h3>
                    <div class="pagination-info">
                        Menampilkan <?php echo $offset + 1; ?> - <?php echo min($offset + $limit, $total_records); ?> dari <?php echo $total_records; ?> transaksi
                    </div>
                </div>

                <?php if (empty($payments)): ?>
                    <div class="empty-state">
                        <p>Tidak ada riwayat pembayaran yang ditemukan</p>
                    </div>
                <?php else: ?>
                    <div class="table-container">
                        <table class="payment-history-table">
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Tanggal & Waktu</th>
                                    <th>Order #</th>
                                    <th>Meja</th>
                                    <th>Kasir</th>
                                    <th>Pelanggan</th>
                                    <th>Metode</th>
                                    <th>Total</th>
                                    <th>Uang Diterima</th>
                                    <th>Kembalian</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $no = $offset + 1;
                                foreach ($payments as $payment):
                                    $change = $payment['cash_received'] - $payment['amount'];
                                ?>
                                    <tr>
                                        <td><?php echo $no++; ?></td>
                                        <td>
                                            <div class="datetime-cell">
                                                <div class="date"><?php echo date('d/m/Y', strtotime($payment['payment_time'])); ?></div>
                                                <div class="time"><?php echo date('H:i:s', strtotime($payment['payment_time'])); ?></div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="order-number">#<?php echo $payment['daily_order_number']; ?></span>
                                        </td>
                                        <td>
                                            <span class="table-badge"><?php echo $payment['table_number']; ?></span>
                                        </td>
                                        <td><?php echo $payment['cashier_name']; ?></td>
                                        <td><?php echo $payment['customer_name'] ? htmlspecialchars($payment['customer_name']) : '<em>Tidak ada</em>'; ?></td>
                                        <td>
                                            <span class="payment-method <?php echo $payment['payment_method']; ?>">
                                                <?php
                                                switch ($payment['payment_method']) {
                                                    case 'cash':
                                                        echo '💵 Tunai';
                                                        break;
                                                    case 'debit':
                                                        echo '💳 Debit';
                                                        break;
                                                    case 'credit':
                                                        echo '💳 Kredit';
                                                        break;
                                                    case 'digital':
                                                        echo '📱 E-Wallet';
                                                        break;
                                                    default:
                                                        echo ucfirst($payment['payment_method']);
                                                }
                                                ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="amount">Rp <?php echo number_format($payment['amount'], 0, ',', '.'); ?></span>
                                        </td>
                                        <td>
                                            <?php if ($payment['payment_method'] === 'cash'): ?>
                                                <span class="cash-received">Rp <?php echo number_format($payment['cash_received'], 0, ',', '.'); ?></span>
                                            <?php else: ?>
                                                <span class="not-applicable">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($payment['payment_method'] === 'cash'): ?>
                                                <span class="change <?php echo $change >= 0 ? 'positive' : 'negative'; ?>">
                                                    Rp <?php echo number_format($change, 0, ',', '.'); ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="not-applicable">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="action-buttons">
                                                <button onclick="showPaymentDetail(<?php echo $payment['id']; ?>)" class="btn btn-sm btn-info" title="Lihat Detail">
                                                    👁️
                                                </button>
                                                <a href="receipt.php?order_id=<?php echo $payment['order_id']; ?>" class="btn btn-sm btn-success" title="Cetak Ulang Struk" target="_blank">
                                                    🖨️
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                        <div class="pagination">
                            <?php
                            $current_params = $_GET;
                            unset($current_params['page']);
                            $base_url = '?' . http_build_query($current_params);
                            ?>

                            <?php if ($page > 1): ?>
                                <a href="<?php echo $base_url; ?>&page=1" class="page-link">« Pertama</a>
                                <a href="<?php echo $base_url; ?>&page=<?php echo $page - 1; ?>" class="page-link">‹ Sebelumnya</a>
                            <?php endif; ?>

                            <?php
                            $start_page = max(1, $page - 2);
                            $end_page = min($total_pages, $page + 2);

                            for ($i = $start_page; $i <= $end_page; $i++):
                            ?>
                                <a href="<?php echo $base_url; ?>&page=<?php echo $i; ?>" class="page-link <?php echo $i == $page ? 'active' : ''; ?>">
                                    <?php echo $i; ?>
                                </a>
                            <?php endfor; ?>

                            <?php if ($page < $total_pages): ?>
                                <a href="<?php echo $base_url; ?>&page=<?php echo $page + 1; ?>" class="page-link">Selanjutnya ›</a>
                                <a href="<?php echo $base_url; ?>&page=<?php echo $total_pages; ?>" class="page-link">Terakhir »</a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <!-- Payment Detail Modal -->
    <div id="paymentDetailModal" class="modal">
        <div class="modal-content">
            <span class="close">&times;</span>
            <h2>Detail Pembayaran</h2>
            <div id="paymentDetailContent">
                <!-- Content will be loaded here -->
            </div>
        </div>
    </div>

    <script>
        // Show payment detail modal
        function showPaymentDetail(paymentId) {
            fetch(`payment_detail.php?id=${paymentId}`)
                .then(response => response.text())
                .then(html => {
                    document.getElementById('paymentDetailContent').innerHTML = html;
                    document.getElementById('paymentDetailModal').style.display = 'block';
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Gagal memuat detail pembayaran');
                });
        }

        // Close modal
        function closePaymentDetailModal() {
            document.getElementById('paymentDetailModal').style.display = 'none';
        }

        // Event listeners
        document.addEventListener('DOMContentLoaded', function() {
            // Close modal when clicking outside
            window.addEventListener('click', function(event) {
                const modal = document.getElementById('paymentDetailModal');
                if (event.target === modal) {
                    closePaymentDetailModal();
                }
            });

            // Close modal with close button
            document.querySelector('.close').addEventListener('click', closePaymentDetailModal);

            // Auto-submit form when date changes
            document.getElementById('date_from').addEventListener('change', function() {
                if (this.value && document.getElementById('date_to').value) {
                    document.querySelector('.filters-form').submit();
                }
            });

            document.getElementById('date_to').addEventListener('change', function() {
                if (this.value && document.getElementById('date_from').value) {
                    document.querySelector('.filters-form').submit();
                }
            });
        });
    </script>

    <style>
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #eee;
        }

        .page-header h1 {
            margin: 0;
            color: #333;
        }

        .page-actions {
            display: flex;
            gap: 10px;
        }

        .payment-breakdown {
            background: white;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            margin-bottom: 30px;
        }

        .payment-breakdown h3 {
            margin: 0 0 20px 0;
            color: #333;
        }

        .breakdown-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }

        .breakdown-item {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            border: 1px solid #e9ecef;
        }

        .breakdown-header {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 15px;
        }

        .method-icon {
            font-size: 24px;
        }

        .method-name {
            font-weight: 600;
            color: #333;
        }

        .breakdown-stats {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }

        .stat-value {
            font-size: 14px;
            color: #666;
        }

        .stat-amount {
            font-size: 18px;
            font-weight: 600;
            color: #28a745;
        }

        .filters-section {
            background: white;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
            margin-bottom: 30px;
        }

        .filters-section h3 {
            margin: 0 0 20px 0;
            color: #333;
        }

        .filters-form {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .filter-row {
            display: flex;
            gap: 20px;
            align-items: end;
            flex-wrap: wrap;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
            min-width: 200px;
        }

        .search-group {
            flex: 1;
            min-width: 300px;
        }

        .filter-group label {
            font-weight: 600;
            color: #333;
            font-size: 14px;
        }

        .filter-group input,
        .filter-group select {
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 14px;
        }

        .filter-group input:focus,
        .filter-group select:focus {
            border-color: #007bff;
            outline: none;
            box-shadow: 0 0 0 2px rgba(0, 123, 255, 0.25);
        }

        .filter-actions {
            display: flex;
            gap: 10px;
            align-items: end;
        }

        .filter-actions .btn {
            padding: 12px 20px;
            white-space: nowrap;
        }

        .history-section {
            background: white;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .section-header h3 {
            margin: 0;
            color: #333;
        }

        .pagination-info {
            color: #666;
            font-size: 14px;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #666;
        }

        .empty-state p {
            font-size: 16px;
            margin: 0;
        }

        .table-container {
            overflow-x: auto;
            border-radius: 8px;
            border: 1px solid #ddd;
        }

        .payment-history-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }

        .payment-history-table th,
        .payment-history-table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        .payment-history-table th {
            background: #f8f9fa;
            font-weight: 600;
            color: #333;
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .payment-history-table tr:hover {
            background: #f8f9fa;
        }

        .datetime-cell {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }

        .datetime-cell .date {
            font-weight: 600;
            color: #333;
        }

        .datetime-cell .time {
            font-size: 12px;
            color: #666;
        }

        .order-number {
            background: #007bff;
            color: white;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 600;
        }

        .table-badge {
            background: #28a745;
            color: white;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 600;
        }

        .payment-method {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 600;
        }

        .payment-method.cash {
            background: #28a745;
            color: white;
        }

        .payment-method.debit {
            background: #17a2b8;
            color: white;
        }

        .payment-method.credit {
            background: #ffc107;
            color: #212529;
        }

        .payment-method.digital {
            background: #6f42c1;
            color: white;
        }

        .amount {
            font-weight: 600;
            color: #28a745;
        }

        .cash-received {
            color: #007bff;
        }

        .change.positive {
            color: #28a745;
        }

        .change.negative {
            color: #dc3545;
        }

        .not-applicable {
            color: #666;
            font-style: italic;
        }

        .action-buttons {
            display: flex;
            gap: 5px;
        }

        .btn-sm {
            padding: 6px 10px;
            font-size: 12px;
            min-width: auto;
        }

        .btn-info {
            background: #17a2b8;
            color: white;
        }

        .btn-info:hover {
            background: #138496;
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
            background: #218838;
        }

        .pagination {
            display: flex;
            justify-content: center;
            gap: 5px;
            margin-top: 30px;
        }

        .page-link {
            padding: 8px 12px;
            text-decoration: none;
            border: 1px solid #ddd;
            color: #007bff;
            border-radius: 4px;
            transition: all 0.3s ease;
        }

        .page-link:hover {
            background: #007bff;
            color: white;
            border-color: #007bff;
        }

        .page-link.active {
            background: #007bff;
            color: white;
            border-color: #007bff;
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
            background-color: rgba(0, 0, 0, 0.5);
        }

        .modal-content {
            background-color: white;
            margin: 5% auto;
            padding: 20px;
            border-radius: 8px;
            width: 90%;
            max-width: 600px;
            max-height: 80vh;
            overflow-y: auto;
            position: relative;
        }

        .close {
            position: absolute;
            top: 15px;
            right: 20px;
            font-size: 28px;
            font-weight: bold;
            color: #aaa;
            cursor: pointer;
        }

        .close:hover {
            color: #333;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .page-header {
                flex-direction: column;
                gap: 15px;
                align-items: stretch;
            }

            .page-actions {
                justify-content: center;
            }

            .breakdown-grid {
                grid-template-columns: 1fr;
            }

            .filter-row {
                flex-direction: column;
                gap: 15px;
            }

            .filter-group {
                min-width: auto;
            }

            .search-group {
                min-width: auto;
            }

            .filter-actions {
                justify-content: center;
            }

            .section-header {
                flex-direction: column;
                gap: 10px;
                align-items: stretch;
            }

            .payment-history-table {
                font-size: 12px;
            }

            .payment-history-table th,
            .payment-history-table td {
                padding: 8px 6px;
            }

            .modal-content {
                width: 95%;
                margin: 2% auto;
            }
        }

        /* Print Styles */
        @media print {

            .sidebar,
            .page-actions,
            .filters-section,
            .pagination,
            .action-buttons {
                display: none !important;
            }

            .content {
                margin: 0 !important;
                padding: 0 !important;
            }

            .payment-history-table {
                font-size: 10px;
            }

            .payment-history-table th,
            .payment-history-table td {
                padding: 4px;
            }
        }
    </style>
</body>

</html>