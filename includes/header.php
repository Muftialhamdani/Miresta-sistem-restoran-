<?php
// Pastikan session sudah aktif
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>
<header class="header-bar">
    <div class="logo">
        <h2>MIRESTA</h2>
    </div>
    <div class="user-info">
        <span>Halo, <?php echo ucfirst($_SESSION['role']); ?></span>
        <a href="../../modules/auth/logout.php" class="logout-btn">Logout</a>
    </div>
</header>

<style>
.header-bar {
    background-color: #2980b9;
    color: white;
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 1rem 2rem;
    box-shadow: 0 2px 6px rgba(0,0,0,0.1);
}

.header-bar .logo h2 {
    margin: 0;
    font-weight: bold;
    font-size: 1.5rem;
}

.header-bar .user-info {
    display: flex;
    align-items: center;
    gap: 15px;
}

.logout-btn {
    background: white;
    color: #2980b9;
    padding: 6px 12px;
    border-radius: 6px;
    text-decoration: none;
    font-weight: 600;
    transition: 0.3s;
}

.logout-btn:hover {
    background: #e0e0e0;
}
</style>
