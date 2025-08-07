<?php
// modules/menu/reports.php - Versi dengan Print Preview yang Bersih
session_start();
require_once '../../config/database.php';
require_once '../../includes/auth_check.php';

// Cek role user
if (!in_array($_SESSION['role'], ['admin', 'manager'])) {
    header("Location: ../dashboard/index.php");
    exit();
}

// Default periode laporan (bulan ini)
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-d');

// 1. Data Menu Terlaris (tanpa filter tanggal dulu)
$stmt = $pdo->prepare("
    SELECT 
        mi.name,
        mc.name as category,
        COUNT(oi.id) as total_orders,
        SUM(oi.quantity) as total_sold,
        SUM(oi.quantity * oi.price) as revenue
    FROM menu_items mi
    LEFT JOIN menu_categories mc ON mi.category_id = mc.id
    LEFT JOIN order_items oi ON mi.id = oi.menu_item_id
    WHERE oi.id IS NOT NULL
    GROUP BY mi.id, mi.name
    ORDER BY total_sold DESC
    LIMIT 10
");
$stmt->execute();
$top_menus = $stmt->fetchAll();

// 2. Stok Menipis (≤ 5)
$stmt = $pdo->query("
    SELECT name, stock, price 
    FROM menu_items 
    WHERE stock <= 5 
    ORDER BY stock ASC
");
$low_stock = $stmt->fetchAll();

// 3. Total Ringkasan (tanpa filter tanggal)
$stmt = $pdo->prepare("
    SELECT 
        COUNT(DISTINCT mi.id) as total_menu,
        COALESCE(SUM(oi.quantity), 0) as total_sold,
        COALESCE(SUM(oi.quantity * oi.price), 0) as total_revenue
    FROM menu_items mi
    LEFT JOIN order_items oi ON mi.id = oi.menu_item_id
");
$stmt->execute();
$summary = $stmt->fetch();

// 4. Menu Tidak Laku (yang belum pernah dipesan)
$stmt = $pdo->prepare("
    SELECT mi.name, mc.name as category, mi.price, mi.stock
    FROM menu_items mi
    LEFT JOIN menu_categories mc ON mi.category_id = mc.id
    LEFT JOIN order_items oi ON mi.id = oi.menu_item_id
    WHERE oi.id IS NULL
    ORDER BY mi.name
");
$stmt->execute();
$no_sales = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Menu - MIRESTA</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        /* Screen Styles */
        .menu-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .menu-stats .stat-card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            text-align: center;
            border-top: 4px solid #6366f1;
        }

        .menu-stats .stat-card h3 {
            color: #6b7280;
            font-size: 14px;
            font-weight: 500;
            margin: 0 0 10px 0;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .menu-stats .stat-card p {
            color: #1f2937;
            font-size: 36px;
            font-weight: 700;
            margin: 0;
        }

        .actions-bar {
            background: white;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            margin-bottom: 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        .main-actions {
            display: flex;
            gap: 10px;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            font-size: 14px;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-primary {
            background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 15px rgba(99, 102, 241, 0.3);
        }

        .btn-secondary {
            background: #f1f5f9;
            color: #64748b;
            border: 1px solid #e2e8f0;
        }

        .btn-secondary:hover {
            background: #e2e8f0;
            transform: translateY(-1px);
        }

        .filters {
            background: white;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            margin-bottom: 30px;
            display: none;
            /* Hidden untuk sementara */
        }

        .report-section {
            background: white;
            margin-bottom: 20px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }

        .report-section h2 {
            background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
            color: white;
            margin: 0;
            padding: 20px;
            font-size: 18px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .report-content {
            padding: 25px;
        }

        .modern-table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            border-radius: 8px;
            overflow: hidden;
        }

        .modern-table th {
            background: #f8fafc;
            color: #374151;
            font-weight: 600;
            padding: 15px 20px;
            text-align: left;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 2px solid #e5e7eb;
        }

        .modern-table td {
            padding: 15px 20px;
            border-bottom: 1px solid #f3f4f6;
            color: #374151;
        }

        .modern-table tbody tr {
            transition: all 0.2s ease;
        }

        .modern-table tbody tr:hover {
            background: #f9fafb;
            transform: scale(1.01);
        }

        .modern-table tbody tr:last-child td {
            border-bottom: none;
        }

        .text-right {
            text-align: right;
        }

        .text-center {
            text-align: center;
        }

        .menu-name {
            font-weight: 600;
            color: #1f2937;
        }

        .category-badge {
            background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
            display: inline-block;
        }

        .price-tag {
            font-weight: 600;
            color: #059669;
            font-size: 16px;
        }

        .sold-count {
            background: #dcfce7;
            color: #166534;
            padding: 6px 12px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 14px;
        }

        .alert-modern {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 15px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .alert-warning {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            color: #92400e;
            border: 1px solid #f59e0b;
        }

        .alert-critical {
            background: linear-gradient(135deg, #fecaca 0%, #fca5a5 100%);
            color: #991b1b;
            border: 1px solid #ef4444;
        }

        .stock-status {
            font-weight: 600;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 12px;
        }

        .stock-critical {
            background: #fecaca;
            color: #991b1b;
        }

        .stock-warning {
            background: #fef3c7;
            color: #92400e;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #6b7280;
        }

        .empty-state-icon {
            font-size: 64px;
            margin-bottom: 20px;
            opacity: 0.5;
        }

        .empty-state h3 {
            color: #374151;
            margin-bottom: 10px;
            font-size: 24px;
            font-weight: 600;
        }

        .empty-state p {
            color: #9ca3af;
            margin-bottom: 30px;
            font-size: 16px;
        }

        .revenue-highlight {
            font-size: 18px;
            font-weight: 700;
            color: #059669;
        }

        /* Print Styles - Tampilan Print yang Bersih */
        @media print {
            * {
                print-color-adjust: exact !important;
                -webkit-print-color-adjust: exact !important;
                /* untuk Chrome dan Safari */
            }
            
            body {
                margin: 0;
                padding: 0;
                background: white !important;
                font-family: Arial, sans-serif;
            }

            /* Sembunyikan semua konten web */
            .dashboard,
            .sidebar,
            .content,
            .menu-stats,
            .actions-bar,
            .report-section,
            .btn,
            .no-print {
                display: none !important;
            }

            /* Tampilkan hanya konten print */
            .print-content {
                display: block !important;
                margin: 0;
                padding: 20px;
                background: white;
                color: black;
            }

            .print-header {
                text-align: center;
                margin-bottom: 30px;
                border-bottom: 2px solid #000;
                padding-bottom: 20px;
            }

            .print-header h1 {
                font-size: 24px;
                font-weight: bold;
                margin: 0 0 10px 0;
                color: #000;
            }

            .print-header p {
                font-size: 14px;
                color: #666;
                margin: 5px 0;
            }

            .print-table {
                width: 100%;
                border-collapse: collapse;
                margin-bottom: 30px;
                font-size: 12px;
            }

            .print-table th {
                background: #f0f0f0 !important;
                padding: 10px;
                border: 1px solid #000;
                font-weight: bold;
                text-align: left;
                color: #000;
            }

            .print-table td {
                padding: 8px 10px;
                border: 1px solid #333;
                color: #000;
            }

            .print-table tbody tr:nth-child(even) {
                background: #f9f9f9 !important;
            }

            .print-total {
                margin-top: 20px;
                padding: 15px;
                border: 2px solid #000;
                background: #f9f9f9 !important;
                text-align: right;
                font-weight: bold;
                font-size: 14px;
                color: #000;
            }

            .print-footer {
                margin-top: 40px;
                text-align: center;
                font-size: 10px;
                color: #666;
                border-top: 1px solid #ccc;
                padding-top: 10px;
            }

            .print-section {
                margin-bottom: 40px;
                page-break-inside: avoid;
            }

            .print-section h3 {
                font-size: 16px;
                font-weight: bold;
                margin: 20px 0 15px 0;
                color: #000;
                border-bottom: 1px solid #000;
                padding-bottom: 5px;
            }

            .print-alert {
                margin-bottom: 10px;
                padding: 8px;
                border: 1px solid #333;
                background: #f9f9f9 !important;
                color: #000;
            }

            .print-alert strong {
                font-weight: bold;
            }
        }

        /* Hidden by default */
        .print-content {
            display: none;
        }

        @media (max-width: 768px) {
            .menu-stats {
                grid-template-columns: 1fr;
            }

            .actions-bar {
                flex-direction: column;
                align-items: stretch;
            }

            .modern-table {
                font-size: 14px;
            }

            .modern-table th,
            .modern-table td {
                padding: 10px 15px;
            }
        }
    </style>
</head>

<body>
    <!-- Print Only Content - Konten yang khusus untuk print -->
    <div class="print-content" id="printContent">
        <div class="print-header">
            <h1>LAPORAN PENJUALAN MENU</h1>
            <p><strong>RESTORAN MIRESTA</strong></p>
            <p>Tanggal Cetak: <?php echo date('d/m/Y H:i:s'); ?></p>
            <p>Periode: <?php echo date('d/m/Y', strtotime($start_date)); ?> - <?php echo date('d/m/Y', strtotime($end_date)); ?></p>
        </div>

        <!-- Menu Terlaris Section -->
        <div class="print-section">
            <h3>🏆 TOP 10 MENU TERLARIS</h3>
            <?php if (!empty($top_menus)): ?>
                <table class="print-table">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama Menu</th>
                            <th>Kategori</th>
                            <th style="text-align: center;">Jumlah Terjual</th>
                            <th style="text-align: right;">Total Pendapatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $no = 1;
                        $total_all_sold = 0;
                        $total_all_revenue = 0;
                        foreach ($top_menus as $menu):
                            $total_all_sold += $menu['total_sold'];
                            $total_all_revenue += $menu['revenue'];
                        ?>
                            <tr>
                                <td style="text-align: center;"><?php echo $no++; ?></td>
                                <td><?php echo htmlspecialchars($menu['name']); ?></td>
                                <td><?php echo htmlspecialchars($menu['category']); ?></td>
                                <td style="text-align: center;"><?php echo $menu['total_sold']; ?></td>
                                <td style="text-align: right;">Rp <?php echo number_format($menu['revenue'], 0, ',', '.'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="print-total">
                    <p>TOTAL KESELURUHAN:</p>
                    <p>Total Menu Terjual: <strong><?php echo $total_all_sold; ?> porsi</strong></p>
                    <p>Total Pendapatan: <strong>Rp <?php echo number_format($total_all_revenue, 0, ',', '.'); ?></strong></p>
                </div>
            <?php else: ?>
                <div class="print-alert">
                    <strong>Tidak ada data penjualan</strong><br>
                    Belum ada transaksi penjualan dalam periode ini.
                </div>
            <?php endif; ?>
        </div>

        <!-- Stok Menipis Section -->
        <?php if (!empty($low_stock)): ?>
            <div class="print-section">
                <h3>⚠️ STOK MENIPIS</h3>
                <table class="print-table">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama Menu</th>
                            <th style="text-align: center;">Stok Tersisa</th>
                            <th style="text-align: right;">Harga</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $no = 1;
                        foreach ($low_stock as $item):
                        ?>
                            <tr>
                                <td style="text-align: center;"><?php echo $no++; ?></td>
                                <td><?php echo htmlspecialchars($item['name']); ?></td>
                                <td style="text-align: center;"><?php echo $item['stock']; ?></td>
                                <td style="text-align: right;">Rp <?php echo number_format($item['price'], 0, ',', '.'); ?></td>
                                <td><?php echo $item['stock'] == 0 ? 'HABIS' : 'MENIPIS'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <!-- Menu Tidak Laku Section -->
        <?php if (!empty($no_sales)): ?>
            <div class="print-section">
                <h3>📉 MENU TIDAK LAKU</h3>
                <table class="print-table">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama Menu</th>
                            <th>Kategori</th>
                            <th style="text-align: right;">Harga</th>
                            <th style="text-align: center;">Stok</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $no = 1;
                        foreach ($no_sales as $menu):
                        ?>
                            <tr>
                                <td style="text-align: center;"><?php echo $no++; ?></td>
                                <td><?php echo htmlspecialchars($menu['name']); ?></td>
                                <td><?php echo htmlspecialchars($menu['category']); ?></td>
                                <td style="text-align: right;">Rp <?php echo number_format($menu['price'], 0, ',', '.'); ?></td>
                                <td style="text-align: center;"><?php echo $menu['stock']; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <div class="print-footer">
            <p>Dicetak dari Sistem MIRESTA | <?php echo $_SERVER['HTTP_HOST']; ?></p>
            <p>Halaman <?php echo date('Y'); ?> - Laporan Menu Restoran</p>
        </div>
    </div>

    <!-- Normal Web Content -->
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
                    <li><a href="../reports/index.php" class="active">📊 Laporan</a></li>
                <?php endif; ?>

                <?php if ($_SESSION['role'] == 'admin' || $_SESSION['role'] == 'cashier'): ?>
                    <li><a href="../cashier/index.php">💰 Kasir</a></li>
                <?php endif; ?>

                <li><a href="../auth/logout.php">🚪 Logout</a></li>
            </ul>
        </nav>

        <main class="content">
            <h1>📊 Laporan Menu</h1>

            <!-- Statistics Cards -->
            <div class="menu-stats">
                <div class="stat-card">
                    <h3>Total Menu Terjual</h3>
                    <p><?php echo $summary['total_sold'] ?: 0; ?></p>
                </div>
                <div class="stat-card">
                    <h3>Total Pendapatan</h3>
                    <p>Rp <?php echo number_format($summary['total_revenue'] ?: 0, 0, ',', '.'); ?></p>
                </div>
                <div class="stat-card">
                    <h3>Stok Menipis</h3>
                    <p><?php echo count($low_stock); ?></p>
                </div>
                <div class="stat-card">
                    <h3>Menu Tidak Laku</h3>
                    <p><?php echo count($no_sales); ?></p>
                </div>
            </div>

            <!-- Action Bar -->
            <div class="actions-bar">
                <div class="stats-info">
                    <h3 style="margin: 0; color: #1f2937; font-size: 18px;">Laporan Menu</h3>
                    <p style="margin: 5px 0 0 0; color: #6b7280; font-size: 14px;">Analisis performa menu restoran Anda</p>
                </div>
                <div class="main-actions">
                    <a href="../menu/index.php" class="btn btn-secondary">
                        ← Kembali ke Menu
                    </a>
                    <button onclick="window.print()" class="btn btn-primary">
                        🖨️ Cetak Laporan
                    </button>
                </div>
            </div>

            <!-- Date Filter (Hidden for now) -->
            <div class="filters">
                <form method="GET" style="display: flex; gap: 15px; align-items: end;">
                    <div>
                        <label style="font-size: 12px; color: #6b7280; text-transform: uppercase; font-weight: 500;">Dari Tanggal:</label>
                        <input type="date" name="start_date" value="<?php echo $start_date; ?>"
                            style="padding: 8px 12px; border: 1px solid #e2e8f0; border-radius: 6px; font-size: 14px;">
                    </div>
                    <div>
                        <label style="font-size: 12px; color: #6b7280; text-transform: uppercase; font-weight: 500;">Sampai Tanggal:</label>
                        <input type="date" name="end_date" value="<?php echo $end_date; ?>"
                            style="padding: 8px 12px; border: 1px solid #e2e8f0; border-radius: 6px; font-size: 14px;">
                    </div>
                    <button type="submit" class="btn btn-primary">Tampilkan</button>
                </form>
            </div>

            <!-- Top Menu Section -->
            <div class="report-section">
                <h2>🏆 Top 10 Menu Terlaris</h2>
                <div class="report-content">
                    <?php if (empty($top_menus)): ?>
                        <div class="empty-state">
                            <div class="empty-state-icon">📈</div>
                            <h3>Belum ada penjualan</h3>
                            <p>Data penjualan akan muncul setelah ada transaksi</p>
                        </div>
                    <?php else: ?>
                        <table class="modern-table">
                            <thead>
                                <tr>
                                    <th>Menu</th>
                                    <th>Kategori</th>
                                    <th class="text-center">Terjual</th>
                                    <th class="text-right">Pendapatan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($top_menus as $menu): ?>
                                    <tr>
                                        <td>
                                            <div class="menu-name"><?php echo htmlspecialchars($menu['name']); ?></div>
                                        </td>
                                        <td>
                                            <span class="category-badge"><?php echo htmlspecialchars($menu['category']); ?></span>
                                        </td>
                                        <td class="text-center">
                                            <span class="sold-count"><?php echo $menu['total_sold']; ?></span>
                                        </td>
                                        <td class="text-right">
                                            <span class="revenue-highlight">Rp <?php echo number_format($menu['revenue'], 0, ',', '.'); ?></span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Low Stock Section -->
            <?php if (!empty($low_stock)): ?>
                <div class="report-section">
                    <h2>⚠️ Stok Menipis</h2>
                    <div class="report-content">
                        <?php foreach ($low_stock as $item): ?>
                            <div class="alert-modern <?php echo $item['stock'] == 0 ? 'alert-critical' : 'alert-warning'; ?>">
                                <span style="font-size: 18px;"><?php echo $item['stock'] == 0 ? '🚨' : '⚠️'; ?></span>
                                <div>
                                    <strong><?php echo htmlspecialchars($item['name']); ?></strong>
                                    <div style="font-size: 14px; margin-top: 2px;">
                                        Stok: <span class="stock-status <?php echo $item['stock'] == 0 ? 'stock-critical' : 'stock-warning'; ?>">
                                            <?php echo $item['stock']; ?> <?php echo $item['stock'] == 0 ? 'HABIS!' : 'tersisa'; ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Unsold Menu Section -->
            <?php if (!empty($no_sales)): ?>
                <div class="report-section">
                    <h2>📉 Menu Tidak Laku</h2>
                    <div class="report-content">
                        <p style="color: #6b7280; margin-bottom: 20px;">Menu berikut belum pernah dipesan dan mungkin perlu evaluasi:</p>
                        <table class="modern-table">
                            <thead>
                                <tr>
                                    <th>Menu</th>
                                    <th>Kategori</th>
                                    <th class="text-right">Harga</th>
                                    <th class="text-center">Stok</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($no_sales as $menu): ?>
                                    <tr>
                                        <td>
                                            <div class="menu-name"><?php echo htmlspecialchars($menu['name']); ?></div>
                                        </td>
                                        <td>
                                            <span class="category-badge"><?php echo htmlspecialchars($menu['category']); ?></span>
                                        </td>
                                        <td class="text-right">
                                            <span class="price-tag">Rp <?php echo number_format($menu['price'], 0, ',', '.'); ?></span>
                                        </td>
                                        <td class="text-center"><?php echo $menu['stock']; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </main>
    </div>

    <script>
        // Show print content saat print
        window.addEventListener('beforeprint', function() {
            document.querySelector('.print-only').style.display = 'block';
        });

        window.addEventListener('afterprint', function() {
            document.querySelector('.print-only').style.display = 'none';
        });

        // Auto refresh setiap 5 menit untuk data real-time
        setTimeout(function() {
            location.reload();
        }, 300000);

        // Smooth scroll to sections
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function(e) {
                e.preventDefault();
                document.querySelector(this.getAttribute('href')).scrollIntoView({
                    behavior: 'smooth'
                });
            });
        });
    </script>
</body>

</html>