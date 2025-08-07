<?php
session_start();
require_once '../../config/database.php';
require_once '../../includes/auth_check.php';

if (!in_array($_SESSION['role'], ['admin', 'waiter'])) {
    header("Location: ../dashboard/dashboard.php");
    exit();
}

// Get available tables
$stmt = $pdo->query("SELECT * FROM tables WHERE status = 'occupied' OR status = 'available' ORDER BY table_number");
$tables = $stmt->fetchAll();

// Get menu items with categories
$stmt = $pdo->query("
    SELECT mi.*, mc.name as category_name 
    FROM menu_items mi 
    JOIN menu_categories mc ON mi.category_id = mc.id 
    WHERE mi.is_available = 1 
    ORDER BY mc.name, mi.name
");
$menu_items = $stmt->fetchAll();

// Group menu by category
$menu_by_category = [];
foreach ($menu_items as $item) {
    $menu_by_category[$item['category_name']][] = $item;
}

// Handle form submission
if ($_POST && isset($_POST['create_order'])) {
    try {
        $pdo->beginTransaction();
        
        $table_id = $_POST['table_id'];
        $waiter_id = $_SESSION['user_id'];
        
        // Create order
        $stmt = $pdo->prepare("INSERT INTO orders (table_id, waiter_id, status) VALUES (?, ?, 'pending')");
        $stmt->execute([$table_id, $waiter_id]);
        $order_id = $pdo->lastInsertId();
        
        // Add order items
        $total_amount = 0;
        foreach ($_POST['items'] as $menu_id => $quantity) {
            if ($quantity > 0) {
                // Get menu price
                $stmt = $pdo->prepare("SELECT price FROM menu_items WHERE id = ?");
                $stmt->execute([$menu_id]);
                $price = $stmt->fetchColumn();
                
                // Add order item
                $stmt = $pdo->prepare("
                    INSERT INTO order_items (order_id, menu_item_id, quantity, price, notes) 
                    VALUES (?, ?, ?, ?, ?)
                ");
                $notes = $_POST['notes'][$menu_id] ?? '';
                $stmt->execute([$order_id, $menu_id, $quantity, $price, $notes]);
                
                $total_amount += ($price * $quantity);
            }
        }
        
        // Update order total
        $stmt = $pdo->prepare("UPDATE orders SET total_amount = ? WHERE id = ?");
        $stmt->execute([$total_amount, $order_id]);
        
        // Update table status
        $stmt = $pdo->prepare("UPDATE tables SET status = 'occupied' WHERE id = ?");
        $stmt->execute([$table_id]);
        
        $pdo->commit();
        header("Location: Pesanan.php?id=$order_id&success=Order created successfully");
        exit();
        
    } catch (Exception $e) {
        $pdo->rollback();
        $error = "Error creating order: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Buat Pesanan - MIRESTA</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <script src="../../assets/js/refresh.js"></script>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        .order-form {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0;
        }
        
        .form-section {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
            margin-bottom: 25px;
            overflow: hidden;
            border: 1px solid #e3e8ef;
        }
        
        .section-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px 25px;
            margin: 0;
            font-size: 18px;
            font-weight: 600;
            border: none;
        }
        
        .section-content {
            padding: 25px;
        }
        
        .form-select {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e1e5e9;
            border-radius: 8px;
            font-size: 16px;
            background: white;
            transition: all 0.3s ease;
        }
        
        .form-select:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        
        .menu-categories {
            display: grid;
            gap: 20px;
        }
        
        .category-section {
            border: 1px solid #e3e8ef;
            border-radius: 10px;
            overflow: hidden;
            background: #f8f9fa;
        }
        
        .category-header {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            padding: 15px 20px;
            font-size: 16px;
            font-weight: 600;
            margin: 0;
        }
        
        .menu-items-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 15px;
            padding: 20px;
        }
        
        .menu-item-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            border: 1px solid #e8ecef;
            transition: all 0.3s ease;
            position: relative;
        }
        
        .menu-item-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
        }
        
        .item-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 12px;
        }
        
        .item-name {
            font-size: 18px;
            font-weight: 600;
            color: #2d3748;
            margin: 0;
        }
        
        .item-stock {
            background: #e2e8f0;
            color: #4a5568;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .item-description {
            color: #64748b;
            margin-bottom: 15px;
            line-height: 1.5;
        }
        
        .item-price {
            font-size: 20px;
            font-weight: 700;
            color: #059669;
            margin-bottom: 15px;
            display: block;
        }
        
        .item-controls {
            display: grid;
            gap: 10px;
        }
        
        .qty-input {
            width: 100%;
            padding: 10px 15px;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            font-size: 16px;
            text-align: center;
            transition: all 0.3s ease;
        }
        
        .qty-input:focus {
            outline: none;
            border-color: #4facfe;
            box-shadow: 0 0 0 3px rgba(79, 172, 254, 0.1);
        }
        
        .notes-input {
            width: 100%;
            padding: 10px 15px;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            font-size: 14px;
            resize: vertical;
            min-height: 60px;
            transition: all 0.3s ease;
            font-family: inherit;
        }
        
        .notes-input:focus {
            outline: none;
            border-color: #4facfe;
            box-shadow: 0 0 0 3px rgba(79, 172, 254, 0.1);
        }
        
        .summary-section {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 12px;
            padding: 25px;
        }
        
        .summary-content {
            background: rgba(255,255,255,0.1);
            border-radius: 8px;
            padding: 20px;
            margin: 15px 0;
        }
        
        .summary-list {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        
        .summary-list li {
            padding: 8px 0;
            border-bottom: 1px solid rgba(255,255,255,0.2);
            display: flex;
            justify-content: space-between;
        }
        
        .summary-list li:last-child {
            border-bottom: none;
        }
        
        .total-display {
            background: rgba(255,255,255,0.2);
            border-radius: 8px;
            padding: 15px;
            text-align: center;
            font-size: 24px;
            font-weight: 700;
            margin-top: 15px;
        }
        
        .form-actions {
            display: flex;
            gap: 15px;
            justify-content: center;
            margin-top: 30px;
        }
        
        .btn {
            padding: 12px 30px;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
            text-align: center;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.3);
        }
        
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        
        .btn-secondary:hover {
            background: #5a6268;
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(108, 117, 125, 0.3);
        }
        
        .alert {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-weight: 500;
        }
        
        .alert-error {
            background: #fee2e2;
            color: #dc2626;
            border: 1px solid #fecaca;
        }
        
        @media (max-width: 768px) {
            .menu-items-grid {
                grid-template-columns: 1fr;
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
                <li><a href="Pesanan.php">📝 Pesanan</a></li>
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
            <h1>🍽️ Buat Pesanan Baru</h1>
            
            <?php if (isset($error)): ?>
                <div class="alert alert-error">❌ <?php echo $error; ?></div>
            <?php endif; ?>
            
            <form method="POST" class="order-form">
                <div class="form-section">
                    <h3 class="section-header">🪑 Pilih Meja</h3>
                    <div class="section-content">
                        <select name="table_id" required class="form-select">
                            <option value="">-- Pilih Meja --</option>
                            <?php foreach ($tables as $table): ?>
                                <option value="<?php echo $table['id']; ?>" 
                                        <?php echo (isset($_GET['table_id']) && $_GET['table_id'] == $table['id']) ? 'selected' : ''; ?>>
                                    🪑 <?php echo $table['table_number']; ?> 
                                    (<?php echo ucfirst($table['status']); ?> - <?php echo $table['capacity']; ?> orang)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-section">
                    <h3 class="section-header">🍽️ Pilih Menu</h3>
                    <div class="section-content">
                        <div class="menu-categories">
                            <?php foreach ($menu_by_category as $category => $items): ?>
                                <div class="category-section">
                                    <h4 class="category-header">📋 <?php echo $category; ?></h4>
                                    <div class="menu-items-grid">
                                        <?php foreach ($items as $item): ?>
                                            <div class="menu-item-card">
                                                <div class="item-header">
                                                    <h5 class="item-name"><?php echo $item['name']; ?></h5>
                                                    <span class="item-stock">📦 <?php echo $item['stock']; ?></span>
                                                </div>
                                                
                                                <p class="item-description"><?php echo $item['description']; ?></p>
                                                <span class="item-price">💰 Rp <?php echo number_format($item['price'], 0, ',', '.'); ?></span>
                                                
                                                <div class="item-controls">
                                                    <input type="number" 
                                                           name="items[<?php echo $item['id']; ?>]" 
                                                           min="0" 
                                                           max="<?php echo $item['stock']; ?>" 
                                                           value="0" 
                                                           class="qty-input"
                                                           placeholder="Jumlah pesanan">
                                                    <textarea name="notes[<?php echo $item['id']; ?>]" 
                                                              placeholder="💬 Catatan khusus (opsional)..."
                                                              class="notes-input"></textarea>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                
                <div class="summary-section">
                    <h3>📋 Ringkasan Pesanan</h3>
                    <div class="summary-content" id="summary-content">
                        <p>🍽️ Pilih menu untuk melihat ringkasan pesanan</p>
                    </div>
                    <div class="total-display">
                        💰 Total: Rp <span id="total-amount">0</span>
                    </div>
                </div>
                
                <div class="form-actions">
                    <button type="submit" name="create_order" class="btn btn-primary">
                        ✅ Buat Pesanan
                    </button>
                    <a href="Pesanan.php" class="btn btn-secondary">
                        ↩️ Kembali
                    </a>
                </div>
            </form>
        </main>
    </div>
    
    <script>
        // Calculate total and update summary
        function updateOrderSummary() {
            const qtyInputs = document.querySelectorAll('.qty-input');
            const summaryContent = document.getElementById('summary-content');
            const totalAmount = document.getElementById('total-amount');
            
            let total = 0;
            let items = [];
            
            qtyInputs.forEach(input => {
                const qty = parseInt(input.value) || 0;
                if (qty > 0) {
                    const menuItem = input.closest('.menu-item-card');
                    const name = menuItem.querySelector('.item-name').textContent;
                    const priceText = menuItem.querySelector('.item-price').textContent;
                    const price = parseInt(priceText.replace(/[^\d]/g, ''));
                    
                    items.push({
                        name: name,
                        qty: qty,
                        price: price,
                        subtotal: price * qty
                    });
                    
                    total += price * qty;
                }
            });
            
            // Update summary
            if (items.length > 0) {
                let html = '<ul class="summary-list">';
                items.forEach(item => {
                    html += `<li>
                        <span>🍽️ ${item.name} x${item.qty}</span>
                        <span>Rp ${item.subtotal.toLocaleString()}</span>
                    </li>`;
                });
                html += '</ul>';
                summaryContent.innerHTML = html;
            } else {
                summaryContent.innerHTML = '<p>🍽️ Pilih menu untuk melihat ringkasan pesanan</p>';
            }
            
            totalAmount.textContent = total.toLocaleString();
        }
        
        // Add event listeners
        document.querySelectorAll('.qty-input').forEach(input => {
            input.addEventListener('input', updateOrderSummary);
        });
        
        // Add some animation on load
        window.addEventListener('load', function() {
            const cards = document.querySelectorAll('.menu-item-card');
            cards.forEach((card, index) => {
                setTimeout(() => {
                    card.style.opacity = '0';
                    card.style.transform = 'translateY(20px)';
                    card.style.transition = 'all 0.5s ease';
                    setTimeout(() => {
                        card.style.opacity = '1';
                        card.style.transform = 'translateY(0)';
                    }, 50);
                }, index * 100);
            });
        });
    </script>
</body>
</html>