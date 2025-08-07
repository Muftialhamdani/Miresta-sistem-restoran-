<?php
session_start();
require_once '../../config/database.php';
require_once '../../includes/auth_check.php';

if (!in_array($_SESSION['role'], ['admin', 'manager'])) {
    header("Location: ../dashboard/index.php");
    exit();
}

$menu_id = $_GET['id'] ?? 0;

// Get menu item
$stmt = $pdo->prepare("SELECT * FROM menu_items WHERE id = ?");
$stmt->execute([$menu_id]);
$menu_item = $stmt->fetch();

if (!$menu_item) {
    header("Location: index.php?error=" . urlencode("Menu tidak ditemukan"));
    exit();
}

// Get categories
$stmt = $pdo->query("SELECT * FROM menu_categories ORDER BY name");
$categories = $stmt->fetchAll();

// Handle form submission
if ($_POST && isset($_POST['update_menu'])) {
    try {
        $name = $_POST['name'];
        $description = $_POST['description'];
        $price = $_POST['price'];
        $category_id = $_POST['category_id'];
        $stock = $_POST['stock'];
        $is_available = isset($_POST['is_available']) ? 1 : 0;
        
        $image_name = $menu_item['image']; // Keep current image by default
        
        // Handle image upload
        if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
            $upload_dir = '../../uploads/menu/';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            // Delete old image
            if ($menu_item['image'] && file_exists($upload_dir . $menu_item['image'])) {
                unlink($upload_dir . $menu_item['image']);
            }
            
            $file_extension = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
            $image_name = uniqid() . '.' . $file_extension;
            $upload_path = $upload_dir . $image_name;
            
            if (!move_uploaded_file($_FILES['image']['tmp_name'], $upload_path)) {
                throw new Exception("Failed to upload image");
            }
        }
        
        // Update menu item
        $stmt = $pdo->prepare("
            UPDATE menu_items 
            SET name = ?, description = ?, price = ?, category_id = ?, stock = ?, is_available = ?, image = ?
            WHERE id = ?
        ");
        $stmt->execute([$name, $description, $price, $category_id, $stock, $is_available, $image_name, $menu_id]);
        
        header("Location: index.php?success=" . urlencode("Menu berhasil diperbarui"));
        exit();
        
    } catch (Exception $e) {
        $error = "Error: " . $e->getMessage();
    }
}

