<?php
session_start();
require_once '../../config/database.php';

if ($_POST) {
    $username = $_POST['username'];
    $password = md5($_POST['password']);
    
    try {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND password = ?");
        $stmt->execute([$username, $password]);
        $user = $stmt->fetch();
        
        if ($user) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['full_name'] = $user['full_name'];
            
            header("Location: ../dashboard/dashboard.php");
            exit();
        } else {
            header("Location: ../../dashboard.php?error=1");
            exit();
        }
    } catch(PDOException $e) {
        header("Location: ../../dashboard?error=1");
        exit();
    }
}
?>
