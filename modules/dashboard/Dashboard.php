<?php
session_start();
require_once '../../config/database.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../../index.php");
    exit();
}

$role = $_SESSION['role'];

// Ambil statistik
try {
    $tables_occupied = $pdo->query("SELECT COUNT(*) FROM tables WHERE status = 'occupied'")->fetchColumn();
    $tables_total = $pdo->query("SELECT COUNT(*) FROM tables")->fetchColumn();
    $pending_orders = $pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('pending', 'cooking')")->fetchColumn();
    $today_revenue = $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE DATE(payment_time) = CURDATE()")->fetchColumn();
} catch(PDOException $e) {
    $tables_occupied = 0;
    $tables_total = 0;
    $pending_orders = 0;
    $today_revenue = 0;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard MIRESTA</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
    <div class="dashboard">
        <nav class="sidebar">
            <h3>MIRESTA</h3>
            <ul>
                <li><a href="dashboard.php" class="active">🏠 Dashboard</a></li>
                <?php if ($role == 'admin' || $role == 'waiter'): ?>
                <li><a href="../tables/meja.php">🪑 Manajemen Meja</a></li>
                <li><a href="../orders/Pesanan.php">📝 Pesanan</a></li>
                <?php endif; ?>
                
                <?php if ($role == 'admin' || $role == 'kitchen'): ?>
                <li><a href="../kitchen/index.php">🍳 Dapur</a></li>
                <?php endif; ?>
                
                <?php if ($role == 'admin'): ?>
                <li><a href="../menu/index.php">📋 Menu</a></li>
                <li><a href="../reports/index.php">📊 Laporan</a></li>
                <?php endif; ?>
                
                <?php if ($role == 'admin' || $role == 'cashier'): ?>
                <li><a href="../cashier/index.php">💰 Kasir</a></li>
                <?php endif; ?>
                
                <li><a href="../auth/logout.php">🚪 Logout</a></li>
            </ul>
        </nav>
        
        <main class="content">
            <h1>Selamat Datang, <?php echo htmlspecialchars($_SESSION['full_name']); ?></h1>
            <p>Role: <strong><?php echo ucfirst($role); ?></strong></p>
            
            <div class="stats">
                <div class="stat-card">
                    <h3>Meja Terisi</h3>
                    <p><?php echo $tables_occupied; ?> / <?php echo $tables_total; ?></p>
                </div>
                <div class="stat-card">
                    <h3>Pesanan Aktif</h3>
                    <p><?php echo $pending_orders; ?></p>
                </div>
                <div class="stat-card">
                    <h3>Pendapatan Hari Ini</h3>
                    <p>Rp <?php echo number_format($today_revenue, 0, ',', '.'); ?></p>
                </div>
                <div class="stat-card">
                    <h3>Status Server</h3>
                    <p>🟢 Online</p>
                </div>
            </div>
            
            <div class="quick-access">
                <h3>Akses Cepat</h3>
                <div class="quick-access-grid">
                    <?php if ($role == 'admin' || $role == 'waiter'): ?>
                    <a href="../tables/meja.php" class="quick-access-item">
                        <span class="icon">🪑</span>
                        <span class="label">Kelola Meja</span>
                    </a>
                    <?php endif; ?>
                    
                    <?php if ($role == 'admin' || $role == 'kitchen'): ?>
                    <a href="../kitchen/index.php" class="quick-access-item">
                        <span class="icon">🍳</span>
                        <span class="label">Lihat Dapur</span>
                    </a>
                    <?php endif; ?>
                    
                    <?php if ($role == 'admin'): ?>
                    <a href="../menu/index.php" class="quick-access-item">
                        <span class="icon">📋</span>
                        <span class="label">Kelola Menu</span>
                    </a>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
</body>
</html>