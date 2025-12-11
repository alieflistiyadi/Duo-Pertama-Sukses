<?php
// Fungsi untuk mengecek autentikasi user
function checkAuth() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: login.php?error=session_expired');
        exit;
    }
    
    // Session fixation protection
    if (!isset($_SESSION['login_time']) || (time() - $_SESSION['login_time']) > 3600) {
        // Session expired after 1 hour
        session_destroy();
        header('Location: login.php?error=session_expired');
        exit;
    }
    
    // Session hijacking protection
    if ($_SESSION['ip_address'] !== $_SERVER['REMOTE_ADDR'] || 
        $_SESSION['user_agent'] !== $_SERVER['HTTP_USER_AGENT']) {
        session_destroy();
        header('Location: login.php?error=security_breach');
        exit;
    }
    
    // Renew session
    $_SESSION['login_time'] = time();
}

// Fungsi untuk mengecek level user
function checkLevel($allowed_levels) {
    if (!isset($_SESSION['level']) || !in_array($_SESSION['level'], $allowed_levels)) {
        header('Location: ../index.html');
        exit;
    }
}

// Fungsi untuk mendapatkan level user
function getUserLevel() {
    return $_SESSION['level'] ?? 'guest';
}

// Fungsi untuk mendapatkan nama user
function getUserName() {
    return $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'User';
}

// Fungsi untuk menormalisasi level user
function normalizeUserLevel($level) {
    $level = strtolower(trim($level));
    $allowed_levels = ['super_admin', 'admin', 'staff'];
    return in_array($level, $allowed_levels) ? $level : 'staff';
}

// Fungsi untuk mengecek apakah user bisa edit admin order
function canEditAdminOrder($user_level) {
    return in_array($user_level, ['super_admin', 'staff']);
}

// Fungsi untuk mengecek apakah user bisa edit purchase order
function canEditPurchaseOrder($user_level) {
    return in_array($user_level, ['super_admin', 'staff']);
}

// Fungsi untuk mengecek apakah user bisa menghapus purchase order
function canDeletePurchaseOrder($user_level) {
    return in_array($user_level, ['super_admin', 'staff']);
}

// CSRF Protection Functions
function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validateCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// Brute Force Protection Functions
function checkLoginAttempts($conn, $username, $ip_address) {
    $time_limit = time() - 60; // 1 minute
    $stmt = $conn->prepare("SELECT COUNT(*) as attempts FROM login_attempts WHERE (username = ? OR ip_address = ?) AND attempt_time > ? AND success = 0");
    $stmt->bind_param("ssi", $username, $ip_address, $time_limit);
    $stmt->execute();
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    $stmt->close();
    
    return $data['attempts'] >= 5; // Max 5 attempts per minute
}

function recordLoginAttempt($conn, $username, $ip_address, $success) {
    $stmt = $conn->prepare("INSERT INTO login_attempts (username, ip_address, success) VALUES (?, ?, ?)");
    $stmt->bind_param("ssi", $username, $ip_address, $success);
    $stmt->execute();
    $stmt->close();
}

// Clean old login attempts
function cleanLoginAttempts($conn) {
    $time_limit = time() - 3600; // 1 hour
    $conn->query("DELETE FROM login_attempts WHERE attempt_time < $time_limit");
}

function cleanupExpiredTokens($conn) {
    $conn->query("DELETE FROM password_resets WHERE expires_at < NOW() OR used = TRUE");
}

// cleanup di setiap request reset password
cleanupExpiredTokens($conn);
?>