<?php
function renderNavigation($active_page = '') {
    $user_level = $_SESSION['level'] ?? 'guest';
    ?>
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
                    <a class="nav-link <?= $active_page == 'admin_dashboard' ? 'active' : '' ?>" href="admin_dashboard.php">
                        <i class="bi bi-speedometer2"></i> Dashboard
                    </a>
                    
                    <?php if (in_array($user_level, ['super_admin'])): ?>
                        <a class="nav-link <?= $active_page == 'profit_dashboard' ? 'active' : '' ?>" href="profit_dashboard.php">
                            <i class="bi bi-graph-up"></i> Profit Dashboard
                        </a>
                    <?php endif; ?>
                    
                    <?php if (in_array($user_level, ['super_admin','staff'])): ?>
                    <a class="nav-link <?= $active_page == 'stock' ? 'active' : '' ?>" href="stock.php">
                        <i class="bi bi-box-seam"></i> Stok
                    </a>
                    <?php endif;?>

                    <?php if (in_array($user_level, ['super_admin', 'admin', 'staff'])): ?>
                        <a class="nav-link <?= $active_page == 'purchase_order' ? 'active' : '' ?>" href="purchase_order.php">
                            <i class="bi bi-cart-plus"></i> Purchase Order
                        </a>
                        <a class="nav-link <?= $active_page == 'add_po' ? 'active' : '' ?>" href="add_purchase_order.php">
                            <i class="bi bi-plus-circle"></i> Tambah PO
                        </a>
                    <?php endif; ?>

                    <?php if (in_array($user_level, ['super_admin', 'admin', 'staff'])): ?>
                        <a class="nav-link <?= $active_page == 'admin_orders' ? 'active' : '' ?>" href="admin_orders.php">
                            <i class="bi bi-cart-check"></i> Orders Website
                        </a>
                    <?php endif; ?>

                    <?php if ($user_level === 'super_admin'): ?>
                        <a class="nav-link <?= $active_page == 'user_management' ? 'active' : '' ?>" href="user_management.php">
                            <i class="bi bi-people"></i> User Management
                        </a>
                    <?php endif; ?>
                </div>

                <div class="navbar-nav ms-auto">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                            <i class="bi bi-person-circle"></i> <?= htmlspecialchars($_SESSION['full_name'] ?? $_SESSION['username'] ?? 'User') ?>
                            <span class="badge bg-<?= 
                                $user_level === 'super_admin' ? 'danger' :
                                ($user_level === 'admin' ? 'primary' : 'secondary')
                            ?>">
                                <?= strtoupper($user_level) ?>
                            </span>
                        </a>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="profile.php"><i class="bi bi-person"></i> Profile</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form method="POST" action="logout.php" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCSRFToken()) ?>">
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
    <?php
}
?>