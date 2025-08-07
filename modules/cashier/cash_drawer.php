<?php
session_start();
require_once '../../config/database.php';
require_once '../../includes/auth_check.php';

// Only admin can access cash drawer management
if ($_SESSION['role'] !== 'admin') {
    header("Location: ../dashboard/index.php");
    exit();
}

// Create cash_drawer table if not exists
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS cash_drawer (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            opening_amount DECIMAL(10,2) NOT NULL,
            current_amount DECIMAL(10,2) NOT NULL,
            closing_amount DECIMAL(10,2) NULL,
            variance DECIMAL(10,2) DEFAULT 0,
            status ENUM('open', 'closed', 'deleted') DEFAULT 'open',
            notes TEXT,
            closing_notes TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            closed_at TIMESTAMP NULL,
            FOREIGN KEY (user_id) REFERENCES users(id)
        )
    ");
    
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS cash_transactions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            drawer_id INT NOT NULL,
            type ENUM('in', 'out') NOT NULL,
            amount DECIMAL(10,2) NOT NULL,
            description TEXT NOT NULL,
            category VARCHAR(50) NOT NULL,
            user_id INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (drawer_id) REFERENCES cash_drawer(id),
            FOREIGN KEY (user_id) REFERENCES users(id)
        )
    ");
} catch (Exception $e) {
    // Handle table creation error
    error_log("Error creating cash drawer tables: " . $e->getMessage());
}

