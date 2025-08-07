<?php
$role = $_SESSION['role'];
?>
<aside class="sidebar">
    <ul>
        <li><a href="../../modules/Dashboard/dashboard.php">Dashboard</a></li>

        <?php if ($role === 'admin'): ?>
            <li><a href="../../modules/users/index.php">Manajemen Pengguna</a></li>
            <li><a href="../../modules/tables/index.php">Manajemen Meja</a></li>
            <li><a href="../../modules/menus/index.php">Manajemen Menu</a></li>
            <li><a href="../../modules/reports/index.php">Laporan</a></li>
        <?php endif; ?>

        <?php if ($role === 'waiter' || $role === 'admin'): ?>
            <li><a href="../../modules/orders/index.php">Pesanan</a></li>
        <?php endif; ?>

        <?php if ($role === 'cashier' || $role === 'admin'): ?>
            <li><a href="../../modules/payments/index.php">Pembayaran</a></li>
        <?php endif; ?>

        <?php if ($role === 'kitchen' || $role === 'admin'): ?>
            <li><a href="../../modules/kitchen/index.php">Dapur</a></li>
        <?php endif; ?>
    </ul>
</aside>

<style>
.sidebar {
    width: 220px;
    background-color: #34495e;
    color: white;
    padding-top: 1rem;
    min-height: 100vh;
}

.sidebar ul {
    list-style-type: none;
    padding: 0;
}

.sidebar ul li {
    border-bottom: 1px solid #2c3e50;
}

.sidebar ul li a {
    display: block;
    color: white;
    text-decoration: none;
    padding: 12px 20px;
    transition: background 0.3s;
}

.sidebar ul li a:hover {
    background-color: #2c3e50;
}
</style>
