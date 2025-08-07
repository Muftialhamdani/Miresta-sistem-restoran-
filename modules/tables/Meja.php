          <?php
          session_start();
          require_once '../../config/database.php';
          require_once '../../includes/auth_check.php';

          // Check role access
          if (!in_array($_SESSION['role'], ['admin', 'waiter'])) {
          header("Location: ../dashboard/dashboard.php");
          exit();
          }

          // Handle table status update
          if ($_POST && isset($_POST['update_table'])) {
          $table_id = $_POST['table_id'];
          $status = $_POST['status'];
          
          $stmt = $pdo->prepare("UPDATE tables SET status = ? WHERE id = ?");
          $stmt->execute([$status, $table_id]);
          
          header("Location: meja.php?success=Table updated");
          exit();
          }

          // Get all tables
          $stmt = $pdo->query("SELECT * FROM tables ORDER BY table_number");
          $tables = $stmt->fetchAll();
          ?>
          <!DOCTYPE html>
          <html>
          <head>
          <title>Manajemen Meja - MIRESTA</title>
          <link rel="stylesheet" href="../../assets/css/style.css">
          <script src="../../assets/js/refresh.js"></script>
          <meta name="viewport" content="width=device-width, initial-scale=1.0">
          </head>
          <body>
          <div class="dashboard">
          <nav class="sidebar">
                    <h3>MIRESTA</h3>
                    <ul>
                    <li><a href="../dashboard/dashboard.php">🏠 Dashboard</a></li>
                    <?php if ($_SESSION['role'] == 'admin' || $_SESSION['role'] == 'waiter'): ?>
                    <li><a href="meja.php">🪑 Manajemen Meja</a></li>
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
                    <li><a href="../cashier/index.php">💰 Kasir</a></li>
                    <?php endif; ?>
                    
                    <li><a href="../auth/logout.php">🚪 Logout</a></li>
                    </ul>
          </nav>
          
          <main class="content">
                    <h1>Manajemen Meja</h1>
                    
                    <?php if (isset($_GET['success'])): ?>
                    <div class="alert alert-success"><?php echo $_GET['success']; ?></div>
                    <?php endif; ?>
                    
                    <div class="tables-grid">
                    <?php foreach ($tables as $table): ?>
                              <div class="table-card <?php echo $table['status']; ?>">
                              <div class="table-header">
                              <h3><?php echo $table['table_number']; ?></h3>
                              <span class="capacity">Kapasitas: <?php echo $table['capacity']; ?></span>
                              </div>
                              
                              <div class="table-status">
                              Status: <span class="status-badge"><?php echo ucfirst($table['status']); ?></span>
                              </div>
                              
                              <div class="table-actions">
                              <form method="POST" style="display: inline;">
                                        <input type="hidden" name="table_id" value="<?php echo $table['id']; ?>">
                                        
                                        <?php if ($table['status'] == 'available'): ?>
                                        <button type="submit" name="update_table" value="1" 
                                                  onclick="this.form.status.value='occupied'">
                                                  <input type="hidden" name="status" value="occupied">
                                                  Duduki Meja
                                        </button>
                                        <?php elseif ($table['status'] == 'occupied'): ?>
                                        <button type="submit" name="update_table" value="1"
                                                  onclick="this.form.status.value='available'" class="btn-free">
                                                  <input type="hidden" name="status" value="available">
                                                  Kosongkan Meja
                                        </button>
                                        <a href="../orders/create.php?table_id=<?php echo $table['id']; ?>" class="btn-order">
                                                  Buat Pesanan
                                        </a>
                                        <?php endif; ?>
                              </form>
                              </div>
                              </div>
                    <?php endforeach; ?>
                    </div>
                    <?php if ($_SESSION['role'] == 'admin'): ?>
                    <div class="admin-actions">
                              <h3>Admin Actions</h3>
                              <a href="add_table.php" class="btn btn-primary">Tambah Meja</a>
                              <a href="edit_tables.php" class="btn btn-secondary">Edit Meja</a>
                    </div>
                    <?php endif; ?>
          </main>
          </div>
          
          <script>
          // Auto refresh every 30 seconds
          setInterval(function() {
                    location.reload();
          }, 30000);
          </script>
          </body>
          </html>