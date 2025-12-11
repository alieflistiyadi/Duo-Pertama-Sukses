<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

include('../includes/config.php');
include('../includes/auth.php');

if (isset($_SESSION['user_id'])) {
    header('Location: admin_dashboard.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $csrf_token = $_POST['csrf_token'] ?? '';

    // CSRF token validation
    if (!validateCSRFToken($csrf_token)) {
        $error = 'Token keamanan tidak valid. Silakan refresh halaman.';
    }
    // Check brute force protection
        // elseif (checkLoginAttempts($conn, $username, $_SERVER['REMOTE_ADDR'])) {
    //     $error = 'Terlalu banyak percobaan login. Tunggu 1 menit.';
    // }    
    elseif (!empty($username) && !empty($password)) {
        recordLoginAttempt($conn, $username, $_SERVER['REMOTE_ADDR'], 0);

        $stmt = $conn->prepare("SELECT * FROM users WHERE username = ? AND is_active = TRUE");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();

            if (password_verify($password, $user['password'])) {
                session_regenerate_id(true);

                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['level'] = $user['level'];
                $_SESSION['login_time'] = time();
                $_SESSION['session_id'] = session_id();
                $_SESSION['ip_address'] = $_SERVER['REMOTE_ADDR'];
                $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'];

                recordLoginAttempt($conn, $username, $_SERVER['REMOTE_ADDR'], 1);

                header('Location: admin_dashboard.php');
                exit;
            } else {
                $error = 'Username atau password salah!';
            }
        } else {
            $error = 'Username atau password salah!';
        }
        $stmt->close();
    } else {
        $error = 'Username dan password harus diisi!';
    }
}

$csrf_token = generateCSRFToken();
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - DPS Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>

<body class="auth-body">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-6 col-lg-4">
                <div class="auth-container">
                    <div class="auth-header">
                        <h2><i class="bi bi-shield-lock"></i> DPS Admin</h2>
                        <p class="mb-0">Sistem Manajemen Duo Pertama Sukses</p>
                    </div>

                    <div class="auth-body-content">
                        <?php if ($error): ?>
                            <div class="alert alert-danger alert-dismissible fade show">
                                <i class="bi bi-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>

                        <?php if (isset($_GET['error']) && $_GET['error'] == 'session_expired'): ?>
                            <div class="alert alert-warning">
                                <i class="bi bi-clock"></i> Sesi telah berakhir. Silakan login kembali.
                            </div>
                        <?php endif; ?>

                        <form method="POST" id="loginForm">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

                            <div class="mb-3">
                                <label for="username" class="form-label">Username</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-person"></i></span>
                                    <input type="text" class="form-control" id="username" name="username"
                                        value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" required autofocus
                                        autocomplete="username">
                                </div>
                            </div>

                            <div class="mb-4">
                                <label for="password" class="form-label">Password</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-key"></i></span>
                                    <input type="password" class="form-control" id="password" name="password" required
                                        autocomplete="current-password">
                                </div>
                            </div>

                            <button type="submit" class="btn btn-auth w-100 mb-3">
                                <i class="bi bi-box-arrow-in-right"></i> Login
                            </button>

                            <div class="text-center">
                                <a href="forgot_password.php" class="text-decoration-none">Lupa password?</a> | 
                                <a href="registrasi.php" class="text-decoration-none">Belum punya akun? Daftar di sini</a>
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