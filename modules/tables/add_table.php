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

// Handle form submission
if ($_POST && isset($_POST['add_table'])) {
    $table_number = trim($_POST['table_number']);
    $capacity = (int)$_POST['capacity'];
    
    // Validation
    if (empty($table_number)) {
        $error = "Nomor meja tidak boleh kosong";
    } elseif ($capacity < 1 || $capacity > 20) {
        $error = "Kapasitas meja harus antara 1-20 orang";
    } else {
        // Check if table number already exists
        $check_stmt = $pdo->prepare("SELECT id FROM tables WHERE table_number = ?");
        $check_stmt->execute([$table_number]);
        
        if ($check_stmt->fetch()) {
            $error = "Nomor meja sudah ada, gunakan nomor lain";
        } else {
            // Insert new table
            $stmt = $pdo->prepare("INSERT INTO tables (table_number, capacity, status) VALUES (?, ?, 'available')");
            
            if ($stmt->execute([$table_number, $capacity])) {
                header("Location: meja.php?success=Meja berhasil ditambahkan");
                exit();
            } else {
                $error = "Gagal menambahkan meja";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Tambah Meja - MIRESTA</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        .form-container {
            max-width: 500px;
            margin: 20px auto;
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .form-group {
            margin-bottom: 20px;
        }
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
        }
        .form-group input, .form-group select {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 16px;
        }
        .btn {
            padding: 12px 20px;
            margin: 5px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            font-size: 16px;
        }
        .btn-primary {
            background: #007bff;
            color: white;
        }
        .btn-secondary {
            background: #6c757d;
            color: white;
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
            <h1>Tambah Meja Baru</h1>
            
            <div class="form-container">
                <?php if ($error): ?>
                    <div class="alert alert-error"><?php echo $error; ?></div>
                <?php endif; ?>
                
                <form method="POST">
                    <div class="form-group">
                        <label for="table_number">Nomor Meja:</label>
                        <input type="text" id="table_number" name="table_number" 
                               value="<?php echo isset($_POST['table_number']) ? htmlspecialchars($_POST['table_number']) : ''; ?>" 
                               placeholder="Contoh: T01, Meja 1, dll" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="capacity">Kapasitas (Jumlah Orang):</label>
                        <select id="capacity" name="capacity" required>
                            <option value="">Pilih Kapasitas</option>
                            <?php for ($i = 1; $i <= 20; $i++): ?>
                                <option value="<?php echo $i; ?>" 
                                        <?php echo (isset($_POST['capacity']) && $_POST['capacity'] == $i) ? 'selected' : ''; ?>>
                                    <?php echo $i; ?> Orang
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <button type="submit" name="add_table" class="btn btn-primary">Tambah Meja</button>
                        <a href="meja.php" class="btn btn-secondary">Kembali</a>
                    </div>
                </form>
            </div>
        </main>
    </div>
</body>
</html>