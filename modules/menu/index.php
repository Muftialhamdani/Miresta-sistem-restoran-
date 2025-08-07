<?php
session_start();
require_once '../../config/database.php';
require_once '../../includes/auth_check.php';

// Check role access
if (!in_array($_SESSION['role'], ['admin', 'manager'])) {
    header("Location: ../dashboard/index.php");
    exit();
}

// Handle menu item actions
if ($_POST) {
    if (isset($_POST['toggle_availability'])) {
        $menu_id = $_POST['menu_id'];
        $current_status = $_POST['current_status'];
        $new_status = $current_status ? 0 : 1;
        
        $stmt = $pdo->prepare("UPDATE menu_items SET is_available = ? WHERE id = ?");
        $stmt->execute([$new_status, $menu_id]);
        
        $message = $new_status ? "Menu item activated" : "Menu item deactivated";
        header("Location: index.php?success=" . urlencode($message));
        exit();
    }
    
    if (isset($_POST['delete_menu'])) {
        $menu_id = $_POST['menu_id'];
        
        // Check if menu item is used in orders
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM order_items WHERE menu_item_id = ?");
        $stmt->execute([$menu_id]);
        $order_count = $stmt->fetchColumn();
        
        if ($order_count > 0) {
            header("Location: index.php?error=" . urlencode("Cannot delete menu item. It has been used in orders."));
            exit();
        }
        
        $stmt = $pdo->prepare("DELETE FROM menu_items WHERE id = ?");
        $stmt->execute([$menu_id]);
        
        header("Location: index.php?success=" . urlencode("Menu item deleted successfully"));
        exit();
    }
}

