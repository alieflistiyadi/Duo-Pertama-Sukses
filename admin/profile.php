<?php
session_start();
include('../includes/config.php');
include('../includes/auth.php');
include('../includes/navigation.php');

checkAuth();
checkLevel(['super_admin', 'admin', 'staff']);
renderNavigation('profile');

$error = '';
$success = '';
$user_id = $_SESSION['user_id'];

// Ambil data user yang sedang login
$stmt = $conn->prepare("SELECT id, username, full_name, email, level, created_at FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

if (!$user) {
    die("User tidak ditemukan!");
}


if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['change_password'])) {
// Handle change password
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!validateCSRFToken($csrf_token)) {
        $error = 'Token keamanan tidak valid. Silakan refresh halaman.';
    } else {
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];

        // Validasi input
        if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
            $error = 'Semua field password harus diisi!';
        } elseif (strlen($new_password) < 6) {
            $error = 'Password baru minimal 6 karakter!';
        } elseif ($new_password !== $confirm_password) {
            $error = 'Konfirmasi password tidak sesuai!';
        } else {
            // Verifikasi password saat ini
            $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $user_data = $result->fetch_assoc();
            $stmt->close();

            if (password_verify($current_password, $user_data['password'])) {
                // Hash password baru
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                
                // Update password
                $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                $stmt->bind_param("si", $hashed_password, $user_id);
                
                if ($stmt->execute()) {
                    $success = 'Password berhasil diubah!';
                    // Clear password fields
                    $_POST = [];
                } else {
                    $error = 'Terjadi kesalahan saat mengubah password. Silakan coba lagi.';
                }
                $stmt->close();
            } else {
                $error = 'Password saat ini salah!';
            }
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
    <title>Profile - DPS Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>
    <div class="admin-container">
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-4 flex-mobile-column page-header">
            <h2 class="page-title mb-3 mb-md-0">
                <i class="bi bi-person-circle"></i> Profile
            </h2>
            <div class="header-actions">
                <a href="admin_dashboard.php" class="btn btn-secondary">
                    <i class="bi bi-arrow-left me-2"></i> Kembali ke Dashboard
                </a>
            </div>
        </div>

        <div class="row">
            <!-- Informasi Profil -->
            <div class="col-lg-6 mb-4">
                <div class="card profile-card h-100">
                    <div class="profile-header">
                        <div class="profile-avatar">
                            <i class="bi bi-person-fill"></i>
                        </div>
                        <h3><?= htmlspecialchars($user['full_name']) ?></h3>
                        <p class="mb-0"><?= htmlspecialchars($user['username']) ?></p>
                    </div>
                    <div class="card-body">
                        <h5 class="card-title mb-4">
                            <i class="bi bi-info-circle me-2"></i>Informasi Profil
                        </h5>
                        
                        <div class="info-item">
                            <strong><i class="bi bi-person me-2"></i>Username</strong>
                            <div class="text-muted"><?= htmlspecialchars($user['username']) ?></div>
                        </div>
                        
                        <div class="info-item">
                            <strong><i class="bi bi-card-text me-2"></i>Nama Lengkap</strong>
                            <div class="text-muted"><?= htmlspecialchars($user['full_name']) ?></div>
                        </div>
                        
                        <div class="info-item">
                            <strong><i class="bi bi-envelope me-2"></i>Email</strong>
                            <div class="text-muted"><?= htmlspecialchars($user['email']) ?></div>
                        </div>
                        
                        <div class="info-item">
                            <strong><i class="bi bi-shield me-2"></i>Level Akses</strong>
                            <div>
                                <span class="badge bg-<?= 
                                    $user['level'] === 'super_admin' ? 'danger' : 
                                    ($user['level'] === 'admin' ? 'primary' : 'secondary')
                                ?>">
                                    <?= strtoupper($user['level']) ?>
                                </span>
                            </div>
                        </div>
                        
                        <div class="info-item">
                            <strong><i class="bi bi-calendar me-2"></i>Bergabung Sejak</strong>
                            <div class="text-muted"><?= date('d M Y', strtotime($user['created_at'])) ?></div>
                        </div>
                        
                        <div class="info-item">
                            <strong><i class="bi bi-clock me-2"></i>Terakhir Login</strong>
                            <div class="text-muted"><?= date('d M Y H:i', $_SESSION['login_time']) ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Ubah Password -->
            <div class="col-lg-6 mb-4">
                <div class="card profile-card h-100">
                    <div class="card-header bg-warning text-dark">
                        <h5 class="card-title mb-0">
                            <i class="bi bi-key me-2"></i>Ubah Password
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php if ($error): ?>
                            <div class="alert alert-danger alert-dismissible fade show">
                                <i class="bi bi-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>

                        <?php if ($success): ?>
                            <div class="alert alert-success alert-dismissible fade show">
                                <i class="bi bi-check-circle"></i> <?= htmlspecialchars($success) ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>

                        <form method="POST" id="passwordForm">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                            
                            <div class="mb-3">
                                <label for="current_password" class="form-label">Password Saat Ini</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-lock"></i></span>
                                    <input type="password" class="form-control" id="current_password" 
                                           name="current_password" required>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="new_password" class="form-label">Password Baru</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-key"></i></span>
                                    <input type="password" class="form-control" id="new_password" 
                                           name="new_password" required minlength="6" 
                                           placeholder="Minimal 6 karakter">
                                </div>
                                <div class="password-strength" id="passwordStrength"></div>
                                <div class="form-text">
                                    Password harus minimal 6 karakter
                                </div>
                            </div>

                            <div class="mb-4">
                                <label for="confirm_password" class="form-label">Konfirmasi Password Baru</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="bi bi-key-fill"></i></span>
                                    <input type="password" class="form-control" id="confirm_password" 
                                           name="confirm_password" required 
                                           placeholder="Ulangi password baru">
                                </div>
                                <small class="form-text" id="passwordMatch"></small>
                            </div>

                            <button type="submit" name="change_password" class="btn btn-warning w-100">
                                <i class="bi bi-check-circle me-2"></i> Ubah Password
                            </button>
                        </form>

                        <div class="alert alert-info mt-4">
                            <h6><i class="bi bi-lightbulb me-2"></i>Tips Keamanan</h6>
                            <small class="mb-0">
                                • Gunakan password yang kuat dan unik<br>
                                • Jangan gunakan password yang sama dengan akun lain<br>
                                • Ganti password secara berkala<br>
                                • Jangan bagikan password kepada siapapun
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Informasi Session -->
        <!-- <div class="card profile-card">
            <div class="card-header bg-info text-white">
                <h5 class="card-title mb-0">
                    <i class="bi bi-laptop me-2"></i>Informasi Session
                </h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6">
                        <div class="info-item">
                            <strong><i class="bi bi-person-badge me-2"></i>Session ID</strong>
                            <div class="text-muted"><small><?= htmlspecialchars($_SESSION['session_id']) ?></small></div>
                        </div>
                        <div class="info-item">
                            <strong><i class="bi bi-globe me-2"></i>IP Address</strong>
                            <div class="text-muted"><?= htmlspecialchars($_SESSION['ip_address']) ?></div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="info-item">
                            <strong><i class="bi bi-browser me-2"></i>User Agent</strong>
                            <div class="text-muted"><small><?= htmlspecialchars($_SESSION['user_agent']) ?></small></div>
                        </div>
                        <div class="info-item">
                            <strong><i class="bi bi-clock-history me-2"></i>Login Time</strong>
                            <div class="text-muted"><?= date('d M Y H:i:s', $_SESSION['login_time']) ?></div>
                        </div>
                    </div>
                </div> -->
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Password strength indicator
        document.getElementById('new_password').addEventListener('input', function() {
            const password = this.value;
            const strengthBar = document.getElementById('passwordStrength');
            let strength = 0;
            
            if (password.length >= 6) strength++;
            if (password.length >= 8) strength++;
            if (/[A-Z]/.test(password)) strength++;
            if (/[0-9]/.test(password)) strength++;
            if (/[^A-Za-z0-9]/.test(password)) strength++;
            
            strengthBar.className = 'password-strength ';
            if (strength === 0) {
                strengthBar.className += 'strength-weak';
            } else if (strength <= 2) {
                strengthBar.className += 'strength-medium';
            } else if (strength <= 4) {
                strengthBar.className += 'strength-strong';
            } else {
                strengthBar.className += 'strength-very-strong';
            }
        });
        
        // Password confirmation check
        document.getElementById('confirm_password').addEventListener('input', function() {
            const password = document.getElementById('new_password').value;
            const confirm = this.value;
            const matchText = document.getElementById('passwordMatch');
            
            if (confirm === '') {
                matchText.textContent = '';
            } else if (password === confirm) {
                matchText.textContent = '✓ Password cocok';
                matchText.style.color = 'green';
            } else {
                matchText.textContent = '✗ Password tidak cocok';
                matchText.style.color = 'red';
            }
        });

        // Form validation
        document.getElementById('passwordForm').addEventListener('submit', function(e) {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = document.getElementById('confirm_password').value;
            
            if (newPassword.length < 6) {
                e.preventDefault();
                alert('Password baru harus minimal 6 karakter!');
                return;
            }
            
            if (newPassword !== confirmPassword) {
                e.preventDefault();
                alert('Konfirmasi password tidak sesuai!');
                return;
            }
        });
    </script>
</body>
</html>
