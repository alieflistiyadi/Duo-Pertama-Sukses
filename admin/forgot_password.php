<?php
session_start();
include('../includes/config.php');
include('../includes/auth.php');

if (isset($_SESSION['user_id'])) {
    header('Location: admin_dashboard.php');
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = trim($_POST['email']);
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!validateCSRFToken($csrf_token)) {
        $error = 'Token keamanan tidak valid. Silakan refresh halaman.';
    } elseif (empty($email)) {
        $error = 'Email harus diisi!';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format email tidak valid!';
    } else {
        // Cek apakah email terdaftar
        $stmt = $conn->prepare("SELECT id, username, full_name FROM users WHERE email = ? AND is_active = TRUE");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            
            // Generate token reset password
            $token = bin2hex(random_bytes(50));
            $expires = date('Y-m-d H:i:s', strtotime('+1 hour')); // Token berlaku 1 jam
            
            // Simpan token ke database
            $stmt = $conn->prepare("INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)");
            $stmt->bind_param("sss", $email, $token, $expires);
            
            if ($stmt->execute()) {
                // Kirim email reset password
                $reset_link = "http://" . $_SERVER['HTTP_HOST'] . dirname($_SERVER['PHP_SELF']) . "/reset_password.php?token=" . $token;
                
                // Untuk testing, tampilkan link di browser
                $success = "Link reset password telah dikirim ke email Anda.<br><br>
                          <strong>Testing Link:</strong> <a href='$reset_link' class='alert-link'>$reset_link</a><br>
                          <small>Note: Dalam produksi, link akan dikirim via email.</small>";
                
                // Log aktivitas
                error_log("Password reset requested for: " . $email . " - Token: " . $token);
            } else {
                $error = 'Terjadi kesalahan sistem. Silakan coba lagi.';
            }
            $stmt->close();
        } else {
            $error = 'Email tidak ditemukan atau akun tidak aktif!';
        }
    }
}

$csrf_token = generateCSRFToken();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lupa Password - DPS Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body class="auth-body">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-6 col-lg-5">
                <div class="auth-container">
                    <div class="auth-header">
                        <h2><i class="bi bi-key"></i> Reset Password</h2>
                        <p class="mb-0">Sistem Manajemen Duo Pertama Sukses</p>
                    </div>

                    <div class="auth-body-content">
                        <?php if ($error): ?>
                            <div class="alert alert-danger alert-dismissible fade show">
                                <i class="bi bi-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>

                        <?php if ($success): ?>
                            <div class="alert alert-success alert-dismissible fade show">
                                <i class="bi bi-check-circle"></i> <?= $success ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>

                        <form method="POST" id="resetForm">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

                            <div class="mb-4">
                                <label for="email" class="form-label">Email Terdaftar</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-envelope"></i></span>
                                    <input type="email" class="form-control" id="email" name="email" 
                                           value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" 
                                           required autofocus placeholder="Masukkan email Anda">
                                </div>
                                <div class="form-text">
                                    Masukkan email yang terdaftar. Link reset password akan dikirim ke email ini.
                                </div>
                            </div>

                            <button type="submit" class="btn btn-auth w-100 mb-3">
                                <i class="bi bi-send"></i> Kirim Link Reset Password
                            </button>

                            <div class="text-center">
                                <a href="login.php" class="text-decoration-none">
                                    <i class="bi bi-arrow-left"></i> Kembali ke Login
                                </a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>