// Handle cash drawer operations
if ($_POST) {
    try {
        $pdo->beginTransaction();
        
        if (isset($_POST['open_drawer'])) {
            $opening_amount = $_POST['opening_amount'];
            $notes = $_POST['notes'] ?? '';
            $user_id = $_SESSION['user_id'];
            
            // Check if drawer is already open today
            $stmt = $pdo->prepare("SELECT id FROM cash_drawer WHERE DATE(created_at) = CURDATE() AND status = 'open'");
            $stmt->execute();
            
            if ($stmt->fetchColumn()) {
                throw new Exception("Kas sudah dibuka hari ini");
            }
            
            // Insert new cash drawer session
            $stmt = $pdo->prepare("INSERT INTO cash_drawer (user_id, opening_amount, current_amount, status, notes) VALUES (?, ?, ?, 'open', ?)");
            $stmt->execute([$user_id, $opening_amount, $opening_amount, $notes]);
            
            $success = "Kas berhasil dibuka dengan saldo awal Rp " . number_format($opening_amount, 0, ',', '.');
            
        } elseif (isset($_POST['close_drawer'])) {
            $drawer_id = $_POST['drawer_id'];
            $closing_amount = $_POST['closing_amount'];
            $notes = $_POST['notes'] ?? '';
            
            // Get current drawer info
            $stmt = $pdo->prepare("SELECT * FROM cash_drawer WHERE id = ? AND status = 'open'");
            $stmt->execute([$drawer_id]);
            $drawer = $stmt->fetch();
            
            if (!$drawer) {
                throw new Exception("Kas tidak ditemukan atau sudah ditutup");
            }
            
            $variance = $closing_amount - $drawer['current_amount'];
            
            // Update cash drawer
            $stmt = $pdo->prepare("UPDATE cash_drawer SET closing_amount = ?, variance = ?, status = 'closed', closed_at = NOW(), closing_notes = ? WHERE id = ?");
            $stmt->execute([$closing_amount, $variance, $notes, $drawer_id]);
            
            $success = "Kas berhasil ditutup. Selisih: Rp " . number_format($variance, 0, ',', '.');
            
        } elseif (isset($_POST['add_transaction'])) {
            $drawer_id = $_POST['drawer_id'];
            $type = $_POST['type']; // 'in' or 'out'
            $amount = $_POST['amount'];
            $description = $_POST['description'];
            $category = $_POST['category'];
            
            // Insert cash transaction
            $stmt = $pdo->prepare("INSERT INTO cash_transactions (drawer_id, type, amount, description, category, user_id) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$drawer_id, $type, $amount, $description, $category, $_SESSION['user_id']]);
            
            // Update current amount in cash drawer
            if ($type === 'in') {
                $stmt = $pdo->prepare("UPDATE cash_drawer SET current_amount = current_amount + ? WHERE id = ?");
            } else {
                $stmt = $pdo->prepare("UPDATE cash_drawer SET current_amount = current_amount - ? WHERE id = ?");
            }
            $stmt->execute([$amount, $drawer_id]);
            
            $success = "Transaksi kas berhasil ditambahkan";
            
        } elseif (isset($_POST['delete_drawer'])) {
            $drawer_id = $_POST['drawer_id'];
            $delete_reason = $_POST['delete_reason'] ?? '';
            
            // Get drawer info for logging
            $stmt = $pdo->prepare("SELECT * FROM cash_drawer WHERE id = ?");
            $stmt->execute([$drawer_id]);
            $drawer = $stmt->fetch();
            
            if (!$drawer) {
                throw new Exception("Kas tidak ditemukan");
            }
            
            // Check if drawer has transactions
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM cash_transactions WHERE drawer_id = ?");
            $stmt->execute([$drawer_id]);
            $transaction_count = $stmt->fetchColumn();
            
            if ($transaction_count > 0) {
                // If has transactions, don't delete but mark as deleted with reason
                $stmt = $pdo->prepare("UPDATE cash_drawer SET status = 'deleted', closing_notes = CONCAT(COALESCE(closing_notes, ''), '\n\n[DIHAPUS] Alasan: ', ?, '\nWaktu: ', NOW(), '\nUser: ', ?) WHERE id = ?");
                $stmt->execute([$delete_reason, $_SESSION['full_name'] ?? $_SESSION['username'], $drawer_id]);
                $success = "Kas berhasil ditandai sebagai dihapus (ada transaksi terkait)";
            } else {
                // If no transactions, completely delete
                $stmt = $pdo->prepare("DELETE FROM cash_drawer WHERE id = ?");
                $stmt->execute([$drawer_id]);
                $success = "Kas berhasil dihapus sepenuhnya";
            }
            
        } elseif (isset($_POST['delete_transaction'])) {
            $transaction_id = $_POST['transaction_id'];
            $delete_reason = $_POST['delete_reason'] ?? '';
            
            // Get transaction info
            $stmt = $pdo->prepare("SELECT * FROM cash_transactions WHERE id = ?");
            $stmt->execute([$transaction_id]);
            $transaction = $stmt->fetch();
            
            if (!$transaction) {
                throw new Exception("Transaksi tidak ditemukan");
            }
            
            // Reverse the amount in cash drawer
            if ($transaction['type'] === 'in') {
                $stmt = $pdo->prepare("UPDATE cash_drawer SET current_amount = current_amount - ? WHERE id = ?");
            } else {
                $stmt = $pdo->prepare("UPDATE cash_drawer SET current_amount = current_amount + ? WHERE id = ?");
            }
            $stmt->execute([$transaction['amount'], $transaction['drawer_id']]);
            
            // Delete the transaction
            $stmt = $pdo->prepare("DELETE FROM cash_transactions WHERE id = ?");
            $stmt->execute([$transaction_id]);
            
            $success = "Transaksi kas berhasil dihapus";
        }
        
        $pdo->commit();
        
    } catch (Exception $e) {
        $pdo->rollback();
        $error = $e->getMessage();
    }
}

// Get current cash drawer status
$stmt = $pdo->prepare("SELECT * FROM cash_drawer WHERE DATE(created_at) = CURDATE() AND status != 'deleted' ORDER BY created_at DESC LIMIT 1");
$stmt->execute();
$current_drawer = $stmt->fetch();

// Get today's cash transactions
$transactions = [];
if ($current_drawer) {
    $stmt = $pdo->prepare("
        SELECT ct.*, u.full_name as user_name 
        FROM cash_transactions ct
        JOIN users u ON ct.user_id = u.id
        WHERE ct.drawer_id = ?
        ORDER BY ct.created_at DESC
    ");
    $stmt->execute([$current_drawer['id']]);
    $transactions = $stmt->fetchAll();
}

// Get today's payment summary
$stmt = $pdo->query("
    SELECT 
        payment_method,
        COUNT(*) as count,
        SUM(amount) as total
    FROM payments 
    WHERE DATE(payment_time) = CURDATE()
    GROUP BY payment_method
");
$payment_summary = $stmt->fetchAll();

// Get cash drawer history (last 7 days)
$stmt = $pdo->query("
    SELECT cd.*, u.full_name as user_name
    FROM cash_drawer cd
    JOIN users u ON cd.user_id = u.id
    WHERE cd.created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
    ORDER BY cd.created_at DESC
    LIMIT 10
");
$drawer_history = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Kas - MIRESTA</title>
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
                <li><a href="index.php">💰 Kasir</a></li>
                <?php endif; ?>
                
                <li><a href="../auth/logout.php">🚪 Logout</a></li>
            </ul>
        </nav>
        
        <main class="content">
            <div class="page-header">
                <h1>💳 Kelola Kas</h1>
                <div class="page-actions">
                    <a href="index.php" class="btn btn-secondary">← Kembali ke Kasir</a>
                </div>
    
    <!-- Delete Drawer Modal -->
    <div id="deleteDrawerModal" class="modal">
        <div class="modal-content">
            <span class="close">&times;</span>
            <h2>🗑️ Hapus Kas</h2>
            
            <div class="warning-message">
                <p><strong>⚠️ Peringatan!</strong></p>
                <p>Tindakan ini akan menghapus sesi kas. Jika ada transaksi terkait, kas akan ditandai sebagai "dihapus" tanpa menghapus data transaksi.</p>
            </div>
            
            <form method="POST" onsubmit="return confirmDeleteDrawer()">
                <input type="hidden" name="delete_drawer" value="1">
                <input type="hidden" name="drawer_id" id="delete_drawer_id">
                
                <div class="form-group">
                    <label for="delete_reason">Alasan Penghapusan:</label>
                    <textarea name="delete_reason" id="delete_reason" rows="3" required placeholder="Jelaskan alasan mengapa kas ini dihapus"></textarea>
                </div>
                
                <div class="form-actions">
                    <button type="submit" class="btn btn-danger">Hapus Kas</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('deleteDrawerModal')">Batal</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Delete Transaction Modal -->
    <div id="deleteTransactionModal" class="modal">
        <div class="modal-content">
            <span class="close">&times;</span>
            <h2>🗑️ Hapus Transaksi</h2>
            
            <div class="warning-message">
                <p><strong>⚠️ Peringatan!</strong></p>
                <p>Menghapus transaksi akan membalik saldo kas secara otomatis. Pastikan tindakan ini benar!</p>
            </div>
            
            <form method="POST" onsubmit="return confirmDeleteTransaction()">
                <input type="hidden" name="delete_transaction" value="1">
                <input type="hidden" name="transaction_id" id="delete_transaction_id">
                
                <div class="form-group">
                    <label for="trans_delete_reason">Alasan Penghapusan:</label>
                    <textarea name="delete_reason" id="trans_delete_reason" rows="3" required placeholder="Jelaskan alasan mengapa transaksi ini dihapus"></textarea>
                </div>
                
                <div class="form-actions">
                    <button type="submit" class="btn btn-danger">Hapus Transaksi</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('deleteTransactionModal')">Batal</button>
                </div>
            </form>
        </div>
    </div>
            </div>
            
            <?php if (isset($success)): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
            <?php endif; ?>
            
            <?php if (isset($error)): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <!-- Cash Drawer Status -->
            <div class="cash-drawer-status">
                <div class="status-card">
                    <h3>Status Kas Hari Ini</h3>
                    <?php if ($current_drawer): ?>
                        <div class="drawer-info">
                            <div class="status-badge status-<?php echo $current_drawer['status']; ?>">
                                <?php echo $current_drawer['status'] === 'open' ? '🟢 Dibuka' : '🔴 Ditutup'; ?>
                            </div>
                            <div class="drawer-details">
                                <div class="detail-row">
                                    <span>Saldo Awal:</span>
                                    <strong>Rp <?php echo number_format($current_drawer['opening_amount'], 0, ',', '.'); ?></strong>
                                </div>
                                <div class="detail-row">
                                    <span>Saldo Saat Ini:</span>
                                    <strong>Rp <?php echo number_format($current_drawer['current_amount'], 0, ',', '.'); ?></strong>
                                </div>
                                <?php if ($current_drawer['status'] === 'closed'): ?>
                                <div class="detail-row">
                                    <span>Saldo Akhir:</span>
                                    <strong>Rp <?php echo number_format($current_drawer['closing_amount'], 0, ',', '.'); ?></strong>
                                </div>
                                <div class="detail-row">
                                    <span>Selisih:</span>
                                    <strong class="<?php echo $current_drawer['variance'] >= 0 ? 'text-success' : 'text-error'; ?>">
                                        Rp <?php echo number_format($current_drawer['variance'], 0, ',', '.'); ?>
                                    </strong>
                                </div>
                                <?php endif; ?>
                                <div class="detail-row">
                                    <span>Dibuka pada:</span>
                                    <span><?php echo date('d/m/Y H:i', strtotime($current_drawer['created_at'])); ?></span>
                                </div>
                                <?php if ($current_drawer['closed_at']): ?>
                                <div class="detail-row">
                                    <span>Ditutup pada:</span>
                                    <span><?php echo date('d/m/Y H:i', strtotime($current_drawer['closed_at'])); ?></span>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="no-drawer">
                            <p>Kas belum dibuka hari ini</p>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Action Buttons -->
                <div class="drawer-actions">
                    <?php if (!$current_drawer || $current_drawer['status'] === 'closed'): ?>
                        <button onclick="openDrawerModal()" class="btn btn-success">
                            📂 Buka Kas
                        </button>
                    <?php else: ?>
                        <button onclick="addTransactionModal()" class="btn btn-primary">
                            ➕ Tambah Transaksi
                        </button>
                        <button onclick="closeDrawerModal()" class="btn btn-warning">
                            🔒 Tutup Kas
                        </button>
                        <button onclick="deleteDrawerModal(<?php echo $current_drawer['id']; ?>)" class="btn btn-danger">
                            🗑️ Hapus Kas
                        </button>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Payment Summary Today -->
            <div class="payment-summary">
                <h3>Ringkasan Pembayaran Hari Ini</h3>
                <div class="summary-grid">
                    <?php foreach ($payment_summary as $summary): ?>
                        <div class="summary-card">
                            <div class="summary-method">
                                <?php 
                                $icons = [
                                    'cash' => '💵',
                                    'debit' => '💳',
                                    'credit' => '💳',
                                    'digital' => '📱'
                                ];
                                echo $icons[$summary['payment_method']] ?? '💰';
                                ?>
                                <?php echo ucfirst($summary['payment_method']); ?>
                            </div>
                            <div class="summary-amount">
                                Rp <?php echo number_format($summary['total'], 0, ',', '.'); ?>
                            </div>
                            <div class="summary-count">
                                <?php echo $summary['count']; ?> transaksi
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <!-- Cash Transactions Today -->
            <?php if ($current_drawer && !empty($transactions)): ?>
            <div class="cash-transactions">
                <h3>Transaksi Kas Hari Ini</h3>
                <div class="transactions-table">
                    <table>
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Jenis</th>
                                <th>Kategori</th>
                                <th>Deskripsi</th>
                                <th>Jumlah</th>
                                <th>User</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($transactions as $trans): ?>
                            <tr>
                                <td><?php echo date('H:i', strtotime($trans['created_at'])); ?></td>
                                <td>
                                    <span class="transaction-type type-<?php echo $trans['type']; ?>">
                                        <?php echo $trans['type'] === 'in' ? '📈 Masuk' : '📉 Keluar'; ?>
                                    </span>
                                </td>
                                <td><?php echo ucfirst($trans['category']); ?></td>
                                <td><?php echo htmlspecialchars($trans['description']); ?></td>
                                <td class="<?php echo $trans['type'] === 'in' ? 'text-success' : 'text-error'; ?>">
                                    <?php echo $trans['type'] === 'in' ? '+' : '-'; ?>Rp <?php echo number_format($trans['amount'], 0, ',', '.'); ?>
                                </td>
                                <td><?php echo $trans['user_name']; ?></td>
                                <td>
                                    <button onclick="deleteTransactionModal(<?php echo $trans['id']; ?>)" class="btn btn-sm btn-danger">
                                        🗑️ Hapus
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Cash Drawer History -->
            <?php if (!empty($drawer_history)): ?>
            <div class="drawer-history">
                <h3>Riwayat Kas (7 Hari Terakhir)</h3>
                <div class="history-table">
                    <table>
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Status</th>
                                <th>Saldo Awal</th>
                                <th>Saldo Akhir</th>
                                <th>Selisih</th>
                                <th>User</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($drawer_history as $history): ?>
                            <tr>
                                <td><?php echo date('d/m/Y', strtotime($history['created_at'])); ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo $history['status']; ?>">
                                        <?php echo $history['status'] === 'open' ? 'Dibuka' : 'Ditutup'; ?>
                                    </span>
                                </td>
                                <td>Rp <?php echo number_format($history['opening_amount'], 0, ',', '.'); ?></td>
                                <td>
                                    <?php if ($history['closing_amount']): ?>
                                        Rp <?php echo number_format($history['closing_amount'], 0, ',', '.'); ?>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($history['variance'] !== null): ?>
                                        <span class="<?php echo $history['variance'] >= 0 ? 'text-success' : 'text-error'; ?>">
                                            Rp <?php echo number_format($history['variance'], 0, ',', '.'); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $history['user_name']; ?></td>
                                <td>
                                    <button onclick="viewDrawerDetail(<?php echo $history['id']; ?>)" class="btn btn-sm btn-info">
                                        👁️ Detail
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
        </main>
    </div>
    
    <!-- Open Drawer Modal -->
    <div id="openDrawerModal" class="modal">
        <div class="modal-content">
            <span class="close">&times;</span>
            <h2>📂 Buka Kas</h2>
            
            <form method="POST">
                <input type="hidden" name="open_drawer" value="1">
                
                <div class="form-group">
                    <label for="opening_amount">Saldo Awal:</label>
                    <input type="number" name="opening_amount" id="opening_amount" required min="0" step="1000" placeholder="Masukkan saldo awal kas">
                </div>
                
                <div class="form-group">
                    <label for="notes">Catatan:</label>
                    <textarea name="notes" id="notes" rows="3" placeholder="Catatan pembukaan kas (opsional)"></textarea>
                </div>
                
                <div class="form-actions">
                    <button type="submit" class="btn btn-success">Buka Kas</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('openDrawerModal')">Batal</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Close Drawer Modal -->
    <div id="closeDrawerModal" class="modal">
        <div class="modal-content">
            <span class="close">&times;</span>
            <h2>🔒 Tutup Kas</h2>
            
            <form method="POST" onsubmit="return confirmCloseDrawer()">
                <input type="hidden" name="close_drawer" value="1">
                <input type="hidden" name="drawer_id" value="<?php echo $current_drawer['id'] ?? ''; ?>">
                
                <div class="form-group">
                    <label>Saldo Sistem:</label>
                    <div class="system-balance">
                        Rp <?php echo number_format($current_drawer['current_amount'] ?? 0, 0, ',', '.'); ?>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="closing_amount">Saldo Fisik (Hasil Hitung):</label>
                    <input type="number" name="closing_amount" id="closing_amount" required min="0" step="1000" placeholder="Masukkan hasil hitung fisik kas">
                </div>
                
                <div class="form-group">
                    <label>Selisih:</label>
                    <div id="variance_display" class="variance-display">Rp 0</div>
                </div>
                
                <div class="form-group">
                    <label for="closing_notes">Catatan Penutupan:</label>
                    <textarea name="notes" id="closing_notes" rows="3" placeholder="Catatan penutupan kas dan penjelasan selisih jika ada"></textarea>
                </div>
                
                <div class="form-actions">
                    <button type="submit" class="btn btn-warning">Tutup Kas</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('closeDrawerModal')">Batal</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Add Transaction Modal -->
    <div id="addTransactionModal" class="modal">
        <div class="modal-content">
            <span class="close">&times;</span>
            <h2>➕ Tambah Transaksi Kas</h2>
            
            <form method="POST">
                <input type="hidden" name="add_transaction" value="1">
                <input type="hidden" name="drawer_id" value="<?php echo $current_drawer['id'] ?? ''; ?>">
                
                <div class="form-group">
                    <label for="type">Jenis Transaksi:</label>
                    <select name="type" id="type" required>
                        <option value="">Pilih Jenis</option>
                        <option value="in">📈 Kas Masuk</option>
                        <option value="out">📉 Kas Keluar</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="category">Kategori:</label>
                    <select name="category" id="category" required>
                        <option value="">Pilih Kategori</option>
                        <option value="operasional">Operasional</option>
                        <option value="pembelian">Pembelian</option>
                        <option value="penjualan">Penjualan</option>
                        <option value="pengeluaran">Pengeluaran</option>
                        <option value="lainnya">Lainnya</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="amount">Jumlah:</label>
                    <input type="number" name="amount" id="amount" required min="1" step="1000" placeholder="Masukkan jumlah">
                </div>
                
                <div class="form-group">
                    <label for="description">Deskripsi:</label>
                    <textarea name="description" id="description" rows="3" required placeholder="Jelaskan detail transaksi kas"></textarea>
                </div>
                
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Tambah Transaksi</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('addTransactionModal')">Batal</button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        // Modal functions
        function openDrawerModal() {
            document.getElementById('openDrawerModal').style.display = 'block';
        }
        
        function closeDrawerModal() {
            document.getElementById('closeDrawerModal').style.display = 'block';
        }
        
        function addTransactionModal() {
            document.getElementById('addTransactionModal').style.display = 'block';
        }
        
        function deleteDrawerModal(drawerId) {
            document.getElementById('delete_drawer_id').value = drawerId;
            document.getElementById('deleteDrawerModal').style.display = 'block';
        }
        
        function deleteTransactionModal(transactionId) {
            document.getElementById('delete_transaction_id').value = transactionId;
            document.getElementById('deleteTransactionModal').style.display = 'block';
        }
        
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }
        
        // Calculate variance when closing amount changes
        document.addEventListener('DOMContentLoaded', function() {
            const closingAmountInput = document.getElementById('closing_amount');
            const systemBalance = <?php echo $current_drawer['current_amount'] ?? 0; ?>;
            
            if (closingAmountInput) {
                closingAmountInput.addEventListener('input', function() {
                    const closingAmount = parseFloat(this.value) || 0;
                    const variance = closingAmount - systemBalance;
                    const varianceDisplay = document.getElementById('variance_display');
                    
                    if (varianceDisplay) {
                        varianceDisplay.textContent = 'Rp ' + formatNumber(Math.abs(variance));
                        
                        if (variance > 0) {
                            varianceDisplay.className = 'variance-display text-success';
                            varianceDisplay.textContent = '+' + varianceDisplay.textContent;
                        } else if (variance < 0) {
                            varianceDisplay.className = 'variance-display text-error';
                            varianceDisplay.textContent = '-' + varianceDisplay.textContent;
                        } else {
                            varianceDisplay.className = 'variance-display';
                        }
                    }
                });
            }
            
            // Close modal when clicking outside
            window.addEventListener('click', function(event) {
                if (event.target.classList.contains('modal')) {
                    event.target.style.display = 'none';
                }
            });
            
            // Close modal with close button
            document.querySelectorAll('.close').forEach(function(closeBtn) {
                closeBtn.addEventListener('click', function() {
                    this.closest('.modal').style.display = 'none';
                });
            });
        });
        
        function formatNumber(num) {
            return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".");
        }
        
        function confirmCloseDrawer() {
            return confirm('Apakah Anda yakin ingin menutup kas? Tindakan ini tidak dapat dibatalkan.');
        }
        
        function confirmDeleteDrawer() {
            const reason = document.getElementById('delete_reason').value.trim();
            if (reason.length < 10) {
                alert('Alasan penghapusan harus minimal 10 karakter!');
                return false;
            }
            return confirm('Apakah Anda yakin ingin menghapus kas ini? Tindakan ini tidak dapat dibatalkan!');
        }
        
        function confirmDeleteTransaction() {
            const reason = document.getElementById('trans_delete_reason').value.trim();
            if (reason.length < 10) {
                alert('Alasan penghapusan harus minimal 10 karakter!');
                return false;
            }
            return confirm('Apakah Anda yakin ingin menghapus transaksi ini? Saldo kas akan disesuaikan otomatis!');
        }
        
        function viewDrawerDetail(drawerId) {
            // This could open a modal or redirect to a detail page
            alert('Fitur detail kas drawer ID: ' + drawerId + ' akan segera tersedia.');
        }
    </script>
    
    <style>
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 1px solid #e0e0e0;
        }
        
        .page-header h1 {
            margin: 0;
            color: #333;
        }
        
        .page-actions {
            display: flex;
            gap: 10px;
        }
        
        .cash-drawer-status {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .status-card {
            background: white;
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            border: 1px solid #e0e0e0;
        }
        
        .status-card h3 {
            margin: 0 0 20px 0;
            color: #333;
            font-size: 18px;
        }
        
        .drawer-info {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 14px;
        }
        
        .status-open {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .status-closed {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .drawer-details {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        
        .detail-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 0;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .detail-row:last-child {
            border-bottom: none;
        }
        
        .drawer-actions {
            display: flex;
            flex-direction: column;
            gap: 15px;
            align-items: stretch;
        }
        
        .drawer-actions .btn {
            width: 100%;
            padding: 15px;
            font-size: 16px;
            font-weight: 600;
        }
        
        .no-drawer {
            text-align: center;
            padding: 40px 20px;
            color: #666;
        }
        
        .payment-summary {
            margin-bottom: 30px;
        }
        
        .payment-summary h3 {
            margin-bottom: 20px;
            color: #333;
        }
        
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }
        
        .summary-card {
            background: white;
            border-radius: 8px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            border: 1px solid #e0e0e0;
        }
        
        .summary-method {
            font-size: 14px;
            color: #666;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        
        .summary-amount {
            font-size: 20px;
            font-weight: bold;
            color: #28a745;
            margin-bottom: 5px;
        }
        
        .summary-count {
            font-size: 12px;
            color: #999;
        }
        
        .cash-transactions, .drawer-history {
            margin-bottom: 30px;
        }
        
        .cash-transactions h3, .drawer-history h3 {
            margin-bottom: 20px;
            color: #333;
        }
        
        .transactions-table, .history-table {
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            border: 1px solid #e0e0e0;
        }
        
        .transactions-table table, .history-table table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .transactions-table th, .history-table th,
        .transactions-table td, .history-table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .transactions-table th, .history-table th {
            background: #f8f9fa;
            font-weight: 600;
            color: #333;
            font-size: 14px;
        }
        
        .transactions-table td, .history-table td {
            font-size: 14px;
            color: #555;
        }
        
        .transaction-type {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .type-in {
            background: #d4edda;
            color: #155724;
        }
        
        .type-out {
            background: #f8d7da;
            color: #721c24;
        }
        
        .text-success {
            color: #28a745 !important;
        }
        
        .text-error {
            color: #dc3545 !important;
        }
        
        .text-muted {
            color: #6c757d !important;
        }
        
        .btn-sm {
            padding: 6px 12px;
            font-size: 12px;
        }
        
        .btn-info {
            background: #17a2b8;
            color: white;
        }
        
        .status-deleted {
            background: #6c757d;
            color: white;
            border: 1px solid #5a6268;
        }
        
        .btn-danger {
            background: #dc3545;
            color: white;
        }
        
        .btn-danger:hover {
            background: #c82333;
        }
        
        .warning-message {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: 6px;
            padding: 15px;
            margin-bottom: 20px;
        }
        
        .warning-message p {
            margin: 5px 0;
            color: #856404;
        }
        
        .warning-message strong {
            color: #721c24;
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
            background-color: rgba(0,0,0,0.5);
        }
        
        .modal-content {
            background-color: #fefefe;
            margin: 5% auto;
            padding: 30px;
            border: none;
            border-radius: 12px;
            width: 90%;
            max-width: 500px;
            max-height: 80vh;
            overflow-y: auto;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
        }
        
        .close {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            line-height: 1;
        }
        
        .close:hover {
            color: black;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #333;
        }
        
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 14px;
            transition: border-color 0.3s ease;
            box-sizing: border-box;
        }
        
        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #007bff;
            box-shadow: 0 0 0 3px rgba(0,123,255,0.1);
        }
        
        .system-balance {
            font-size: 20px;
            font-weight: bold;
            color: #28a745;
            text-align: center;
            padding: 15px;
            background: linear-gradient(135deg, #e8f5e8 0%, #d4edda 100%);
            border-radius: 8px;
            border: 1px solid #c3e6cb;
        }
        
        .variance-display {
            font-size: 18px;
            font-weight: bold;
            text-align: center;
            padding: 12px;
            background: #f8f9fa;
            border-radius: 6px;
            border: 1px solid #e9ecef;
        }
        
        .form-actions {
            display: flex;
            gap: 15px;
            justify-content: center;
            margin-top: 30px;
        }
        
        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 500;
            text-decoration: none;
            display: inline-block;
            text-align: center;
            transition: all 0.3s ease;
        }
        
        .btn-primary {
            background: #007bff;
            color: white;
        }
        
        .btn-primary:hover {
            background: #0056b3;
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
            background: #1e7e34;
        }
        
        .btn-warning {
            background: #ffc107;
            color: #212529;
        }
        
        .btn-warning:hover {
            background: #e0a800;
        }
        
        .alert {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 6px;
            font-size: 14px;
        }
        
        .alert-success {
            background: #d4edda;
            border: 1px solid #c3e6cb;
            color: #155724;
        }
        
        .alert-error {
            background: #f8d7da;
            border: 1px solid #f5c6cb;
            color: #721c24;
        }
        
        /* Responsive Design */
        @media (max-width: 768px) {
            .cash-drawer-status {
                grid-template-columns: 1fr;
            }
            
            .summary-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .modal-content {
                width: 95%;
                margin: 20px auto;
                padding: 20px;
            }
            
            .form-actions {
                flex-direction: column;
            }
            
            .transactions-table, .history-table {
                overflow-x: auto;
            }
        }
        
        @media (max-width: 480px) {
            .summary-grid {
                grid-template-columns: 1fr;
            }
            
            .detail-row {
                flex-direction: column;
                align-items: flex-start;
                gap: 5px;
            }
        }
    </style>
</body>
</html>