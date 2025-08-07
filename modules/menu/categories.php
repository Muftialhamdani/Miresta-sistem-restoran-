<?php
session_start();
require_once '../../config/database.php';
require_once '../../includes/auth_check.php';

if (!in_array($_SESSION['role'], ['admin', 'manager'])) {
    header("Location: ../dashboard/index.php");
    exit();
}

// Handle category actions
if ($_POST) {
    if (isset($_POST['add_category'])) {
        $name = trim($_POST['name']);
        $description = trim($_POST['description']);
        
        if (!empty($name)) {
            $stmt = $pdo->prepare("INSERT INTO menu_categories (name, description) VALUES (?, ?)");
            $stmt->execute([$name, $description]);
            
            header("Location: categories.php?success=" . urlencode("Kategori berhasil ditambahkan"));
            exit();
        }
    }
    
    if (isset($_POST['update_category'])) {
        $id = $_POST['category_id'];
        $name = trim($_POST['name']);
        $description = trim($_POST['description']);
        
        if (!empty($name)) {
            $stmt = $pdo->prepare("UPDATE menu_categories SET name = ?, description = ? WHERE id = ?");
            $stmt->execute([$name, $description, $id]);
            
            header("Location: categories.php?success=" . urlencode("Kategori berhasil diperbarui"));
            exit();
        }
    }
    
    if (isset($_POST['delete_category'])) {
        $id = $_POST['category_id'];
        
        // Check if category has menu items
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM menu_items WHERE category_id = ?");
        $stmt->execute([$id]);
        $menu_count = $stmt->fetchColumn();
        
        if ($menu_count > 0) {
            header("Location: categories.php?error=" . urlencode("Tidak dapat menghapus kategori. Masih ada menu yang menggunakan kategori ini."));
            exit();
        }
        
        $stmt = $pdo->prepare("DELETE FROM menu_categories WHERE id = ?");
        $stmt->execute([$id]);
        
        header("Location: categories.php?success=" . urlencode("Kategori berhasil dihapus"));
        exit();
    }
}

