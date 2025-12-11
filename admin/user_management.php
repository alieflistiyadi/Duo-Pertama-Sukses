<?php
session_start();
include('../includes/config.php');
include('../includes/auth.php');
include('../includes/navigation.php');

checkAuth();
checkLevel(['super_admin']); // Hanya super_admin yang bisa akses


// Handle user activation/deactivation
if (isset($_GET['toggle_user'])) {
    $user_id = intval($_GET['toggle_user']);

    // CSRF Protection untuk GET actions
    $csrf_token = $_GET['csrf_token'] ?? '';
    if (!validateCSRFToken($csrf_token)) {
        $_SESSION['error'] = 'dak valid.';
        header('Location: user_management.php');
        exit;
    }

    // Get current status dengan prepared statement
    $stmt = $conn->prepare("SELECT is_active FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $current_status = $result->fetch_assoc()['is_active'];
        $new_status = $current_status ? 0 : 1;

        // Update status dengan prepared statement
        $stmt = $conn->prepare("UPDATE users SET is_active = ? WHERE id = ?");
        $stmt->bind_param("ii", $new_status, $user_id);

        if ($stmt->execute()) {
            $_SESSION['message'] = 'Status user berhasil diubah!';
        } else {
            $_SESSION['error'] = 'Gagal mengubah status user!';
        }
        $stmt->close();
    } else {
        $_SESSION['error'] = 'User tidak ditemukan!';
    }

    header('Location: user_management.php');
    exit;
}

// Handle level change
if (isset($_POST['update_level'])) {
    $csrf_token = $_POST['csrf_token'] ?? '';
    if (!validateCSRFToken($csrf_token)) {
        $_SESSION['error'] = 'dak valid.';
        header('Location: user_management.php');
        exit;
    }

    $user_id = intval($_POST['user_id']);
    $new_level = $_POST['level'];

    // Normalisasi level
    $normalized_level = normalizeUserLevel($new_level);

    // Update level dengan prepared statement
    $stmt = $conn->prepare("UPDATE users SET level = ? WHERE id = ?");
    $stmt->bind_param("si", $normalized_level, $user_id);

    if ($stmt->execute()) {
        $_SESSION['message'] = 'Level user berhasil diubah!';
    } else {
        $_SESSION['error'] = 'Gagal mengubah level user!';
    }
    $stmt->close();

    header('Location: user_management.php');
    exit;
}


function getUsers($conn)
{
    $stmt = $conn->prepare("SELECT id, username, full_name, email, level, is_active, created_at FROM users ORDER BY created_at DESC");
    $stmt->execute();
    $result = $stmt->get_result();

    $users = [];
    while ($row = $result->fetch_assoc()) {
        $users[] = $row;
    }
    $stmt->close();

    return $users;
}

$users = getUsers($conn);
$csrf_token = generateCSRFToken();

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management - DPS Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>

