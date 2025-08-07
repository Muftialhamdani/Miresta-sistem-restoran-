<?php
session_start();
require_once '../../config/database.php';
require_once '../../includes/auth_check.php';

if (!in_array($_SESSION['role'], ['admin', 'kitchen'])) {
    header("Location: ../dashboard/index.php");
    exit();
}

// Get orders for kitchen dengan sistem penomoran yang konsisten
$stmt = $pdo->query("
    SELECT o.*, t.table_number,
           -- Gunakan ROW_NUMBER untuk penomoran konsisten berdasarkan order_time
           ROW_NUMBER() OVER (ORDER BY o.order_time ASC) as display_order_number,
           GROUP_CONCAT(
               CONCAT(oi.quantity, 'x ', mi.name, 
                      CASE WHEN oi.notes != '' THEN CONCAT(' (', oi.notes, ')') ELSE '' END)
               SEPARATOR '<br>'
           ) as items
    FROM orders o
    JOIN tables t ON o.table_id = t.id
    JOIN order_items oi ON o.id = oi.order_id
    JOIN menu_items mi ON oi.menu_item_id = mi.id
    WHERE o.status IN ('pending', 'cooking')
    GROUP BY o.id
    ORDER BY o.order_time ASC
");
$kitchen_orders = $stmt->fetchAll();

// Alternative: Jika ingin menggunakan sistem penomoran harian
// Uncomment kode di bawah ini jika ingin penomoran reset setiap hari
/*
$stmt = $pdo->query("
    SELECT o.*, t.table_number,
           -- Penomoran berdasarkan hari ini saja
           ROW_NUMBER() OVER (
               PARTITION BY DATE(o.order_time) 
               ORDER BY o.order_time ASC
           ) as display_order_number,
           GROUP_CONCAT(
               CONCAT(oi.quantity, 'x ', mi.name, 
                      CASE WHEN oi.notes != '' THEN CONCAT(' (', oi.notes, ')') ELSE '' END)
               SEPARATOR '<br>'
           ) as items
    FROM orders o
    JOIN tables t ON o.table_id = t.id
    JOIN order_items oi ON o.id = oi.order_id
    JOIN menu_items mi ON oi.menu_item_id = mi.id
    WHERE o.status IN ('pending', 'cooking')
    AND DATE(o.order_time) = CURDATE()
    GROUP BY o.id
    ORDER BY o.order_time ASC
");
$kitchen_orders = $stmt->fetchAll();
*/
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dapur - MIRESTA</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .kitchen-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .kitchen-stats .stat-card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            text-align: center;
            border-top: 4px solid #6366f1;
        }

        .kitchen-stats .stat-card h3 {
            color: #6b7280;
            font-size: 14px;
            font-weight: 500;
            margin: 0 0 10px 0;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .kitchen-stats .stat-card p {
            color: #1f2937;
            font-size: 36px;
            font-weight: 700;
            margin: 0;
        }

        .kitchen-board {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
        }

        .kitchen-column {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }

        .kitchen-column h3 {
            background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
            color: white;
            margin: 0;
            padding: 20px;
            font-size: 18px;
            font-weight: 600;
            text-align: center;
        }

        .orders-queue {
            padding: 20px;
            min-height: 400px;
        }

        .kitchen-ticket {
            background: #f8fafc;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            margin-bottom: 20px;
            overflow: hidden;
            transition: all 0.3s ease;
        }

        .kitchen-ticket:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
        }

        .kitchen-ticket.pending {
            border-left: 6px solid #f59e0b;
        }

        .kitchen-ticket.cooking {
            border-left: 6px solid #ef4444;
            background: #fef2f2;
        }

        .kitchen-ticket.new-order {
            animation: newOrderPulse 2s ease-in-out;
            border-left: 6px solid #10b981;
        }

        @keyframes newOrderPulse {
            0% {
                box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7);
            }

            50% {
                box-shadow: 0 0 0 20px rgba(16, 185, 129, 0);
            }

            100% {
                box-shadow: 0 0 0 0 rgba(16, 185, 129, 0);
            }
        }

        .ticket-header {
            background: white;
            padding: 15px;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }

        .ticket-header h4 {
            margin: 0;
            color: #1f2937;
            font-weight: 600;
            font-size: 16px;
        }

        .ticket-header .table {
            background: #6366f1;
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }

        .ticket-header .time {
            color: #6b7280;
            font-size: 14px;
            font-weight: 500;
        }

        .ticket-items {
            padding: 15px;
            line-height: 1.6;
            color: #374151;
        }

        .ticket-actions {
            padding: 0 15px 15px;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            font-size: 14px;
            transition: all 0.3s ease;
            width: 100%;
        }

        .btn-warning {
            background: #f59e0b;
            color: white;
        }

        .btn-warning:hover {
            background: #d97706;
            transform: translateY(-1px);
        }

        .btn-success {
            background: #10b981;
            color: white;
        }

        .btn-success:hover {
            background: #059669;
            transform: translateY(-1px);
        }

        .waiting-time,
        .cooking-time {
            padding: 10px 15px;
            background: #f1f5f9;
            border-top: 1px solid #e2e8f0;
            font-size: 12px;
            font-weight: 500;
            color: #64748b;
        }

        .timer {
            font-weight: 600;
            color: #1f2937;
        }

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #9ca3af;
        }

        .empty-state-icon {
            font-size: 48px;
            margin-bottom: 15px;
            opacity: 0.5;
        }

        .empty-state-text {
            font-size: 16px;
            font-weight: 500;
        }

        .notification-badge {
            position: fixed;
            top: 20px;
            right: 20px;
            background: #ef4444;
            color: white;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            display: none;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            font-weight: 600;
            animation: bounce 1s infinite;
            z-index: 1000;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.2);
        }

        @keyframes bounce {

            0%,
            20%,
            50%,
            80%,
            100% {
                transform: translateY(0);
            }

            40% {
                transform: translateY(-10px);
            }

            60% {
                transform: translateY(-5px);
            }
        }

        .sound-toggle {
            position: fixed;
            bottom: 20px;
            right: 20px;
            background: #6366f1;
            color: white;
            border: none;
            border-radius: 50%;
            width: 50px;
            height: 50px;
            font-size: 20px;
            cursor: pointer;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.2);
            transition: all 0.3s ease;
            z-index: 1000;
        }

        .sound-toggle:hover {
            transform: scale(1.1);
        }

        .sound-toggle.muted {
            background: #ef4444;
        }

        .debug-info {
            background: #f3f4f6;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            padding: 10px;
            margin-bottom: 20px;
            font-size: 12px;
            color: #6b7280;
        }

        @media (max-width: 768px) {
            .kitchen-board {
                grid-template-columns: 1fr;
            }

            .kitchen-stats {
                grid-template-columns: 1fr;
            }

            .ticket-header {
                flex-direction: column;
                align-items: flex-start;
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
                    <li><a href="../kitchen/index.php" class="active">🍳 Dapur</a></li>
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
            <!-- Notification Badge -->
            <div id="newOrderBadge" class="notification-badge">!</div>

            <!-- Sound Toggle Button -->
            <button id="soundToggle" class="sound-toggle" title="Toggle Sound">🔊</button>

            <h1>🍳 Dapur - Antrian Pesanan</h1>

            <div class="kitchen-stats">
                <div class="stat-card">
                    <h3>Antrian Pending</h3>
                    <p id="pendingCount"><?php
                                            $pending = array_filter($kitchen_orders, function ($o) {
                                                return $o['status'] == 'pending';
                                            });
                                            echo count($pending);
                                            ?></p>
                </div>
                <div class="stat-card">
                    <h3>Sedang Dimasak</h3>
                    <p id="cookingCount"><?php
                                            $cooking = array_filter($kitchen_orders, function ($o) {
                                                return $o['status'] == 'cooking';
                                            });
                                            echo count($cooking);
                                            ?></p>
                </div>
            </div>

            <div class="kitchen-board">
                <div class="kitchen-column">
                    <h3>🕐 Pesanan Baru</h3>
                    <div class="orders-queue" id="pendingOrders">
                        <?php
                        $hasPending = false;
                        foreach ($kitchen_orders as $order):
                            if ($order['status'] == 'pending'):
                                $hasPending = true;
                        ?>
                                <div class="kitchen-ticket pending" data-order-id="<?php echo $order['id']; ?>">
                                    <div class="ticket-header">
                                        <h4>Order #<?php echo $order['display_order_number']; ?></h4>
                                        <span class="table"> <?php echo $order['table_number']; ?></span>
                                        <span class="time"><?php echo date('H:i', strtotime($order['order_time'])); ?></span>
                                    </div>
                                    <div class="ticket-items">
                                        <?php echo $order['items']; ?>
                                    </div>
                                    <div class="ticket-actions">
                                        <button onclick="updateOrderStatus(<?php echo $order['id']; ?>, 'cooking')"
                                            class="btn btn-warning">Mulai Masak</button>
                                    </div>
                                    <div class="waiting-time">
                                        Menunggu: <span class="timer" data-start="<?php echo $order['order_time']; ?>"></span>
                                    </div>
                                </div>
                            <?php
                            endif;
                        endforeach;

                        if (!$hasPending):
                            ?>
                            <div class="empty-state">
                                <div class="empty-state-icon">📋</div>
                                <div class="empty-state-text">Tidak ada pesanan baru</div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="kitchen-column">
                    <h3>🔥 Sedang Dimasak</h3>
                    <div class="orders-queue" id="cookingOrders">
                        <?php
                        $hasCooking = false;
                        foreach ($kitchen_orders as $order):
                            if ($order['status'] == 'cooking'):
                                $hasCooking = true;
                        ?>
                                <div class="kitchen-ticket cooking" data-order-id="<?php echo $order['id']; ?>">
                                    <div class="ticket-header">
                                        <h4>Order #<?php echo $order['display_order_number']; ?></h4>
                                        <span class="table"> <?php echo $order['table_number']; ?></span>
                                        <span class="time"><?php echo date('H:i', strtotime($order['order_time'])); ?></span>
                                    </div>
                                    <div class="ticket-items">
                                        <?php echo $order['items']; ?>
                                    </div>
                                    <div class="ticket-actions">
                                        <button onclick="updateOrderStatus(<?php echo $order['id']; ?>, 'ready')"
                                            class="btn btn-success">Selesai</button>
                                    </div>
                                    <div class="cooking-time">
                                        Memasak: <span class="timer" data-start="<?php echo $order['order_time']; ?>"></span>
                                    </div>
                                </div>
                            <?php
                            endif;
                        endforeach;

                        if (!$hasCooking):
                            ?>
                            <div class="empty-state">
                                <div class="empty-state-icon">🍳</div>
                                <div class="empty-state-text">Tidak ada pesanan yang sedang dimasak</div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Hidden audio elements untuk notifikasi -->
    <audio id="notificationSound" preload="auto">
        <source src="../../assets/sounds/Loncengdapur.mp3" type="audio/mpeg">
        <source src="../../assets/sounds/Loncengdapur.wav" type="audio/wav">
        <source src="../../assets/sounds/Loncengdapur.ogg" type="audio/ogg">
        Your browser does not support the audio element.
    </audio>

    <script>
        // ===== NOTIFICATION SYSTEM - UPDATED VERSION =====
        class KitchenNotificationSystem {
            constructor() {
                this.soundEnabled = true;
                this.isPlaying = false;
                this.lastCheckTime = Date.now();
                this.existingOrderIds = new Set([<?php echo implode(',', array_column($kitchen_orders, 'id')); ?>]);
                this.pendingCount = <?php echo count($pending); ?>;
                this.totalOrders = <?php echo count($kitchen_orders); ?>;

                // DOM elements
                this.notificationSound = document.getElementById('notificationSound');
                this.newOrderBadge = document.getElementById('newOrderBadge');
                this.soundToggle = document.getElementById('soundToggle');

                // Timers
                this.checkOrdersInterval = null;
                this.timerUpdateInterval = null;
                this.autoRefreshTimeout = null;

                this.init();
            }

            init() {
                this.loadSoundPreference();
                this.setupEventListeners();
                this.startTimers();
                this.preloadAudio();
            }

            loadSoundPreference() {
                const savedPreference = localStorage.getItem('kitchenSoundEnabled');
                this.soundEnabled = savedPreference !== 'false';
                this.updateSoundToggleUI();
            }

            setupEventListeners() {
                // Sound toggle button
                this.soundToggle.addEventListener('click', () => {
                    this.toggleSound();
                });

                // Keyboard shortcuts
                document.addEventListener('keydown', (event) => {
                    if (event.ctrlKey && event.key === 'T') {
                        event.preventDefault();
                        this.testNotificationSound();
                    }
                    if (event.ctrlKey && event.key === 'M') {
                        event.preventDefault();
                        this.toggleSound();
                    }
                });

                // Page visibility change
                document.addEventListener('visibilitychange', () => {
                    if (document.hidden) {
                        this.pauseTimers();
                    } else {
                        this.resumeTimers();
                        this.checkForNewOrders();
                    }
                });

                // Audio events
                if (this.notificationSound) {
                    this.notificationSound.addEventListener('ended', () => {
                        this.isPlaying = false;
                    });

                    this.notificationSound.addEventListener('error', (e) => {
                        console.warn('Audio error:', e);
                        this.isPlaying = false;
                    });
                }
            }

            preloadAudio() {
                if (this.notificationSound) {
                    this.notificationSound.load();
                }
            }

            toggleSound() {
                this.soundEnabled = !this.soundEnabled;
                localStorage.setItem('kitchenSoundEnabled', this.soundEnabled.toString());
                this.updateSoundToggleUI();

                if (this.soundEnabled) {
                    this.testNotificationSound();
                }
            }

            updateSoundToggleUI() {
                if (this.soundToggle) {
                    this.soundToggle.textContent = this.soundEnabled ? '🔊' : '🔇';
                    this.soundToggle.className = this.soundEnabled ? 'sound-toggle' : 'sound-toggle muted';
                    this.soundToggle.title = this.soundEnabled ? 'Matikan Suara' : 'Nyalakan Suara';
                }
            }

            startTimers() {
                // Check for new orders every 5 seconds
                this.checkOrdersInterval = setInterval(() => {
                    this.checkForNewOrders();
                }, 5000);

                // Update timers every 30 seconds
                this.timerUpdateInterval = setInterval(() => {
                    this.updateTimers();
                }, 30000);

                // Auto refresh every 5 minutes
                this.autoRefreshTimeout = setTimeout(() => {
                    this.refreshPage();
                }, 300000);

                // Initial timer update
                this.updateTimers();
            }

            pauseTimers() {
                if (this.checkOrdersInterval) {
                    clearInterval(this.checkOrdersInterval);
                    this.checkOrdersInterval = null;
                }
            }

            resumeTimers() {
                if (!this.checkOrdersInterval) {
                    this.checkOrdersInterval = setInterval(() => {
                        this.checkForNewOrders();
                    }, 5000);
                }
            }

            async checkForNewOrders() {
                try {
                    const response = await fetch('check_new_orders.php', {
                        method: 'GET',
                        cache: 'no-cache',
                        headers: {
                            'Cache-Control': 'no-cache'
                        }
                    });

                    if (!response.ok) {
                        throw new Error(`HTTP error! status: ${response.status}`);
                    }

                    const data = await response.json();

                    if (data.success) {
                        this.processOrderUpdate(data);
                    }
                } catch (error) {
                    console.error('Error checking for new orders:', error);
                }
            }

            processOrderUpdate(data) {
                const currentOrderIds = new Set(data.order_ids);
                const newOrderIds = [...currentOrderIds].filter(id => !this.existingOrderIds.has(id));

                if (newOrderIds.length > 0) {
                    console.log('New orders detected:', newOrderIds);
                    this.handleNewOrders(newOrderIds);
                }

                // Update tracking data
                this.existingOrderIds = currentOrderIds;
                this.pendingCount = data.pending_count;
                this.totalOrders = data.total_orders;

                // Update UI counts
                this.updateCounts(data);
            }

            handleNewOrders(newOrderIds) {
                this.playNotificationSound();
                this.showNotificationBadge();

                // Refresh page after notification
                setTimeout(() => {
                    this.refreshPage();
                }, 2000);
            }

            updateCounts(data) {
                const pendingCountEl = document.getElementById('pendingCount');
                const cookingCountEl = document.getElementById('cookingCount');

                if (pendingCountEl) {
                    pendingCountEl.textContent = data.pending_count;
                }
                if (cookingCountEl) {
                    cookingCountEl.textContent = data.cooking_count;
                }
            }

            async playNotificationSound() {
                if (!this.soundEnabled || this.isPlaying) return;

                try {
                    if (this.notificationSound && this.notificationSound.readyState >= 3) {
                        this.isPlaying = true;
                        this.notificationSound.currentTime = 0;

                        const playPromise = this.notificationSound.play();

                        if (playPromise !== undefined) {
                            await playPromise;
                            console.log('Notification sound played successfully');
                        }
                    } else {
                        this.generateBeepSound();
                    }
                } catch (error) {
                    console.error('Could not play notification sound:', error);
                    this.generateBeepSound();
                } finally {
                    setTimeout(() => {
                        this.isPlaying = false;
                    }, 2000);
                }
            }
            generateBeepSound() {
                if (!this.soundEnabled) return;

                try {
                    const audioContext = new(window.AudioContext || window.webkitAudioContext)();
                    const oscillator = audioContext.createOscillator();
                    const gainNode = audioContext.createGain();

                    oscillator.connect(gainNode);
                    gainNode.connect(audioContext.destination);

                    oscillator.frequency.value = 800;
                    oscillator.type = 'sine';

                    gainNode.gain.setValueAtTime(0.3, audioContext.currentTime);
                    gainNode.gain.exponentialRampToValueAtTime(0.01, audioContext.currentTime + 0.5);

                    oscillator.start(audioContext.currentTime);
                    oscillator.stop(audioContext.currentTime + 0.5);
                } catch (error) {
                    console.error('Could not generate beep sound:', error);
                }
            }

            showNotificationBadge() {
                if (this.newOrderBadge) {
                    this.newOrderBadge.style.display = 'flex';
                    setTimeout(() => {
                        this.newOrderBadge.style.display = 'none';
                    }, 3000);
                }
            }

            updateTimers() {
                document.querySelectorAll('.timer').forEach(timer => {
                    const startTimeStr = timer.dataset.start;

                    // Fix 1: Parse dengan timezone yang konsisten
                    // Format: "2025-08-02 12:54:42" -> parse sebagai local time
                    const startTime = new Date(startTimeStr.replace(' ', 'T')); // ISO format
                    const now = new Date();

                    // Fix 2: Kalkulasi yang lebih akurat
                    const diffMs = now.getTime() - startTime.getTime();
                    const diffMinutes = Math.floor(diffMs / (1000 * 60));

                    // Fix 3: Pastikan tidak negatif
                    const minutes = Math.max(0, diffMinutes);

                    timer.textContent = minutes + ' menit';

                    // Color coding based on time
                    if (minutes > 30) {
                        timer.style.color = '#ef4444';
                        timer.style.fontWeight = '700';
                    } else if (minutes > 15) {
                        timer.style.color = '#f59e0b';
                        timer.style.fontWeight = '600';
                    } else {
                        timer.style.color = '#10b981';
                        timer.style.fontWeight = '500';
                    }
                });
            }

            testNotificationSound() {
                console.log('Testing notification sound...');
                this.playNotificationSound();
                this.showNotificationBadge();
            }

            refreshPage() {
                window.location.reload();
            }

            cleanup() {
                if (this.checkOrdersInterval) {
                    clearInterval(this.checkOrdersInterval);
                }
                if (this.timerUpdateInterval) {
                    clearInterval(this.timerUpdateInterval);
                }
                if (this.autoRefreshTimeout) {
                    clearTimeout(this.autoRefreshTimeout);
                }
            }
        }

        // ===== ORDER STATUS UPDATE FUNCTION =====
        function updateOrderStatus(orderId, status) {
            if (confirm('Yakin ingin mengubah status pesanan?')) {
                fetch('update_status.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: `order_id=${orderId}&status=${status}`
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            location.reload();
                        } else {
                            alert('Error: ' + data.message);
                        }
                    })
                    .catch(error => {
                        console.error('Error updating order status:', error);
                        alert('Terjadi kesalahan saat mengupdate status pesanan');
                    });
            }
        }

        // ===== INITIALIZE SYSTEM =====
        let notificationSystem;

        document.addEventListener('DOMContentLoaded', function() {
            notificationSystem = new KitchenNotificationSystem();
        });

        // Cleanup on page unload
        window.addEventListener('beforeunload', function() {
            if (notificationSystem) {
                notificationSystem.cleanup();
            }
        });
    </script>
</body>

</html>