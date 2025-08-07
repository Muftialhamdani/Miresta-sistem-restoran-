<?php
session_start();
require_once '../../config/database.php';
require_once '../../includes/auth_check.php';

if (!in_array($_SESSION['role'], ['admin', 'cashier'])) {
    header("Location: ../dashboard/index.php");
    exit();
}

$order_id = $_GET['order_id'] ?? 0;
$success = $_GET['success'] ?? '';

if (!$order_id) {
    header("Location: index.php");
    exit();
}

// Get order details with payment info and daily order number
$stmt = $pdo->prepare("
    SELECT o.*, t.table_number, u.full_name as waiter_name,
           p.amount as payment_amount, p.payment_method, p.payment_time,
           p.cash_received, p.customer_name, p.notes,
           uc.full_name as cashier_name,
           o.daily_order_number,
           GROUP_CONCAT(
               CONCAT(oi.quantity, 'x ', mi.name, ' @ Rp', FORMAT(oi.price, 0), ' = Rp', FORMAT(oi.quantity * oi.price, 0))
               SEPARATOR '|'
           ) as items_detail
    FROM orders o
    JOIN tables t ON o.table_id = t.id
    JOIN users u ON o.waiter_id = u.id
    JOIN payments p ON o.id = p.order_id
    JOIN users uc ON p.cashier_id = uc.id
    LEFT JOIN order_items oi ON o.id = oi.order_id
    LEFT JOIN menu_items mi ON oi.menu_item_id = mi.id
    WHERE o.id = ?
    GROUP BY o.id
");
$stmt->execute([$order_id]);
$order = $stmt->fetch();

if (!$order) {
    header("Location: index.php?error=Order not found");
    exit();
}

// If daily_order_number is null, assign one
if (!$order['daily_order_number']) {
    // Get order date
    $order_date = date('Y-m-d', strtotime($order['order_time']));

    // Get next daily order number for that date
    $stmt = $pdo->prepare("
        SELECT COALESCE(MAX(daily_order_number), 0) + 1 
        FROM orders 
        WHERE DATE(order_time) = ?
    ");
    $stmt->execute([$order_date]);
    $next_number = $stmt->fetchColumn();

    // Update the order with the daily order number
    $stmt = $pdo->prepare("UPDATE orders SET daily_order_number = ? WHERE id = ?");
    $stmt->execute([$next_number, $order_id]);

    $order['daily_order_number'] = $next_number;
}

// Format items for display
$items = [];
if ($order['items_detail']) {
    $items_raw = explode('|', $order['items_detail']);
    foreach ($items_raw as $item) {
        $items[] = $item;
    }
}

// Calculate change if cash payment
$change = 0;
if ($order['payment_method'] == 'cash') {
    $cash_received = $order['cash_received'] ?? $order['payment_amount'];
    $change = $cash_received - $order['payment_amount'];
}

// Payment method labels
$payment_methods = [
    'cash' => 'Tunai',
    'debit' => 'Kartu Debit',
    'credit' => 'Kartu Kredit',
    'digital' => 'E-Wallet'
];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Struk Pembayaran - MIRESTA</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <!-- Use a more reliable version of html2canvas -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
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
                    <li><a href="../cashier/index.php" class="active">💰 Kasir</a></li>
                <?php endif; ?>

                <li><a href="../auth/logout.php">🚪 Logout</a></li>
            </ul>
        </nav>

        <main class="content">
            <div class="receipt-header">
                <h1>📄 Struk Pembayaran</h1>
                <?php if ($success): ?>
                    <div class="alert alert-success">
                        <strong>✅ <?php echo htmlspecialchars($success); ?></strong>
                    </div>
                <?php endif; ?>
            </div>

            <div class="receipt-container">
                <div class="receipt" id="receipt">
                    <div class="receipt-header-print">
                        <div class="restaurant-info">
                            <h2>MIRESTA</h2>
                            <p>Restoran & Café</p>
                            <p>📍 Jl. Dipati Ukur No.112-116, Bandung</p>
                            <p>📞 Telp: (022) 2504119</p>
                        </div>
                        <div class="receipt-line-dots">................................................................</div>
                    </div>

                    <div class="receipt-details">
                        <div class="receipt-info">
                            <div class="info-row">
                                <span>No. Order</span>
                                <span>#<?php echo str_pad($order['daily_order_number'], 3, '0', STR_PAD_LEFT); ?></span>
                            </div>
                            <div class="info-row">
                                <span>Meja</span>
                                <span><?php echo $order['table_number']; ?></span>
                            </div>
                            <div class="info-row">
                                <span>Pelayan</span>
                                <span><?php echo $order['waiter_name']; ?></span>
                            </div>
                            <div class="info-row">
                                <span>Kasir</span>
                                <span><?php echo $order['cashier_name']; ?></span>
                            </div>
                            <div class="info-row">
                                <span>Tanggal</span>
                                <span><?php echo date('d/m/Y H:i', strtotime($order['payment_time'])); ?></span>
                            </div>
                            <?php if ($order['customer_name']): ?>
                                <div class="info-row">
                                    <span>Pelanggan</span>
                                    <span><?php echo htmlspecialchars($order['customer_name']); ?></span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="receipt-line-dots">................................................................</div>

                        <div class="receipt-items">
                            <div class="section-title">Detail Pesanan</div>
                            <?php foreach ($items as $item): ?>
                                <div class="item-row">
                                    <?php
                                    // Parse item details for better formatting
                                    $item_parts = explode(' @ ', $item);
                                    $item_name = $item_parts[0];
                                    $price_part = isset($item_parts[1]) ? $item_parts[1] : '';
                                    echo $item_name;
                                    if ($price_part) {
                                        $price_details = explode(' = ', $price_part);
                                        if (count($price_details) == 2) {
                                            echo '<div class="item-price">' . trim($price_details[1]) . '</div>';
                                        }
                                    }
                                    ?>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="receipt-line-dots">................................................................</div>

                        <div class="receipt-total">
                            <div class="total-row">
                                <span>Subtotal</span>
                                <span>Rp <?php echo number_format($order['total_amount'], 0, ',', '.'); ?></span>
                            </div>
                            <div class="total-row grand-total">
                                <span>TOTAL</span>
                                <span>Rp <?php echo number_format($order['total_amount'], 0, ',', '.'); ?></span>
                            </div>
                        </div>

                        <div class="receipt-line-dots">................................................................</div>

                        <div class="payment-details">
                            <div class="section-title">Pembayaran</div>
                            <div class="payment-row">
                                <span>Metode</span>
                                <span><?php echo $payment_methods[$order['payment_method']] ?? $order['payment_method']; ?></span>
                            </div>

                            <?php if ($order['payment_method'] == 'cash'): ?>
                                <div class="payment-row">
                                    <span>Uang Diterima</span>
                                    <span>Rp <?php echo number_format($cash_received, 0, ',', '.'); ?></span>
                                </div>
                                <div class="payment-row">
                                    <span>Kembalian</span>
                                    <span>Rp <?php echo number_format($change, 0, ',', '.'); ?></span>
                                </div>
                            <?php else: ?>
                                <div class="payment-row">
                                    <span>Jumlah Dibayar</span>
                                    <span>Rp <?php echo number_format($order['payment_amount'], 0, ',', '.'); ?></span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php if ($order['notes']): ?>
                            <div class="receipt-line-dots">................................................................</div>
                            <div class="receipt-notes">
                                <div class="section-title">Catatan</div>
                                <div class="note-text"><?php echo htmlspecialchars($order['notes']); ?></div>
                            </div>
                        <?php endif; ?>

                        <div class="receipt-line-dots">................................................................</div>

                        <div class="receipt-footer">
                            <p>🔸 Terima kasih atas kunjungan Anda!</p>
                            <p>Semoga hari Anda menyenangkan!</p>
                            <div class="receipt-code">
                                <p>ID: <?php echo strtoupper(substr(md5($order['id'] . $order['payment_time']), 0, 8)); ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="receipt-actions">
                    <button onclick="printReceipt()" class="btn btn-primary">
                        🖨️ Cetak Struk
                    </button>
                    <button onclick="window.location.href='index.php'" class="btn btn-secondary">
                        ← Kembali ke Kasir
                    </button>
                    <button onclick="downloadReceiptAsImage()" class="btn btn-success">
                        📱 Download Gambar
                    </button>
                </div>
            </div>
        </main>
    </div>

    <!-- Loading modal -->
    <div id="loadingModal" class="modal">
        <div class="modal-content">
            <div class="loading-spinner"></div>
            <p>Sedang memproses struk...</p>
        </div>
    </div>

    <script>
        function printReceipt() {
            const receiptContent = document.getElementById('receipt').innerHTML;
            const printWindow = window.open('', '_blank');
            printWindow.document.write(`
                <html>
                <head>
                    <title>Struk Pembayaran #<?php echo str_pad($order['daily_order_number'], 3, '0', STR_PAD_LEFT); ?></title>
                    <style>
                        body { 
                            font-family: 'Courier New', monospace; 
                            font-size: 12px; 
                            margin: 20px; 
                            color: #000;
                        }
                        .receipt { 
                            width: 300px; 
                            margin: 0 auto; 
                        }
                        .restaurant-info { 
                            text-align: center; 
                            margin-bottom: 15px; 
                        }
                        .restaurant-info h2 { 
                            margin: 0; 
                            font-size: 18px; 
                            font-weight: bold;
                        }
                        .restaurant-info p { 
                            margin: 2px 0; 
                            font-size: 11px;
                        }
                        .receipt-line-dots { 
                            text-align: center; 
                            margin: 8px 0; 
                            font-size: 10px;
                        }
                        .info-row, .total-row, .payment-row { 
                            display: flex; 
                            justify-content: space-between; 
                            margin: 2px 0; 
                            font-size: 11px;
                        }
                        .section-title {
                            text-align: center;
                            font-weight: bold;
                            margin: 5px 0;
                            font-size: 12px;
                        }
                        .item-row { 
                            margin: 3px 0; 
                            font-size: 11px; 
                        }
                        .item-price {
                            text-align: right;
                            margin-top: 2px;
                        }
                        .grand-total { 
                            font-weight: bold; 
                            font-size: 12px; 
                            border-top: 1px solid #000; 
                            padding-top: 3px; 
                            margin-top: 3px;
                        }
                        .receipt-footer { 
                            text-align: center; 
                            margin-top: 15px; 
                        }
                        .receipt-footer p { 
                            margin: 2px 0; 
                            font-size: 11px; 
                        }
                        .receipt-code { 
                            font-weight: bold; 
                            font-size: 10px;
                            margin-top: 10px;
                        }
                        .receipt-notes {
                            margin: 10px 0;
                        }
                        .note-text {
                            font-size: 11px;
                            text-align: center;
                            font-style: italic;
                        }
                        @media print {
                            body { margin: 0; }
                            .receipt { width: 100%; }
                        }
                    </style>
                </head>
                <body>
                    <div class="receipt">
                        ${receiptContent}
                    </div>
                </body>
                </html>
            `);
            printWindow.document.close();
            printWindow.print();
        }

        function showLoading() {
            document.getElementById('loadingModal').style.display = 'block';
        }

        function hideLoading() {
            document.getElementById('loadingModal').style.display = 'none';
        }

        // Fixed download function
        function downloadReceiptAsImage() {
            showLoading();

            const receiptElement = document.getElementById('receipt');

            // Force layout recalculation
            receiptElement.style.display = 'block';
            receiptElement.style.visibility = 'visible';

            // Wait for any layout changes
            setTimeout(() => {
                html2canvas(receiptElement, {
                    allowTaint: true,
                    useCORS: true,
                    scale: 2,
                    backgroundColor: '#ffffff',
                    logging: false,
                    onclone: function(clonedDoc) {
                        // Ensure the cloned element is visible
                        const clonedReceipt = clonedDoc.getElementById('receipt');
                        if (clonedReceipt) {
                            clonedReceipt.style.display = 'block';
                            clonedReceipt.style.visibility = 'visible';
                            clonedReceipt.style.opacity = '1';
                            clonedReceipt.style.transform = 'none';
                            clonedReceipt.style.position = 'static';
                        }
                    }
                }).then(function(canvas) {
                    try {
                        // Create download link
                        const link = document.createElement('a');
                        link.download = `struk_miresta_${String(<?php echo $order['daily_order_number']; ?>).padStart(3, '0')}.png`;
                        link.href = canvas.toDataURL('image/png');

                        // Trigger download
                        document.body.appendChild(link);
                        link.click();
                        document.body.removeChild(link);

                        hideLoading();

                        // Show success message
                        const successDiv = document.createElement('div');
                        successDiv.className = 'alert alert-success';
                        successDiv.style.position = 'fixed';
                        successDiv.style.top = '20px';
                        successDiv.style.right = '20px';
                        successDiv.style.zIndex = '9999';
                        successDiv.style.minWidth = '300px';
                        successDiv.innerHTML = '<strong>✅ Struk berhasil didownload!</strong>';
                        document.body.appendChild(successDiv);

                        setTimeout(() => {
                            document.body.removeChild(successDiv);
                        }, 3000);

                    } catch (error) {
                        console.error('Error saving image:', error);
                        hideLoading();
                        alert('Gagal menyimpan gambar. Silakan coba lagi.');
                    }
                }).catch(function(error) {
                    console.error('Error generating image:', error);
                    hideLoading();
                    alert('Gagal membuat gambar struk. Silakan coba lagi.');
                });
            }, 1000);
        }

        // Auto print confirmation after success
        <?php if ($success): ?>
            setTimeout(function() {
                if (confirm('Pembayaran berhasil! Apakah Anda ingin mencetak struk sekarang?')) {
                    printReceipt();
                }
            }, 1000);
        <?php endif; ?>
    </script>

    <style>
        .receipt-header {
            margin-bottom: 30px;
        }

        .receipt-container {
            max-width: 500px;
            margin: 0 auto;
        }

        .receipt {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            margin-bottom: 30px;
            font-family: 'Courier New', monospace;
            font-size: 12px;
            line-height: 1.3;
            color: #000;
            width: 400px;
            margin-left: auto;
            margin-right: auto;
            position: relative;
            z-index: 1;
            display: block;
            visibility: visible;
            opacity: 1;
        }

        .receipt-header-print {
            margin-bottom: 20px;
        }

        .restaurant-info {
            text-align: center;
            margin-bottom: 15px;
        }

        .restaurant-info h2 {
            margin: 0;
            font-size: 20px;
            font-weight: bold;
            color: #000;
        }

        .restaurant-info p {
            margin: 3px 0;
            color: #000;
            font-size: 11px;
        }

        .receipt-line-dots {
            text-align: center;
            margin: 10px 0;
            font-size: 10px;
            color: #000;
        }

        .receipt-info {
            margin-bottom: 15px;
        }

        .info-row,
        .total-row,
        .payment-row {
            display: flex;
            justify-content: space-between;
            margin: 4px 0;
            font-size: 11px;
            color: #000;
        }

        .section-title {
            text-align: center;
            font-weight: bold;
            margin: 8px 0;
            font-size: 12px;
            color: #000;
        }

        .receipt-items {
            margin-bottom: 15px;
        }

        .item-row {
            margin: 5px 0;
            font-size: 11px;
            line-height: 1.2;
            color: #000;
        }

        .item-price {
            text-align: right;
            margin-top: 2px;
            font-weight: normal;
            color: #000;
        }

        .receipt-total {
            margin: 15px 0;
        }

        .grand-total {
            font-weight: bold;
            font-size: 12px;
            border-top: 1px solid #000;
            padding-top: 5px;
            margin-top: 5px;
        }

        .payment-details {
            margin: 15px 0;
        }

        .receipt-notes {
            margin: 15px 0;
        }

        .note-text {
            font-size: 11px;
            text-align: center;
            font-style: italic;
            color: #666;
        }

        .receipt-footer {
            text-align: center;
            margin-top: 20px;
        }

        .receipt-footer p {
            margin: 3px 0;
            color: #000;
            font-size: 11px;
        }

        .receipt-code {
            font-weight: bold;
            color: #000;
            font-size: 10px;
            margin-top: 10px;
        }

        .receipt-actions {
            display: flex;
            justify-content: center;
            gap: 15px;
            flex-wrap: wrap;
        }

        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 500;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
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

        /* Loading Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
        }

        .modal-content {
            background-color: #fefefe;
            margin: 15% auto;
            padding: 20px;
            border: none;
            border-radius: 8px;
            width: 300px;
            text-align: center;
        }

        .loading-spinner {
            border: 4px solid #f3f3f3;
            border-top: 4px solid #3498db;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            animation: spin 1s linear infinite;
            margin: 0 auto 20px;
        }

        @keyframes spin {
            0% {
                transform: rotate(0deg);
            }

            100% {
                transform: rotate(360deg);
            }
        }

        @media print {

            .sidebar,
            .receipt-actions,
            .receipt-header h1 {
                display: none !important;
            }

            .content {
                margin: 0 !important;
                padding: 0 !important;
            }

            .receipt {
                box-shadow: none;
                border: none;
                margin: 0;
                padding: 15px;
            }
        }

        @media (max-width: 768px) {
            .receipt-actions {
                flex-direction: column;
                align-items: center;
            }

            .receipt {
                padding: 15px;
                width: 90%;
                max-width: 400px;
            }
        }
    </style> 
</body>

</html>