// Handle delete image
if (isset($_POST['delete_image'])) {
    if ($menu_item['image']) {
        $upload_dir = '../../uploads/menu/';
        if (file_exists($upload_dir . $menu_item['image'])) {
            unlink($upload_dir . $menu_item['image']);
        }
        
        $stmt = $pdo->prepare("UPDATE menu_items SET image = NULL WHERE id = ?");
        $stmt->execute([$menu_id]);
        
        header("Location: edit.php?id=$menu_id&success=" . urlencode("Gambar berhasil dihapus"));
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Menu - MIRESTA</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .form-container {
            max-width: 900px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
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
        
        .form-header h2 {
            margin: 0;
            color: #1f2937;
            font-size: 18px;
            font-weight: 600;
        }
        
        .form-header p {
            margin: 5px 0 0 0;
            color: #6b7280;
            font-size: 14px;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        
        .form-group.full-width {
            grid-column: 1 / -1;
        }
        
        .form-group label {
            font-size: 12px;
            color: #6b7280;
            text-transform: uppercase;
            font-weight: 500;
            letter-spacing: 0.5px;
        }
        
        .form-group input,
        .form-group select,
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
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #6366f1;
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
        }
        
        .form-group textarea {
            height: 120px;
            resize: vertical;
            font-family: inherit;
        }
        
        .checkbox-container {
            background: #f8fafc;
            padding: 20px;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            margin-bottom: 20px;
        }
        
        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .checkbox-group input[type="checkbox"] {
            width: 18px;
            height: 18px;
            accent-color: #6366f1;
        }
        
        .checkbox-group label {
            font-size: 14px;
            color: #1f2937;
            font-weight: 500;
            cursor: pointer;
            text-transform: none;
            letter-spacing: normal;
        }
        
        .image-upload-section {
            background: #f8fafc;
            padding: 25px;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            margin-bottom: 20px;
        }
        
        .image-upload-section h3 {
            margin: 0 0 15px 0;
            color: #1f2937;
            font-size: 16px;
            font-weight: 600;
        }
        
        .current-image-container {
            margin-bottom: 20px;
        }
        
        .current-image {
            width: 100%;
            max-width: 300px;
            height: 200px;
            border-radius: 12px;
            overflow: hidden;
            margin-bottom: 15px;
            position: relative;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        
        .current-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .current-image-label {
            font-size: 14px;
            color: #1f2937;
            font-weight: 600;
            margin-bottom: 10px;
        }
        
        .image-actions {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .image-preview {
            width: 100%;
            max-width: 300px;
            height: 200px;
            border: 2px dashed #d1d5db;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: white;
            margin-bottom: 15px;
            overflow: hidden;
            transition: all 0.3s ease;
        }
        
        .image-preview:hover {
            border-color: #6366f1;
            background: #f8fafc;
        }
        
        .image-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .image-preview-placeholder {
            text-align: center;
            color: #9ca3af;
        }
        
        .image-preview-placeholder .icon {
            font-size: 48px;
            margin-bottom: 10px;
        }
        
        .image-upload-input {
            position: relative;
            overflow: hidden;
            display: inline-block;
        }
        
        .image-upload-input input[type="file"] {
            position: absolute;
            left: -9999px;
        }
        
        .image-upload-label {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
            color: white;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 500;
            font-size: 14px;
            transition: all 0.3s ease;
        }
        
        .image-upload-label:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 15px rgba(99, 102, 241, 0.3);
        }
        
        .image-info {
            margin-top: 10px;
            font-size: 12px;
            color: #6b7280;
        }
        
        .form-actions {
            display: flex;
            gap: 15px;
            justify-content: flex-end;
            margin-top: 40px;
            padding-top: 25px;
            border-top: 1px solid #e2e8f0;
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
            min-width: 120px;
            justify-content: center;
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
        
        .btn-danger {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
            padding: 8px 16px;
            font-size: 12px;
            min-width: auto;
        }
        
        .btn-danger:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 15px rgba(239, 68, 68, 0.3);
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
        
        .required {
            color: #ef4444;
        }
        
        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .form-header {
                flex-direction: column;
                align-items: stretch;
                text-align: center;
            }
            
            .form-actions {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
            }
            
            .image-preview,
            .current-image {
                max-width: 100%;
            }
            
            .image-actions {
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
            <h1>✏️ Edit Menu</h1>
            
            <?php if (isset($error)): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($_GET['success']); ?></div>
            <?php endif; ?>
            
            <div class="form-header">
                <div>
                    <h2>Form Edit Menu</h2>
                    <p>Perbarui informasi menu untuk restoran Anda</p>
                </div>
                <div>
                    <a href="index.php" class="btn btn-secondary">
                        ← Kembali ke Menu
                    </a>
                </div>
            </div>
            
            <div class="form-container">
                <form method="POST" enctype="multipart/form-data">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="name">Nama Menu <span class="required">*</span></label>
                            <input type="text" id="name" name="name" required 
                                   placeholder="Masukkan nama menu"
                                   value="<?php echo htmlspecialchars($menu_item['name']); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="category_id">Kategori <span class="required">*</span></label>
                            <select id="category_id" name="category_id" required>
                                <option value="">Pilih Kategori</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?php echo $category['id']; ?>"
                                            <?php echo ($menu_item['category_id'] == $category['id']) ? 'selected' : ''; ?>>
                                        <?php echo $category['name']; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group full-width">
                        <label for="description">Deskripsi Menu</label>
                        <textarea id="description" name="description" 
                                  placeholder="Jelaskan menu ini secara detail..."><?php echo htmlspecialchars($menu_item['description']); ?></textarea>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="price">Harga (Rp) <span class="required">*</span></label>
                            <input type="number" id="price" name="price" min="0" required
                                   placeholder="0"
                                   value="<?php echo $menu_item['price']; ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="stock">Stok <span class="required">*</span></label>
                            <input type="number" id="stock" name="stock" min="0" required
                                   placeholder="0"
                                   value="<?php echo $menu_item['stock']; ?>">
                        </div>
                    </div>
                    
                    <div class="image-upload-section">
                        <h3>🖼️ Gambar Menu</h3>
                        
                        <?php if ($menu_item['image']): ?>
                            <div class="current-image-container">
                                <div class="current-image-label">Gambar Saat Ini:</div>
                                <div class="current-image">
                                    <img src="../../uploads/menu/<?php echo $menu_item['image']; ?>" alt="Current Image">
                                </div>
                                <div class="image-actions">
                                    <form method="POST" style="display: inline;" 
                                          onsubmit="return confirm('Yakin ingin menghapus gambar?')">
                                        <button type="submit" name="delete_image" class="btn btn-danger">
                                            🗑️ Hapus Gambar
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <div class="image-preview" id="imagePreview">
                            <div class="image-preview-placeholder">
                                <div class="icon">🍽️</div>
                                <div>Preview gambar baru</div>
                            </div>
                        </div>
                        <div class="image-upload-input">
                            <input type="file" id="image" name="image" accept="image/*" onchange="previewImage(this)">
                            <label for="image" class="image-upload-label">
                                📁 Pilih Gambar Baru
                            </label>
                        </div>
                        <div class="image-info">
                            Format yang didukung: JPG, PNG, GIF • Maksimal ukuran: 2MB
                        </div>
                    </div>
                    
                    <div class="checkbox-container">
                        <div class="checkbox-group">
                            <input type="checkbox" id="is_available" name="is_available" 
                                   <?php echo $menu_item['is_available'] ? 'checked' : ''; ?>>
                            <label for="is_available">Menu tersedia untuk pesanan</label>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <a href="index.php" class="btn btn-secondary">
                            ❌ Batal
                        </a>
                        <button type="submit" name="update_menu" class="btn btn-primary">
                            ✅ Perbarui Menu
                        </button>
                    </div>
                </form>
            </div>
        </main>
    </div>
    
    <script>
        function previewImage(input) {
            const preview = document.getElementById('imagePreview');
            
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    preview.innerHTML = `<img src="${e.target.result}" alt="Preview">`;
                }
                
                reader.readAsDataURL(input.files[0]);
            } else {
                preview.innerHTML = `
                    <div class="image-preview-placeholder">
                        <div class="icon">🍽️</div>
                        <div>Preview gambar baru</div>
                    </div>
                `;
            }
        }
        
        // Format input harga
        document.getElementById('price').addEventListener('input', function(e) {
            let value = e.target.value;
            if (value) {
                // Remove non-digits
                value = value.replace(/\D/g, '');
                // Add thousands separator
                e.target.value = value.replace(/\B(?=(\d{3})+(?!\d))/g, '');
            }
        });
    </script>
</body>
</html>