// Get menu items with categories
$stmt = $pdo->query("
    SELECT mi.*, mc.name as category_name 
    FROM menu_items mi 
    LEFT JOIN menu_categories mc ON mi.category_id = mc.id 
    ORDER BY mc.name, mi.name
");
$menu_items = $stmt->fetchAll();

// Get categories for filter
$stmt = $pdo->query("SELECT * FROM menu_categories ORDER BY name");
$categories = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Menu - MIRESTA</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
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
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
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
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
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
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 30px;
            display: flex;
            gap: 20px;
            align-items: end;
            flex-wrap: wrap;
        }
        
        .filter-group {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }
        
        .filter-group label {
            font-size: 12px;
            color: #6b7280;
            text-transform: uppercase;
            font-weight: 500;
            letter-spacing: 0.5px;
        }
        
        .filter-group select,
        .filter-group input {
            padding: 8px 12px;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            font-size: 14px;
            min-width: 150px;
        }
        
        .filter-group select:focus,
        .filter-group input:focus {
            outline: none;
            border-color: #6366f1;
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
        }
        
        .menu-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 20px;
        }
        
        .menu-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
            transition: all 0.3s ease;
            border: 2px solid #f8fafc;
        }
        
        .menu-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 20px rgba(0,0,0,0.15);
        }
        
        .menu-card.unavailable {
            opacity: 0.6;
            background: #f8fafc;
            border-color: #e2e8f0;
        }
        
        .menu-image {
            width: 100%;
            height: 200px;
            background: linear-gradient(135deg, #f1f5f9 0%, #e2e8f0 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 48px;
            position: relative;
        }
        
        .menu-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .menu-info {
            padding: 20px;
        }
        
        .menu-name {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 10px;
            color: #1f2937;
        }
        
        .menu-description {
            color: #6b7280;
            margin-bottom: 15px;
            font-size: 14px;
            line-height: 1.5;
        }
        
        .menu-price {
            font-size: 20px;
            font-weight: 700;
            color: #6366f1;
            margin-bottom: 15px;
        }
        
        .menu-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding: 10px;
            background: #f8fafc;
            border-radius: 8px;
        }
        
        .stock-info {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
            font-weight: 500;
        }
        
        .stock-low {
            color: #ef4444;
        }
        
        .stock-normal {
            color: #10b981;
        }
        
        .category-badge {
            background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .menu-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        
        .btn-small {
            padding: 6px 12px;
            font-size: 12px;
            border-radius: 6px;
            text-decoration: none;
            border: none;
            cursor: pointer;
            transition: all 0.3s ease;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            flex: 1;
            justify-content: center;
            min-width: 70px;
        }
        
        .btn-edit {
            background: #f59e0b;
            color: white;
        }
        
        .btn-edit:hover {
            background: #d97706;
            transform: translateY(-1px);
        }
        
        .btn-toggle {
            background: #10b981;
            color: white;
        }
        
        .btn-toggle:hover {
            background: #059669;
            transform: translateY(-1px);
        }
        
        .btn-toggle.deactivate {
            background: #6b7280;
        }
        
        .btn-toggle.deactivate:hover {
            background: #4b5563;
        }
        
        .btn-delete {
            background: #ef4444;
            color: white;
        }
        
        .btn-delete:hover {
            background: #dc2626;
            transform: translateY(-1px);
        }
        
        .empty-state {
            grid-column: 1 / -1;
            text-align: center;
            padding: 60px 20px;
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .empty-state-icon {
            font-size: 64px;
            margin-bottom: 20px;
            opacity: 0.5;
        }
        
        .empty-state h3 {
            color: #6b7280;
            margin-bottom: 10px;
            font-size: 24px;
            font-weight: 600;
        }
        
        .empty-state p {
            color: #9ca3af;
            margin-bottom: 30px;
            font-size: 16px;
        }
        
        .alert {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-weight: 500;
        }
        
        .alert-success {
            background: #dcfce7;
            color: #166534;
            border: 1px solid #bbf7d0;
        }
        
        .alert-error {
            background: #fef2f2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }
        
        @media (max-width: 768px) {
            .menu-stats {
                grid-template-columns: 1fr;
            }
            
            .actions-bar {
                flex-direction: column;
                align-items: stretch;
            }
            
            .filters {
                flex-direction: column;
                align-items: stretch;
                gap: 15px;
            }
            
            .filter-group select,
            .filter-group input {
                min-width: auto;
            }
            
            .menu-grid {
                grid-template-columns: 1fr;
            }
            
            .menu-actions {
                flex-direction: column;
            }
            
            .btn-small {
                flex: none;
            }
        }
    </style>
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
                <li><a href="../menu/index.php" class="active">📋 Menu</a></li>
                <li><a href="../reports/index.php">📊 Laporan</a></li>
                <?php endif; ?>
                
                <?php if ($_SESSION['role'] == 'admin' || $_SESSION['role'] == 'cashier'): ?>
                <li><a href="../cashier/index.php">💰 Kasir</a></li>
                <?php endif; ?>
                
                <li><a href="../auth/logout.php">🚪 Logout</a></li>
            </ul>
        </nav>
        
        <main class="content">
            <h1>🍽️ Manajemen Menu</h1>
            
            <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($_GET['success']); ?></div>
            <?php endif; ?>
            
            <?php if (isset($_GET['error'])): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($_GET['error']); ?></div>
            <?php endif; ?>
            
            <div class="menu-stats">
                <div class="stat-card">
                    <h3>Total Menu</h3>
                    <p><?php echo count($menu_items); ?></p>
                </div>
                <div class="stat-card">
                    <h3>Menu Tersedia</h3>
                    <p><?php echo count(array_filter($menu_items, function($m) { return $m['is_available']; })); ?></p>
                </div>
                <div class="stat-card">
                    <h3>Stok Rendah</h3>
                    <p><?php echo count(array_filter($menu_items, function($m) { return $m['stock'] <= 5; })); ?></p>
                </div>
                <div class="stat-card">
                    <h3>Tidak Tersedia</h3>
                    <p><?php echo count(array_filter($menu_items, function($m) { return !$m['is_available']; })); ?></p>
                </div>
            </div>
            
            <div class="actions-bar">
                <div class="stats-info">
                    <h3 style="margin: 0; color: #1f2937; font-size: 18px;">Menu Management</h3>
                    <p style="margin: 5px 0 0 0; color: #6b7280; font-size: 14px;">Kelola semua menu restoran Anda</p>
                </div>
                <div class="main-actions">
                    <a href="categories.php" class="btn btn-secondary">
                        🏷️ Kelola Kategori
                    </a>
                    <a href="add.php" class="btn btn-primary">
                        ➕ Tambah Menu
                    </a>
                </div>
            </div>
            
            <div class="filters">
                <div class="filter-group">
                    <label>Kategori</label>
                    <select id="categoryFilter" onchange="filterMenu()">
                        <option value="">Semua Kategori</option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?php echo $category['id']; ?>"><?php echo $category['name']; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="filter-group">
                    <label>Status</label>
                    <select id="statusFilter" onchange="filterMenu()">
                        <option value="">Semua Status</option>
                        <option value="available">Tersedia</option>
                        <option value="unavailable">Tidak Tersedia</option>
                    </select>
                </div>
                
                <div class="filter-group">
                    <label>Stok</label>
                    <select id="stockFilter" onchange="filterMenu()">
                        <option value="">Semua</option>
                        <option value="low">Stok Rendah (≤5)</option>
                        <option value="empty">Habis (0)</option>
                    </select>
                </div>
                
                <div class="filter-group">
                    <label>Pencarian</label>
                    <input type="text" id="searchFilter" placeholder="Cari menu..." onkeyup="filterMenu()">
                </div>
            </div>
            
            <div class="menu-grid" id="menuGrid">
                <?php if (!empty($menu_items)): ?>
                    <?php foreach ($menu_items as $item): ?>
                        <div class="menu-card <?php echo !$item['is_available'] ? 'unavailable' : ''; ?>" 
                             data-category="<?php echo $item['category_id']; ?>"
                             data-status="<?php echo $item['is_available'] ? 'available' : 'unavailable'; ?>"
                             data-stock="<?php echo $item['stock']; ?>"
                             data-name="<?php echo strtolower($item['name']); ?>">
                            
                            <div class="menu-image">
                                <?php if ($item['image']): ?>
                                    <img src="../../uploads/menu/<?php echo $item['image']; ?>" alt="<?php echo $item['name']; ?>">
                                <?php else: ?>
                                    🍽️
                                <?php endif; ?>
                            </div>
                            
                            <div class="menu-info">
                                <div class="menu-name"><?php echo htmlspecialchars($item['name']); ?></div>
                                <div class="menu-description"><?php echo htmlspecialchars($item['description']); ?></div>
                                <div class="menu-price">Rp <?php echo number_format($item['price'], 0, ',', '.'); ?></div>
                                
                                <div class="menu-meta">
                                    <div class="stock-info">
                                        <span>Stok:</span>
                                        <span class="<?php echo $item['stock'] <= 5 ? 'stock-low' : 'stock-normal'; ?>">
                                            <?php echo $item['stock']; ?>
                                        </span>
                                    </div>
                                    <?php if ($item['category_name']): ?>
                                        <span class="category-badge"><?php echo $item['category_name']; ?></span>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="menu-actions">
                                    <a href="edit.php?id=<?php echo $item['id']; ?>" class="btn-small btn-edit">
                                        ✏️ Edit
                                    </a>
                                    
                                    <form method="POST" style="display: inline; flex: 1;">
                                        <input type="hidden" name="menu_id" value="<?php echo $item['id']; ?>">
                                        <input type="hidden" name="current_status" value="<?php echo $item['is_available']; ?>">
                                        <button type="submit" name="toggle_availability" 
                                                class="btn-small btn-toggle <?php echo $item['is_available'] ? 'deactivate' : ''; ?>">
                                            <?php echo $item['is_available'] ? '❌ Nonaktif' : '✅ Aktif'; ?>
                                        </button>
                                    </form>
                                    
                                    <form method="POST" style="display: inline; flex: 1;" 
                                          onsubmit="return confirm('Yakin ingin menghapus menu ini?')">
                                        <input type="hidden" name="menu_id" value="<?php echo $item['id']; ?>">
                                        <button type="submit" name="delete_menu" class="btn-small btn-delete">
                                            🗑️ Hapus
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-state">
                        <div class="empty-state-icon">🍽️</div>
                        <h3>Belum ada menu</h3>
                        <p>Mulai dengan menambahkan menu pertama Anda</p>
                        <a href="add.php" class="btn btn-primary">Tambah Menu</a>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
    
    <script>
        function filterMenu() {
            const categoryFilter = document.getElementById('categoryFilter').value;
            const statusFilter = document.getElementById('statusFilter').value;
            const stockFilter = document.getElementById('stockFilter').value;
            const searchFilter = document.getElementById('searchFilter').value.toLowerCase();
            
            const menuCards = document.querySelectorAll('.menu-card');
            let visibleCount = 0;
            
            menuCards.forEach(card => {
                let show = true;
                
                // Category filter
                if (categoryFilter && card.dataset.category !== categoryFilter) {
                    show = false;
                }
                
                // Status filter
                if (statusFilter && card.dataset.status !== statusFilter) {
                    show = false;
                }
                
                // Stock filter
                if (stockFilter) {
                    const stock = parseInt(card.dataset.stock);
                    if (stockFilter === 'low' && stock > 5) show = false;
                    if (stockFilter === 'empty' && stock > 0) show = false;
                }
                
                // Search filter
                if (searchFilter && !card.dataset.name.includes(searchFilter)) {
                    show = false;
                }
                
                card.style.display = show ? 'block' : 'none';
                if (show) visibleCount++;
            });
            
            // Show/hide empty state
            const emptyState = document.querySelector('.empty-state');
            if (emptyState) {
                emptyState.style.display = visibleCount === 0 ? 'block' : 'none';
            }
        }
    </script>
</body>
</html>