// Get categories with menu count
$stmt = $pdo->query("
    SELECT mc.*, COUNT(mi.id) as menu_count 
    FROM menu_categories mc 
    LEFT JOIN menu_items mi ON mc.id = mi.category_id 
    GROUP BY mc.id 
    ORDER BY mc.name
");
$categories = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Kategori - MIRESTA</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .categories-container {
            display: grid;
            grid-template-columns: 1fr 400px;
            gap: 30px;
        }
        
        .categories-list {
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .categories-list h2 {
            margin: 0 0 25px 0;
            color: #1f2937;
            font-size: 20px;
            font-weight: 600;
        }
        
        .category-form {
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            height: fit-content;
        }
        
        .category-form h3 {
            margin: 0 0 25px 0;
            color: #1f2937;
            font-size: 18px;
            font-weight: 600;
        }
        
        .category-card {
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            transition: all 0.3s ease;
            background: white;
        }
        
        .category-card:hover {
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            transform: translateY(-1px);
        }
        
        .category-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
        }
        
        .category-name {
            font-size: 18px;
            font-weight: 600;
            color: #1f2937;
        }
        
        .menu-count {
            background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .category-description {
            color: #6b7280;
            margin-bottom: 20px;
            font-size: 14px;
            line-height: 1.5;
        }
        
        .category-actions {
            display: flex;
            gap: 10px;
        }
        
        .btn-small {
            padding: 8px 16px;
            font-size: 12px;
            border-radius: 8px;
            text-decoration: none;
            border: none;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        
        .btn-edit {
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            color: white;
        }
        
        .btn-edit:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 15px rgba(245, 158, 11, 0.3);
        }
        
        .btn-delete {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
        }
        
        .btn-delete:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 15px rgba(239, 68, 68, 0.3);
        }
        
        .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin-bottom: 20px;
        }
        
        .form-group label {
            font-size: 12px;
            color: #6b7280;
            text-transform: uppercase;
            font-weight: 500;
            letter-spacing: 0.5px;
        }
        
        .form-group input,
        .form-group textarea {
            padding: 12px 16px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            font-size: 14px;
            color: #1f2937;
            background: white;
            transition: all 0.3s ease;
        }
        
        .form-group input:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #6366f1;
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
        }
        
        .form-group textarea {
            height: 100px;
            resize: vertical;
            font-family: inherit;
        }
        
        .form-actions {
            display: flex;
            gap: 12px;
            margin-top: 25px;
        }
        
        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            font-size: 14px;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            justify-content: center;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
            color: white;
            flex: 1;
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
        
        .alert {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 25px;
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
        
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #6b7280;
        }
        
        .empty-state p {
            font-size: 16px;
            margin: 0;
        }
        
        .required {
            color: #ef4444;
        }
        
        .back-button-container {
            margin-top: 30px;
            text-align: center;
        }
        
        .form-header {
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
        
        .form-header h1 {
            margin: 0;
            color: #1f2937;
            font-size: 24px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .form-header p {
            margin: 5px 0 0 0;
            color: #6b7280;
            font-size: 14px;
        }
        
        @media (max-width: 768px) {
            .categories-container {
                grid-template-columns: 1fr;
                gap: 20px;
            }
            
            .categories-list,
            .category-form {
                padding: 20px;
            }
            
            .category-actions {
                flex-direction: column;
            }
            
            .btn-small {
                width: 100%;
                justify-content: center;
            }
            
            .form-header {
                flex-direction: column;
                align-items: stretch;
                text-align: center;
            }
            
            .form-actions {
                flex-direction: column;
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
            <div class="form-header">
                <div>
                    <h1>🏷️ Kelola Kategori Menu</h1>
                    <p>Kelola kategori menu untuk mengorganizir item menu restoran</p>
                </div>
                <div>
                    <a href="index.php" class="btn btn-secondary">
                        ← Kembali ke Menu
                    </a>
                </div>
            </div>
            
            <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($_GET['success']); ?></div>
            <?php endif; ?>
            
            <?php if (isset($_GET['error'])): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($_GET['error']); ?></div>
            <?php endif; ?>
            
            <div class="categories-container">
                <div class="categories-list">
                    <h2>Daftar Kategori</h2>
                    
                    <?php if (empty($categories)): ?>
                        <div class="empty-state">
                            <p>Belum ada kategori menu yang tersedia</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($categories as $category): ?>
                            <div class="category-card" id="category-<?php echo $category['id']; ?>">
                                <div class="category-header">
                                    <div class="category-name"><?php echo htmlspecialchars($category['name']); ?></div>
                                    <div class="menu-count"><?php echo $category['menu_count']; ?> menu</div>
                                </div>
                                
                                <?php if ($category['description']): ?>
                                    <div class="category-description"><?php echo htmlspecialchars($category['description']); ?></div>
                                <?php endif; ?>
                                
                                <div class="category-actions">
                                    <button onclick="editCategory(<?php echo $category['id']; ?>, '<?php echo htmlspecialchars($category['name'], ENT_QUOTES); ?>', '<?php echo htmlspecialchars($category['description'], ENT_QUOTES); ?>')" 
                                            class="btn-small btn-edit">✏️ Edit</button>
                                    
                                    <?php if ($category['menu_count'] == 0): ?>
                                        <form method="POST" style="display: inline;" 
                                              onsubmit="return confirm('Yakin ingin menghapus kategori ini?')">
                                            <input type="hidden" name="category_id" value="<?php echo $category['id']; ?>">
                                            <button type="submit" name="delete_category" class="btn-small btn-delete">🗑️ Hapus</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                
                <div class="category-form">
                    <h3 id="form-title">Tambah Kategori Baru</h3>
                    
                    <form method="POST" id="categoryForm">
                        <input type="hidden" id="category_id" name="category_id">
                        
                        <div class="form-group">
                            <label for="name">Nama Kategori <span class="required">*</span></label>
                            <input type="text" id="name" name="name" required 
                                   placeholder="Masukkan nama kategori">
                        </div>
                        
                        <div class="form-group">
                            <label for="description">Deskripsi</label>
                            <textarea id="description" name="description" 
                                      placeholder="Deskripsi kategori (opsional)"></textarea>
                        </div>
                        
                        <div class="form-actions">
                            <button type="button" id="cancel-btn" onclick="cancelEdit()" 
                                    style="display: none;" class="btn btn-secondary">❌ Batal</button>
                            <button type="submit" id="submit-btn" name="add_category" class="btn btn-primary">
                                ✅ Tambah Kategori
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </main>
    </div>
    
    <script>
        function editCategory(id, name, description) {
            document.getElementById('form-title').textContent = 'Edit Kategori';
            document.getElementById('category_id').value = id;
            document.getElementById('name').value = name;
            document.getElementById('description').value = description;
            document.getElementById('submit-btn').name = 'update_category';
            document.getElementById('submit-btn').innerHTML = '✅ Perbarui Kategori';
            document.getElementById('cancel-btn').style.display = 'inline-flex';
            
            // Scroll to form
            document.getElementById('categoryForm').scrollIntoView({ behavior: 'smooth' });
        }
        
        function cancelEdit() {
            document.getElementById('form-title').textContent = 'Tambah Kategori Baru';
            document.getElementById('category_id').value = '';
            document.getElementById('name').value = '';
            document.getElementById('description').value = '';
            document.getElementById('submit-btn').name = 'add_category';
            document.getElementById('submit-btn').innerHTML = '✅ Tambah Kategori';
            document.getElementById('cancel-btn').style.display = 'none';
        }
    </script>
</body>
</html>