<?php
session_start();
include('../includes/config.php');
include('../includes/auth.php');
include('../includes/navigation.php');

checkAuth();
checkLevel(['super_admin', 'admin', 'staff']);
renderNavigation('admin_dashboard');

// CSRF Protection for any POST actions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? '';
    if (!validateCSRFToken($csrf_token)) {
        die('Token keamanan tidak valid.');
    }
}

$csrf_token = generateCSRFToken();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - DPS Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>

    <div class="admin-container">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="page-title">
                <i class="bi bi-speedometer2"></i> Dashboard
            </h2>
            <div class="text-muted">
                Welcome, <strong><?= htmlspecialchars(getUserName()) ?></strong> 
                <br>
                (<?= strtoupper(getUserLevel()) ?>)
                <br>
                <small>Login: <?= date('d M Y H:i', $_SESSION['login_time']) ?></small>
            </div>
        </div>
         
        <!-- Statistics Cards -->
        <div class="stats-grid">
            <?php
            // Secure database queries dengan prepared statements
            $stats = [];
            
            // Total Products
            $stmt = $conn->prepare("SELECT COUNT(*) as total FROM products");
            $stmt->execute();
            $result = $stmt->get_result();
            $stats['products'] = $result->fetch_assoc()['total'];
            $stmt->close();
            
            // Total Orders
            $stmt = $conn->prepare("SELECT COUNT(*) as total FROM frontend_orders");
            $stmt->execute();
            $result = $stmt->get_result();
            $stats['orders'] = $result->fetch_assoc()['total'];
            $stmt->close();
            
            // Total Purchase Orders
            $stmt = $conn->prepare("SELECT COUNT(*) as total FROM purchase_orders");
            $stmt->execute();
            $result = $stmt->get_result();
            $stats['po'] = $result->fetch_assoc()['total'];
            $stmt->close();
            
            // Active Users
            $stmt = $conn->prepare("SELECT COUNT(*) as total FROM users WHERE is_active = TRUE");
            $stmt->execute();
            $result = $stmt->get_result();
            $stats['users'] = $result->fetch_assoc()['total'];
            $stmt->close();
            ?>
            
            <div class="card stat-card h-100">
                <div class="card-body text-center">
                    <div class="stat-icon">
                        <i class="bi bi-box"></i>
                    </div>
                    <h3><?= htmlspecialchars($stats['products']) ?></h3>
                    <p>Total Produk</p>
                </div>
            </div>
            
            <div class="card stat-card h-100">
                <div class="card-body text-center">
                    <div class="stat-icon">
                        <i class="bi bi-cart-check"></i>
                    </div>
                    <h3><?= htmlspecialchars($stats['orders']) ?></h3>
                    <p>Total Orders</p>
                </div>
            </div>
            
            <div class="card stat-card h-100">
                <div class="card-body text-center">
                    <div class="stat-icon">
                        <i class="bi bi-cart-plus"></i>
                    </div>
                    <h3><?= htmlspecialchars($stats['po']) ?></h3>
                    <p>Purchase Orders</p>
                </div>
            </div>
            
            <div class="card stat-card h-100">
                <div class="card-body text-center">
                    <div class="stat-icon">
                        <i class="bi bi-people"></i>
                    </div>
                    <h3><?= htmlspecialchars($stats['users']) ?></h3>
                    <p>Active Users</p>
                </div>
            </div>
        </div>

        
        <!-- Recent Activity -->
        <div class="card mt-4">
            <div class="card-header">
                <h5 class="card-title mb-0">
                    <i class="bi bi-clock-history me-2"></i> Recent Activity
                </h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Aktivitas</th>
                                <th>Detail</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            // Secure query dengan prepared statement
                            $stmt = $conn->prepare("SELECT * FROM frontend_orders ORDER BY created_at DESC LIMIT 5");
                            $stmt->execute();
                            $recent_orders = $stmt->get_result();
                            
                            while ($order = $recent_orders->fetch_assoc()):
                            ?>
                            <tr>
                                <td><?= htmlspecialchars(date('d M Y H:i', strtotime($order['created_at']))) ?></td>
                                <td>Order Baru</td>
                                <td>
                                    <?= htmlspecialchars($order['customer_name']) ?> - 
                                    <?= htmlspecialchars($order['product_name']) ?> 
                                    (<?= htmlspecialchars($order['quantity']) ?> kg)
                                </td>
                            </tr>
                            <?php endwhile; 
                            $stmt->close();
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>