<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
        <div class="container-fluid">
            <a class="navbar-brand" href="admin_dashboard.php">
                <i class="bi bi-house-gear"></i> Admin DPS
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <div class="navbar-nav me-auto">
                    <a class="nav-link" href="admin_dashboard.php"><i class="bi bi-speedometer2"></i> Dashboard</a>
                    <a class="nav-link" href="stock.php"><i class="bi bi-box-seam"></i> Stok</a>

                    <?php if (in_array(getUserLevel(), ['admin', 'super_admin'])): ?>
                        <a class="nav-link" href="profit_dashboard.php"><i class="bi bi-cart-plus"></i> Profit Dashboard</a>
                        <a class="nav-link" href="purchase_order.php"><i class="bi bi-cart-plus"></i> Purchase Order</a>
                        <a class="nav-link" href="add_purchase_order.php"><i class="bi bi-plus-circle"></i> Tambah PO</a>
                        <a class="nav-link" href="admin_orders.php"><i class="bi bi-cart-check"></i> Orders Website</a>
                    <?php endif; ?>

                    <?php if (getUserLevel() === 'super_admin'): ?>
                        <a class="nav-link active" href="user_management.php"><i class="bi bi-people"></i> User
                            Management</a>
                    <?php endif; ?>
                </div>

                

                <div class="navbar-nav ms-auto">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                            <i class="bi bi-person-circle"></i> <?= htmlspecialchars(getUserName()) ?>
                            <span class="badge bg-<?=
                                getUserLevel() === 'super_admin' ? 'danger' :
                                (getUserLevel() === 'admin' ? 'primary' : 'secondary')
                                ?>">
                                <?= strtoupper(getUserLevel()) ?>
                            </span>
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="profile.php"><i class="bi bi-person"></i> Profile</a>
                            </li>
                            <li>
                                <hr class="dropdown-divider">
                            </li>
                            <li>
                                <form method="POST" action="logout.php" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                    <button type="submit" class="dropdown-item">
                                        <i class="bi bi-box-arrow-right"></i> Logout
                                    </button>
                                </form>
                            </li>
                        </ul>
                    </li>
                </div>
            </div>
        </div>
    </nav>

    <div class="admin-container">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="page-title">
                <i class="bi bi-people"></i> User Management
            </h2>
        </div>

        <?php if (isset($_SESSION['message'])): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <?= htmlspecialchars($_SESSION['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php unset($_SESSION['message']); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <?= htmlspecialchars($_SESSION['error']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>

        <div class="card">
            <div class="card-header">
                <h5 class="card-title mb-0">
                    <i class="bi bi-list-ul me-2"></i> Daftar User
                </h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Username</th>
                                <th>Nama Lengkap</th>
                                <th>Email</th>
                                <th>Level</th>
                                <th>Status</th>
                                <th>Tanggal Daftar</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $user):
                                $userLevel = normalizeUserLevel($user['level']);
                                ?>
                                <tr>
                                    <td><?= htmlspecialchars($user['id']) ?></td>
                                    <td><?= htmlspecialchars($user['username']) ?></td>
                                    <td><?= htmlspecialchars($user['full_name']) ?></td>
                                    <td><?= htmlspecialchars($user['email']) ?></td>
                                    <td>
                                        <form method="POST" class="d-inline">
                                            <input type="hidden" name="csrf_token"
                                                value="<?= htmlspecialchars($csrf_token) ?>">
                                            <input type="hidden" name="user_id"
                                                value="<?= htmlspecialchars($user['id']) ?>">
                                            <select name="level" class="form-select form-select-sm"
                                                onchange="this.form.submit()">
                                                <option value="staff" <?= $userLevel == 'staff' ? 'selected' : '' ?>>Staff
                                                </option>
                                                <option value="admin" <?= $userLevel == 'admin' ? 'selected' : '' ?>>Admin
                                                </option>
                                                <option value="super_admin" <?= $userLevel == 'super_admin' ? 'selected' : '' ?>>Super Admin</option>
                                            </select>
                                            <input type="hidden" name="update_level" value="1">
                                        </form>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?= $user['is_active'] ? 'success' : 'danger' ?>">
                                            <?= $user['is_active'] ? 'Aktif' : 'Nonaktif' ?>
                                        </span>
                                    </td>
                                    <td><?= htmlspecialchars(date('d M Y', strtotime($user['created_at']))) ?></td>
                                    <td>
                                        <a href="?toggle_user=<?= htmlspecialchars($user['id']) ?>&csrf_token=<?= urlencode($csrf_token) ?>"
                                            class="btn btn-<?= $user['is_active'] ? 'warning' : 'success' ?> btn-sm"
                                            onclick="return confirm('Yakin ingin <?= $user['is_active'] ? 'menonaktifkan' : 'mengaktifkan' ?> user <?= htmlspecialchars($user['username']) ?>?')">
                                            <?= $user['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card mt-4">
            <div class="card-header bg-info text-white">
                <h5 class="card-title mb-0">
                    <i class="bi bi-shield-check"></i> Security Information
                </h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6">
                        <h6>User Statistics:</h6>
                        <ul class="list-unstyled">
                            <li>Total Users: <strong><?= count($users) ?></strong></li>
                            <li>Active Users:
                                <strong><?= count(array_filter($users, fn($u) => $u['is_active'])) ?></strong></li>
                            <li>Super Admins:
                                <strong><?= count(array_filter($users, fn($u) => normalizeUserLevel($u['level']) === 'super_admin')) ?></strong>
                            </li>
                            <li>Admins:
                                <strong><?= count(array_filter($users, fn($u) => normalizeUserLevel($u['level']) === 'admin')) ?></strong>
                            </li>
                            <li>Staff:
                                <strong><?= count(array_filter($users, fn($u) => normalizeUserLevel($u['level']) === 'staff')) ?></strong>
                            </li>
                        </ul>
                    </div>
                    <!-- <div class="col-md-6">
                        <h6>Security Features:</h6>
                        <ul class="list-unstyled">
                            <li><i class="bi bi-check-circle text-success"></i> CSRF Protection</li>
                            <li><i class="bi bi-check-circle text-success"></i> SQL Injection Prevention</li>
                            <li><i class="bi bi-check-circle text-success"></i> Session Validation</li>
                            <li><i class="bi bi-check-circle text-success"></i> Input Sanitization</li>
                            <li><i class="bi bi-check-circle text-success"></i> XSS Prevention</li>
                        </ul>
                    </div> -->
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>