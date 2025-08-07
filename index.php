<?php
session_start();
require_once 'config/database.php';

// Redirect jika sudah login
if (isset($_SESSION['user_id'])) {
    header("Location: modules/dashboard/index.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MIRESTA - Sistem Manajemen Restoran</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #4a90e2 0%,rgb(91, 41, 185) 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .login-container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15);
            overflow: hidden;
            max-width: 900px;
            width: 100%;
            height: fit-content;
            display: flex;
            align-items: stretch;
            padding: 30px;
            gap: 40px;
        }

        .left-panel {
            flex: 1;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .login-header {
            text-align: center;
            margin-bottom: 1.5rem;
        }

        .login-title {
            font-size: 2.8rem;
            font-weight: bold;
            color: #333;
            margin-bottom: 0.8rem;
            letter-spacing: 0.1em;
        }

        .login-subtitle {
            color: #666;
            font-size: 1rem;
            margin-bottom: 1.5rem;
        }

        .underline {
            width: 80px;
            height: 4px;
            background: linear-gradient(135deg,rgb(119, 74, 226) 0%,rgb(94, 41, 185) 100%);
            margin: 0 auto 1.5rem;
            border-radius: 2px;
        }

        .form-group {
            margin-bottom: 1.2rem;
        }

        .form-label {
            display: block;
            margin-bottom: 0.6rem;
            color: #333;
            font-weight: 600;
            font-size: 1rem;
        }

        .form-input {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e1e5e9;
            border-radius: 10px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: #f8f9fa;
        }

        .form-input:focus {
            outline: none;
            border-color: #4a90e2;
            background: white;
            box-shadow: 0 0 0 3px rgba(74, 144, 226, 0.1);
        }

        .form-input::placeholder {
            color: #999;
            font-style: italic;
        }

        .login-btn {
            width: 100%;
            padding: 12px;
            background: linear-gradient(135deg,rgb(119, 74, 226) 0%,rgb(94, 41, 185) 100%);
            border: none;
            border-radius: 10px;
            color: white;
            font-size: 1.1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-bottom: 1rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .login-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(74, 144, 226, 0.3);
        }

        .forgot-password {
            text-align: center;
            margin-bottom: 1rem;
        }

        .forgot-password a {
            color: #4a90e2;
            text-decoration: none;
            font-weight: 500;
            font-size: 0.95rem;
        }

        .forgot-password a:hover {
            text-decoration: underline;
        }

        .right-panel {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
        }

        .illustration-container {
            text-align: center;
            position: relative;
        }

        .food-illustration {
            width: 300px;
            height: 240px;
            position: relative;
            margin-bottom: 1rem;
        }

        .plate {
            width: 250px;
            height: 150px;
            background: linear-gradient(145deg,rgb(119, 74, 226),rgb(94, 41, 185));
            border-radius: 50%;
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
        }

        .plate::before {
            content: '';
            position: absolute;
            top: 10px;
            left: 10px;
            right: 10px;
            bottom: 10px;
            background: #f8f9fa;
            border-radius: 50%;
            box-shadow: inset 0 5px 15px rgba(0, 0, 0, 0.1);
        }

        .food-item {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            z-index: 2;
        }

        .rendang {
            width: 140px;
            height: 85px;
            background: linear-gradient(145deg, #8B4513, #A0522D);
            border-radius: 20px 30px 25px 15px;
            position: relative;
            box-shadow: 0 8px 20px rgba(139, 69, 19, 0.3);
        }

        .rendang::before {
            content: '';
            position: absolute;
            top: 10px;
            left: 15px;
            width: 20px;
            height: 15px;
            background: #228B22;
            border-radius: 50% 10px 50% 10px;
            transform: rotate(45deg);
        }

        .rendang::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: repeating-linear-gradient(
                45deg,
                transparent,
                transparent 3px,
                rgba(255, 255, 255, 0.1) 3px,
                rgba(255, 255, 255, 0.1) 6px
            );
            border-radius: inherit;
        }

        .spice-dots {
            position: absolute;
            width: 100%;
            height: 100%;
        }

        .spice-dot {
            position: absolute;
            width: 4px;
            height: 4px;
            background: #FFD700;
            border-radius: 50%;
            animation: sparkle 2s ease-in-out infinite;
        }

        .spice-dot:nth-child(1) { top: 20%; left: 30%; animation-delay: 0s; }
        .spice-dot:nth-child(2) { top: 40%; left: 60%; animation-delay: 0.5s; }
        .spice-dot:nth-child(3) { top: 60%; left: 40%; animation-delay: 1s; }
        .spice-dot:nth-child(4) { top: 30%; left: 70%; animation-delay: 1.5s; }

        @keyframes sparkle {
            0%, 100% { opacity: 0.7; transform: scale(1); }
            50% { opacity: 1; transform: scale(1.2); }
        }

        .food-title {
            font-size: 2rem;
            font-weight: bold;
            color: #8B4513;
            font-family: 'Brush Script MT', cursive;
            text-shadow: 2px 2px 4px rgba(0, 0, 0, 0.1);
            margin-top: 0.5rem;
        }

        .shadow {
            position: absolute;
            bottom: -20px;
            left: 50%;
            transform: translateX(-50%);
            width: 200px;
            height: 30px;
            background: radial-gradient(ellipse, rgba(0, 0, 0, 0.1) 0%, transparent 70%);
            border-radius: 50%;
        }

        .error {
            background: #fee;
            border: 1px solid #fcc;
            color: #c66;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 1rem;
            font-size: 0.95rem;
            text-align: center;
        }

        .demo-accounts {
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            border-radius: 12px;
            padding: 1rem;
            border-left: 4px solid #4a90e2;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        }

        .demo-accounts h4 {
            color: #333;
            margin-bottom: 0.6rem;
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .demo-accounts p {
            margin-bottom: 0.3rem;
            font-size: 0.8rem;
            color: #555;
            padding: 0.1rem 0;
            line-height: 1.3;
            display: flex;
            align-items: center;
        }

        .demo-accounts strong {
            color: #4a90e2;
            font-weight: 600;
            display: inline-block;
            min-width: 120px;
            text-align: left;
        }

        @media (max-width: 1024px) {
            .login-container {
                flex-direction: column;
                gap: 25px;
                padding: 25px;
            }

            .food-illustration {
                width: 250px;
                height: 200px;
            }

            .plate {
                width: 200px;
                height: 120px;
            }

            .rendang {
                width: 110px;
                height: 70px;
            }

            .food-title {
                font-size: 1.7rem;
            }
        }

        @media (max-width: 768px) {
            .login-container {
                margin: 10px;
                padding: 20px;
            }

            .login-title {
                font-size: 2.2rem;
            }

            .food-illustration {
                width: 200px;
                height: 160px;
            }

            .plate {
                width: 160px;
                height: 100px;
            }

            .rendang {
                width: 90px;
                height: 55px;
            }

            .food-title {
                font-size: 1.5rem;
            }

            .demo-accounts {
                padding: 0.8rem;
            }

            .demo-accounts p {
                font-size: 0.75rem;
            }

            .demo-accounts strong {
                min-width: 100px;
            }
        }

        @media (max-width: 480px) {
            .login-container {
                padding: 15px;
                gap: 20px;
            }

            .login-title {
                font-size: 2rem;
            }

            .demo-accounts {
                padding: 0.7rem;
            }

            .demo-accounts h4 {
                font-size: 0.85rem;
            }

            .demo-accounts p {
                font-size: 0.7rem;
            }

            .demo-accounts strong {
                min-width: 100px;
            }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <!-- Left Panel - Login Form -->
        <div class="left-panel">
            <div class="login-header">
                <h1 class="login-title">LOGIN</h1>
                <div class="underline"></div>
                <p class="login-subtitle">Sistem Manajemen Restoran MIRESTA</p>
            </div>

            <?php if(isset($_GET['error'])): ?>
                <div class="error">
                    <i class="fas fa-exclamation-triangle"></i>
                    Username atau password salah!
                </div>
            <?php endif; ?>

            <form action="modules/auth/login.php" method="POST">
                <div class="form-group">
                    <label class="form-label">Username</label>
                    <input type="text" name="username" class="form-input" placeholder="Username" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Password</label>
                    <input type="password" name="password" class="form-input" placeholder="Password" required>
                </div>

                <button type="submit" class="login-btn">Login</button>
            </form>

            <div class="forgot-password">
                <a href="#" onclick="alert('Silakan hubungi administrator untuk reset password')">Forgot Password?</a>
            </div>

            <div class="demo-accounts">
                <h4><i class="fas fa-key"></i> Demo Accounts:</h4>
                <p><strong>Pak Resto Unikom</strong>: admin / admin123</p>
                <p><strong>Pelayan</strong>: waiter1 / waiter123</p>
                <p><strong>Koki</strong>: kitchen1 / kitchen123</p>
                <p><strong>Kasir</strong>: cashier1 / cashier123</p>
            </div>
        </div>

        <!-- Right Panel - Food Illustration -->
        <div class="right-panel">
            <div class="illustration-container">
                <div class="food-illustration">
                    <div class="plate"></div>
                    <div class="food-item">
                        <div class="rendang">
                            <div class="spice-dots">
                                <div class="spice-dot"></div>
                                <div class="spice-dot"></div>
                                <div class="spice-dot"></div>
                                <div class="spice-dot"></div>
                            </div>
                        </div>
                    </div>
                    <div class="shadow"></div>
                </div>
                <h2 class="food-title">Miresta</h2>
            </div>
        </div>
    </div>

    <script>
        // Add smooth animations on page load
        document.addEventListener('DOMContentLoaded', function() {
            const inputs = document.querySelectorAll('.form-input');
            
            inputs.forEach(input => {
                input.addEventListener('focus', function() {
                    this.style.transform = 'translateY(-2px)';
                });
                
                input.addEventListener('blur', function() {
                    this.style.transform = 'translateY(0)';
                });
            });

            // Add floating animation to the illustration
            const illustration = document.querySelector('.food-illustration');
            let floatDirection = 1;
            
            setInterval(() => {
                illustration.style.transform = `translateY(${Math.sin(Date.now() * 0.001) * 5}px)`;
            }, 16);
        });
    </script>
</body>
</html>