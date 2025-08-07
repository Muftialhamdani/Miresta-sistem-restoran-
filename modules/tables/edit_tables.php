<?php
session_start();
require_once '../../config/database.php';
require_once '../../includes/auth_check.php';

// Check admin access only
if ($_SESSION['role'] !== 'admin') {
    header("Location: ../dashboard/dashboard.php");
    exit();
}

$error = '';
$success = '';

// Handle edit form submission
if ($_POST && isset($_POST['edit_table'])) {
    $table_id = (int)$_POST['table_id'];
    $table_number = trim($_POST['table_number']);
    $capacity = (int)$_POST['capacity'];
    
    // Validation
    if (empty($table_number)) {
        $error = "Nomor meja tidak boleh kosong";
    } elseif ($capacity < 1 || $capacity > 20) {
        $error = "Kapasitas meja harus antara 1-20 orang";
    } else {
        // Check if table number already exists for other tables
        $check_stmt = $pdo->prepare("SELECT id FROM tables WHERE table_number = ? AND id != ?");
        $check_stmt->execute([$table_number, $table_id]);
        
        if ($check_stmt->fetch()) {
            $error = "Nomor meja sudah digunakan oleh meja lain";
        } else {
            // Update table
            $stmt = $pdo->prepare("UPDATE tables SET table_number = ?, capacity = ? WHERE id = ?");
            
            if ($stmt->execute([$table_number, $capacity, $table_id])) {
                $success = "Meja berhasil diperbarui";
            } else {
                $error = "Gagal memperbarui meja";
            }
        }
    }
}

// Handle delete table
if ($_POST && isset($_POST['delete_table'])) {
    $table_id = (int)$_POST['table_id'];
    
    // Check if table has active orders
    $check_orders = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE table_id = ? AND status IN ('pending', 'preparing', 'ready')");
    $check_orders->execute([$table_id]);
    $active_orders = $check_orders->fetchColumn();
    
    if ($active_orders > 0) {
        $error = "Tidak dapat menghapus meja yang memiliki pesanan aktif";
    } else {
        $stmt = $pdo->prepare("DELETE FROM tables WHERE id = ?");
        if ($stmt->execute([$table_id])) {
            $success = "Meja berhasil dihapus";
        } else {
            $error = "Gagal menghapus meja";
        }
    }
}

// Get all tables
$stmt = $pdo->query("SELECT * FROM tables ORDER BY table_number");
$tables = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Edit Meja - MIRESTA</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        .tables-container {
            max-width: 800px;
            margin: 20px auto;
        }
        .table-edit-card {
            background: white;
            margin: 15px 0;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            border-left: 4px solid #007bff;
        }
        .table-edit-form {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr auto auto;
            gap: 15px;
            align-items: center;
        }
        .form-group {
            display: flex;
            flex-direction: column;
        }
        .form-group label {
            font-weight: bold;
            margin-bottom: 5px;
            font-size: 14px;
        }
        .form-group input, .form-group select {
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
        }
        .btn {
            padding: 8px 12px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            font-size: 14px;
            margin: 2px;
        }
        .btn-primary {
            background: #007bff;
            color: white;
        }
        .btn-danger {
            background: #dc3545;
            color: white;
        }
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        .status-badge {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: bold;
        }
        .status-available {
            background: #d4edda;
            color: #155724;
        }
        .status-occupied {
            background: #f8d7da;
            color: #721c24;
        }
        .alert {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 5px;
        }
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .table-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }
        @media (max-width: 768px) {
            .table-edit-form {
                grid-template-columns: 1fr;
                gap: 10px;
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
                <li><a href="meja.php">🪑 Manajemen Meja</a></li>
                <li><a href="../orders/Pesanan.php">📝 Pesanan</a></li>
                <li><a href="../kitchen/index.php">🍳 Dapur</a></li>
                <li><a href="../menu/index.php">📋 Menu</a></li>
                <li><a href="../reports/index.php">📊 Laporan</a></li>
                <li><a href="../cashier/index.php">💰 Kasir</a></li>
                <li><a href="../auth/logout.php">🚪 Logout</a></li>
            </ul>
        </nav>
        
        <main class="content">
            <div class="table-header">
                <h1>Edit Meja</h1>
                <a href="meja.php" class="btn btn-secondary">Kembali ke Manajemen Meja</a>
            </div>
            
            <div class="tables-container">
                <?php if ($error): ?>
                    <div class="alert alert-error"><?php echo $error; ?></div>
                <?php endif; ?>
                
                <?php if ($success): ?>
                    <div class="alert alert-success"><?php echo $success; ?></div>
                <?php endif; ?>
                
                <?php if (empty($tables)): ?>
                    <p>Belum ada meja yang tersedia. <a href="add_table.php">Tambah meja pertama</a></p>
                <?php else: ?>
                    <?php foreach ($tables as $table): ?>
                        <div class="table-edit-card">
                            <form method="POST" class="table-edit-form">
                                <input type="hidden" name="table_id" value="<?php echo $table['id']; ?>">
                                
                                <div class="form-group">
                                    <label>Nomor Meja:</label>
                                    <input type="text" name="table_number" 
                                           value="<?php echo htmlspecialchars($table['table_number']); ?>" required>
                                </div>
                                
                                <div class="form-group">
                                    <label>Kapasitas:</label>
                                    <select name="capacity" required>
                                        <?php for ($i = 1; $i <= 20; $i++): ?>
                                            <option value="<?php echo $i; ?>" 
                                                    <?php echo ($table['capacity'] == $i) ? 'selected' : ''; ?>>
                                                <?php echo $i; ?> Orang
                                            </option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                                
                                <div class="form-group">
                                    <label>Status:</label>
                                    <span class="status-badge status-<?php echo $table['status']; ?>">
                                        <?php echo ucfirst($table['status']); ?>
                                    </span>
                                </div>
                                
                                <div>
                                    <button type="submit" name="edit_table" class="btn btn-primary">
                                        Update
                                    </button>
                                </div>
                                
                                <div>
                                    <?php if ($table['status'] == 'available'): ?>
                                        <button type="submit" name="delete_table" class="btn btn-danger"
                                                onclick="return confirm('Yakin ingin menghapus meja <?php echo htmlspecialchars($table['table_number']); ?>? Tindakan ini tidak dapat dibatalkan.')">
                                            Hapus
                                        </button>
                                    <?php else: ?>
                                        <small style="color: #666;">Tidak dapat dihapus (sedang digunakan)</small>
                                    <?php endif; ?>
                                </div>
                            </form>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
                
                <div style="text-align: center; margin-top: 30px;">
                    <a href="add_table.php" class="btn btn-primary">Tambah Meja Baru</a>
                </div>
            </div>
        </main>
    </div>
</body>
</html>