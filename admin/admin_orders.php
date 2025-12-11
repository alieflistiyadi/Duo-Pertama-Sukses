    <?php
    session_start();
    include('../includes/config.php');
    include('../includes/auth.php');
    include('../includes/navigation.php');

    checkAuth();
    checkLevel(['super_admin', 'admin', 'staff']);
    renderNavigation('admin_orders');

    
    if (isset($_GET['repair_order']) && $_SESSION['level'] == 'super_admin') {
        $order_id = (int) $_GET['repair_order'];
        
        $order = $conn->query("SELECT * FROM frontend_orders WHERE order_id = $order_id")->fetch_assoc();
        
        if ($order) {
            $subtotal = $order['quantity'] * $order['unit_price'];
            $ppn_amount = $order['ppn_amount'] ?? 0;
            $markup_amount = $order['markup_amount'] ?? 0;
            $correct_total = $subtotal + $ppn_amount + $markup_amount;
            
            // Update dengan total yang benar
            $conn->query("UPDATE frontend_orders SET total_amount = $correct_total WHERE order_id = $order_id");
            
            header('Location: admin_orders.php?message=Order+#' . $order_id . '+telah+diperbaiki.+Total:+' . number_format($correct_total, 0, ',', '.'));
            exit;
        }
    }

        if (isset($_POST['edit_order'])) {
        if (!canEditAdminOrder($_SESSION['level'])) {
            header('Location: admin_orders.php?messageerror=Akses+ditolak:+Tidak+bisa+edit+order');
            exit;
        }

        $order_id = (int) $_POST['order_id'];
        $new_quantity = (float) $_POST['quantity'];

        // Data Order Lama
        $old_order = $conn->query("
            SELECT * FROM frontend_orders 
            WHERE order_id = $order_id
        ")->fetch_assoc();

        if ($old_order && $old_order['status'] == 'confirmed') {
            $old_quantity = $old_order['quantity'];
            $product_id = $old_order['product_id'];

            // Stok sebelum edit
            $current_stock = $conn->query("
                SELECT stock FROM products WHERE product_id = $product_id
            ")->fetch_assoc()['stock'];

            $quantity_diff = $new_quantity - $old_quantity;
            $new_stock = $current_stock - $quantity_diff;

            // Stok tidak boleh minus
            if ($new_stock < 0) {
                header('Location: admin_orders.php?messageerror=Stok+tidak+cukup.+Stok+tersedia:+' . $current_stock . '+kg');
                exit;
            }

            // Update stok produk
            $conn->query("
                UPDATE products 
                SET stock = $new_stock 
                WHERE product_id = $product_id
            ");

            // Hitung ulang total amount
            $subtotal = $new_quantity * $old_order['unit_price'];
            $ppn_amount = $old_order['ppn_amount'] ?? 0;
            $markup_amount = $old_order['markup_amount'] ?? 0;
            $total_amount = $subtotal + $ppn_amount + $markup_amount;

            // Update order
            $conn->query("
                UPDATE frontend_orders 
                SET quantity = $new_quantity,
                    total_amount = $total_amount,
                    stock_after_confirm = $new_stock
                WHERE order_id = $order_id
            ");

            // Log perubahan stok
            $note = "Edit order quantity: $old_quantity → $new_quantity kg, stok dari $current_stock menjadi $new_stock";
            $conn->query("
                INSERT INTO stock_log (product_id, change_type, quantity, reference_table, reference_id, note)
                VALUES (
                    $product_id,
                    'ADJUST',
                    $quantity_diff,
                    'frontend_orders',
                    $order_id,
                    '$note'
                )
            ");

            header('Location: admin_orders.php?message=Quantity+order+berhasil+diupdate+dan+stok+diperbarui');
            exit;
        } else {
            header('Location: admin_orders.php?messageerror=Order+tidak+dapat+diupdate');
            exit;
        }
    }

    
    // UPDATE ORDER STATUS - Semua level bisa
    
    if (isset($_GET['update_status'])) {
        $order_id = (int) $_GET['order_id'];
        $new_status = $conn->real_escape_string($_GET['new_status']);

        // Validasi status 
        $allowed_status = ['confirmed', 'shipped', 'delivered'];
        if (!in_array($new_status, $allowed_status)) {
            header('Location: admin_orders.php?messageerror=Status+tidak+valid');
            exit;
        }

        // Update status order
        $result = $conn->query("
            UPDATE frontend_orders 
            SET status = '$new_status' 
            WHERE order_id = $order_id
        ");

        if ($result) {
            header('Location: admin_orders.php?message=Status+order+berhasil+diupdate+ke+' . $new_status);
        } else {
            header('Location: admin_orders.php?messageerror=Gagal+update+status: ' . $conn->error);
        }
        exit;
    }

    
    // EDIT CUSTOMER DATA - Hanya staff dan super_admin
    
    if (isset($_POST['edit_customer'])) {
        if (!canEditAdminOrder($_SESSION['level'])) {
            header('Location: admin_orders.php?messageerror=Akses+ditolak:+Tidak+bisa+edit+customer');
            exit;
        }

        $order_id = (int) $_POST['order_id'];
        $customer_name = $conn->real_escape_string(trim($_POST['customer_name']));
        $customer_email = $conn->real_escape_string(trim($_POST['customer_email']));
        $customer_phone = $conn->real_escape_string(trim($_POST['customer_phone']));
        $customer_address = $conn->real_escape_string(trim($_POST['customer_address']));

        // Validasi input
        if (empty($customer_name) || empty($customer_phone)) {
            header('Location: admin_orders.php?messageerror=Nama+dan+nomor+telepon+harus+diisi');
            exit;
        }

        // Update data customer
        $result = $conn->query("
            UPDATE frontend_orders 
            SET customer_name = '$customer_name',
                customer_email = '$customer_email',
                customer_phone = '$customer_phone',
                customer_address = '$customer_address'
            WHERE order_id = $order_id
        ");

        if ($result) {
            header('Location: admin_orders.php?message=Data+customer+berhasil+diupdate');
        } else {
            header('Location: admin_orders.php?messageerror=Gagal+update+data+customer: ' . $conn->error);
        }
        exit;
    }

    
    // CONFIRM ORDER - Admin, staff, super_admin bisa
    
    if (isset($_GET['confirm_order'])) {
        $order_id = (int) $_GET['confirm_order'];

        // detail order
        $order = $conn->query("SELECT * FROM frontend_orders WHERE order_id = $order_id")->fetch_assoc();

        if ($order && $order['status'] == 'pending') {
            // VALIDASI STOK SEBELUM KONFIRMASI
            $current_stock = $conn->query("
                SELECT stock, name FROM products WHERE product_id = {$order['product_id']}
            ")->fetch_assoc();

            $available_stock = $current_stock['stock'];
            $product_name = $current_stock['name'];
            $order_quantity = $order['quantity'];

            if ($order_quantity > $available_stock) {
                header('Location: admin_orders.php?messageerror=Stok+tidak+mencukupi.+Stok+tersedia+' . $product_name . ':+' . $available_stock . '+kg.+Order+quantity:+' . $order_quantity . '+kg');
                exit;
            }

            // Hitung stok baru
            $new_stock = $available_stock - $order_quantity;
            if ($new_stock < 0)
                $new_stock = 0;

            // Update stok produk
            $conn->query("
                UPDATE products 
                SET stock = $new_stock 
                WHERE product_id = {$order['product_id']}
            ");

            // Update status order dan input stok sisa setelah konfirmasi
            $conn->query("
                UPDATE frontend_orders 
                SET status = 'confirmed', stock_after_confirm = $new_stock 
                WHERE order_id = $order_id
            ");

            // Log perubahan stok
            $conn->query("
                INSERT INTO stock_log (product_id, change_type, quantity, reference_table, reference_id, note)
                VALUES (
                    {$order['product_id']},
                    'OUT',
                    {$order['quantity']},
                    'frontend_orders',
                    $order_id,
                    'Order dikonfirmasi - stok dari $available_stock menjadi $new_stock'
                )
            ");

            header('Location: admin_orders.php?message=Order+confirmed+dan+stok+diperbarui');
            exit;
        } else {
            header('Location: admin_orders.php?messageerror=Order+tidak+dapat+dikonfirmasi');
            exit;
        }
    }

    // CANCEL ORDER - Admin, staff, super_admin bisa
    
    if (isset($_GET['cancel_order'])) {
        $order_id = (int) $_GET['cancel_order'];
        $order = $conn->query("SELECT * FROM frontend_orders WHERE order_id = $order_id")->fetch_assoc();

        if ($order && $order['status'] != 'cancelled') {
            $message = 'Order+dibatalkan';

            // HANYA kembalikan stok jika order sebelumnya 'confirmed'
            if ($order['status'] == 'confirmed') {
                // Ambil stok produk saat ini
                $current_stock = $conn->query("
                    SELECT stock FROM products WHERE product_id = {$order['product_id']}
                ")->fetch_assoc()['stock'];

                // Kembalikan stok yang sebelumnya dikurangi
                $new_stock = $current_stock + $order['quantity'];

                // Update stok produk
                $conn->query("
                    UPDATE products 
                    SET stock = $new_stock 
                    WHERE product_id = {$order['product_id']}
                ");

                // Log pengembalian stok
                $conn->query("
                    INSERT INTO stock_log (product_id, change_type, quantity, reference_table, reference_id, note)
                    VALUES (
                        {$order['product_id']},
                        'IN',
                        {$order['quantity']},
                        'frontend_orders',
                        $order_id,
                        'Order dibatalkan - stok dari $current_stock menjadi $new_stock'
                    )
                ");

                $message .= '+dan+stok+dikembalikan';
            } else {
                $message .= '+stok+tidak+berubah+karena+belum+dikonfirmasi';
            }

            // Update status order menjadi cancelled (tanpa mengubah stok untuk order yang belum confirmed)
            $conn->query("UPDATE frontend_orders SET status = 'cancelled' WHERE order_id = $order_id");

            header('Location: admin_orders.php?message=' . $message);
            exit;
        } else {
            header('Location: admin_orders.php?messageerror=Order+tidak+dapat+dibatalkan');
            exit;
        }
    }


    if (isset($_POST['update_ppn'])) {
        $order_id = (int) $_POST['order_id'];
        $ppn_type = $conn->real_escape_string($_POST['ppn_type']);

        // Ambil data order
        $order = $conn->query("SELECT * FROM frontend_orders WHERE order_id = $order_id")->fetch_assoc();

        if ($order) {
            $subtotal = $order['quantity'] * $order['unit_price'];
            $ppn_amount = 0;

            if ($ppn_type == 'ppn') {
                $ppn_amount = $subtotal * 0.11;
            }

            // Hitung ulang total dengan markup yang sudah ada 
            $markup_amount = $order['markup_amount'] ?? 0;
            $total_amount = $subtotal + $ppn_amount + $markup_amount;

            // Update order dengan PPN
            $conn->query("
                UPDATE frontend_orders 
                SET ppn_type = '$ppn_type', 
                    ppn_amount = $ppn_amount,
                    total_amount = $total_amount
                WHERE order_id = $order_id
            ");

            header('Location: admin_orders.php?message=PPN+berhasil+diupdate');
            exit;
        }
    }

        // UPDATE PAYMENT TERM - Semua level bisa
    
        if (isset($_POST['update_payment_terms'])) {
        $order_id = (int) $_POST['order_id'];
        $payment_terms = $conn->real_escape_string($_POST['payment_terms']);

        // Ambil data order
        $order = $conn->query("SELECT * FROM frontend_orders WHERE order_id = $order_id")->fetch_assoc();

        if ($order) {
            $subtotal = $order['quantity'] * $order['unit_price'];
            $ppn_amount = $order['ppn_amount'] ?? 0;

            // Hitung markup berdasarkan payment terms
            $markup_percentage = 0;
            switch ($payment_terms) {
                case 'cash_7':
                    $markup_percentage = 0.05;
                    break;
                case 'cash_15':
                    $markup_percentage = 0.10;
                    break;
                case 'cash_30':
                    $markup_percentage = 0.15;
                    break;
                case 'cash_45':
                    $markup_percentage = 0.25;
                    break;
                case 'cash_immediate':
                default:
                    $markup_percentage = 0;
            }

            $markup_amount = $subtotal * $markup_percentage;
            $total_amount = $subtotal + $ppn_amount + $markup_amount;

            // Update order dengan payment terms dan markup
            $conn->query("
                UPDATE frontend_orders 
                SET payment_terms = '$payment_terms',
                    markup_percentage = $markup_percentage,
                    markup_amount = $markup_amount,
                    total_amount = $total_amount
                WHERE order_id = $order_id
            ");

            header('Location: admin_orders.php?message=Payment+terms+berhasil+diupdate');
            exit;
        }
    }

    $status_filter = isset($_GET['status']) ? $conn->real_escape_string($_GET['status']) : 'pending';
    $allowed_statuses = ['pending', 'confirmed', 'shipped', 'delivered', 'cancelled', 'all'];
    if (!in_array($status_filter, $allowed_statuses)) {
        $status_filter = 'pending';
    }

    $orders_query = "
        SELECT fo.*, p.stock as current_stock, p.name as actual_product_name
        FROM frontend_orders fo
        LEFT JOIN products p ON fo.product_id = p.product_id
    ";

    if ($status_filter != 'all') {
        $orders_query .= " WHERE fo.status = '$status_filter'";
    }

    $orders_query .= " ORDER BY fo.created_at DESC";

    $orders = $conn->query($orders_query);

    $stats = $conn->query("
        SELECT 
            COUNT(*) as total_orders,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_orders,
            SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END) as confirmed_orders,
            SUM(CASE WHEN status = 'shipped' THEN 1 ELSE 0 END) as shipped_orders,
            SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) as delivered_orders,
            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_orders,
            SUM(CASE WHEN status = 'delivered' THEN total_amount ELSE 0 END) as total_sales
        FROM frontend_orders
    ")->fetch_assoc();
    ?>

    <!DOCTYPE html>
    <html lang="id">

    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Orders dari Website - Admin</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
        <link rel="stylesheet" href="../assets/css/admin.css">
            
    </head>

    <body>
        <div class="admin-container">
            <!-- Header-->
            <div class="d-flex justify-content-between align-items-center mb-4 flex-mobile-column page-header">
                <h2 class="page-title mb-3 mb-md-0">
                    <i class="bi bi-cart-check"></i> Orders dari Website
                </h2>
            </div>
            
            <?php if (in_array($_SESSION['level'], ['super_admin', 'staff'])): ?>
                <!-- Statistics Cards -->
                <div class="stats-grid mb-4">
                    <div class="card stat-card h-100">
                        <div class="card-body text-center">
                            <div class="stat-icon">
                                <i class="bi bi-cart"></i>
                            </div>
                            <h3><?= $stats['total_orders'] ?></h3>
                            <p>Total Orders</p>
                        </div>
                    </div>
                    <div class="card stat-card h-100">
                        <div class="card-body text-center">
                            <div class="stat-icon">
                                <i class="bi bi-clock"></i>
                            </div>
                            <h3><?= $stats['pending_orders'] ?></h3>
                            <p>Pending</p>
                        </div>
                    </div>
                    <div class="card stat-card h-100">
                        <div class="card-body text-center">
                            <div class="stat-icon">
                                <i class="bi bi-check-circle"></i>
                            </div>
                            <h3><?= $stats['confirmed_orders'] ?></h3>
                            <p>Confirmed</p>
                        </div>
                    </div>
                    <div class="card stat-card h-100">
                        <div class="card-body text-center">
                            <div class="stat-icon">
                                <i class="bi bi-currency-dollar"></i>
                            </div>
                            <h3>Rp <?= number_format($stats['total_sales'], 0, ',', '.') ?></h3>
                            <p>Total Sales (Delivered)</p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- Filter Status -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="card-title mb-0">
                        <i class="bi bi-filter me-2"></i>Filter Status Orders
                        <?php if ($status_filter != 'all'): ?>
                            <span class="badge bg-primary ms-2"><?= strtoupper($status_filter) ?></spa  n>
                        <?php else: ?>
                            <span class="badge bg-secondary ms-2">ALL ORDERS</span>
                        <?php endif; ?>
                    </h5>
                </div>
                <div class="card-body">
                    <div class="btn-group flex-wrap" role="group">
                        <a href="admin_orders.php?status=all"
                            class="btn btn-outline-secondary <?= $status_filter == 'all' ? 'status-filter-active' : '' ?>">
                            <i class="bi bi-list-ul"></i> Semua Orders (<?= $stats['total_orders'] ?>)
                        </a>
                        <a href="admin_orders.php?status=pending"
                            class="btn btn-outline-warning <?= $status_filter == 'pending' ? 'status-filter-active' : '' ?>">
                            <i class="bi bi-clock"></i> Pending (<?= $stats['pending_orders'] ?>)
                        </a>
                        <a href="admin_orders.php?status=confirmed"
                            class="btn btn-outline-info <?= $status_filter == 'confirmed' ? 'status-filter-active' : '' ?>">
                            <i class="bi bi-check-circle"></i> Confirmed (<?= $stats['confirmed_orders'] ?>)
                        </a>
                        <a href="admin_orders.php?status=shipped"
                            class="btn btn-outline-primary <?= $status_filter == 'shipped' ? 'status-filter-active' : '' ?>">
                            <i class="bi bi-truck"></i> Shipped (<?= $stats['shipped_orders'] ?>)
                        </a>
                        <a href="admin_orders.php?status=delivered"
                            class="btn btn-outline-success <?= $status_filter == 'delivered' ? 'status-filter-active' : '' ?>">
                            <i class="bi bi-check-all"></i> Delivered (<?= $stats['delivered_orders'] ?>)
                        </a>
                        <a href="admin_orders.php?status=cancelled"
                            class="btn btn-outline-danger <?= $status_filter == 'cancelled' ? 'status-filter-active' : '' ?>">
                            <i class="bi bi-x-circle"></i> Cancelled (<?= $stats['cancelled_orders'] ?>)
                        </a>
                    </div>
                </div>
            </div>

            <!-- Daftar Orders -->
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">
                        <i class="bi bi-list-ul me-2"></i>
                        <?php
                        $status_titles = [
                            'pending' => 'Orders Pending',
                            'confirmed' => 'Orders Confirmed',
                            'shipped' => 'Orders Shipped',
                            'delivered' => 'Orders Delivered',
                            'cancelled' => 'Orders Cancelled',
                            'all' => 'Semua Orders'
                        ];
                        echo $status_titles[$status_filter] ?? 'Daftar Orders';
                        ?>
                        & Payment Terms Management
                    </h5>
                    <div class="badge bg-<?=
                        $status_filter == 'pending' ? 'warning' :
                        ($status_filter == 'confirmed' ? 'info' :
                            ($status_filter == 'shipped' ? 'primary' :
                                ($status_filter == 'delivered' ? 'success' :
                                    ($status_filter == 'cancelled' ? 'danger' : 'secondary'))))
                        ?> fs-6">
                        <?=
                            $status_filter == 'all' ? 'Total: ' . $stats['total_orders'] . ' orders' :
                            ucfirst($status_filter) . ': ' . $stats[$status_filter . '_orders'] . ' orders'
                            ?>
                    </div>
                </div>
                <div class="card-body">
                    <?php if (isset($_GET['message'])): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <?= htmlspecialchars($_GET['message']) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <?php if (isset($_GET['messageerror'])): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <?= htmlspecialchars($_GET['messageerror']) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <?php if ($orders->num_rows > 0): ?>
                        <div class="mobile-table-container">
                            <div class="mobile-table-hint">
                                <i class="bi bi-arrow-left-right"></i>
                                Geser ke samping untuk melihat semua kolom
                            </div>
                            <div class="table-responsive">
                                <div class="table-scroll-container">
                                    <table class="table table-hover align-middle">
                                        <thead class="table-dark">
                                            <tr>
                                                <th>Order ID</th>
                                                <th>Customer</th>
                                                <th>Produk</th>
                                                <th>Jumlah</th>
                                                <th>Stok Tersisa</th>
                                                <th>Subtotal</th>
                                                <th>PPN</th>
                                                <th>Payment Terms</th>
                                                <th>Total</th>
                                                <th>Status</th>
                                                <th>Tanggal</th>
                                                <th>Invoice</th>
                                                <th>Tracking</th>
                                                <th>Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php while ($order = $orders->fetch_assoc()):
                                                $stock_display = $order['stock_after_confirm'] ?: $order['current_stock'];
                                                $stock_class = '';
                                                if ($order['current_stock'] < 10)
                                                    $stock_class = 'stock-low';
                                                if ($order['current_stock'] == 0)
                                                    $stock_class = 'stock-out';

                                                // Hitung subtotal
                                                $subtotal = $order['quantity'] * $order['unit_price'];
                                                $ppn_amount = $order['ppn_amount'] ?? 0;
                                                $markup_amount = $order['markup_amount'] ?? 0;
                                                $total_with_all = $order['total_amount'];
                                                $correct_total = $subtotal + $ppn_amount + $markup_amount;
                                                
                                                // Cek apakah total_amount sesuai dengan perhitungan
                                                $total_mismatch = abs($total_with_all - $correct_total) > 100; // Toleransi 100 rupiah

                                                $ppn_type = $order['ppn_type'] ?? 'no_ppn';
                                                $payment_terms = $order['payment_terms'] ?? 'cash_immediate';
                                                ?>
                                                <tr class="<?= $stock_class ?> <?= $total_mismatch ? 'total-mismatch' : '' ?>">
                                                    <td><strong>#<?= $order['order_id'] ?></strong></td>
                                                    <td>
                                                        <div class="customer-info" <?php if (canEditAdminOrder($_SESSION['level'])): ?>onclick="openEditCustomerModal(
                                                    <?= $order['order_id'] ?>,
                                                    `<?= htmlspecialchars($order['customer_name']) ?>`,
                                                    `<?= htmlspecialchars($order['customer_email']) ?>`,
                                                    `<?= htmlspecialchars($order['customer_phone']) ?>`,
                                                    `<?= htmlspecialchars($order['customer_address']) ?>`
                                                )" <?php endif; ?>>
                                                            <div class="fw-bold"><?= htmlspecialchars($order['customer_name']) ?>
                                                            </div>
                                                            <small
                                                                class="text-muted d-block"><?= htmlspecialchars($order['customer_phone']) ?></small>
                                                            <?php if (!empty($order['customer_email'])): ?>
                                                                <small
                                                                    class="text-muted d-block"><?= htmlspecialchars($order['customer_email']) ?></small>
                                                            <?php endif; ?>
                                                            <?php if (canEditAdminOrder($_SESSION['level'])): ?>
                                                                <div class="mt-1">
                                                                    <small class="edit-hint">
                                                                        <i class="bi bi-pencil-square"></i> Klik untuk edit
                                                                    </small>
                                                                </div>
                                                            <?php endif; ?>
                                                        </div>
                                                    </td>
                                                    <td><?= htmlspecialchars($order['product_name']) ?></td>
                                                    <td>
                                                        <span class="badge bg-primary"><?= number_format($order['quantity'], 2) ?>
                                                            kg</span>
                                                    </td>
                                                    <td>
                                                        <span
                                                            class="badge bg-<?= $stock_display > 20 ? 'success' : ($stock_display > 0 ? 'warning' : 'danger') ?>">
                                                            <?= number_format($stock_display, 2) ?> kg
                                                        </span>
                                                        <?php if ($order['status'] == 'confirmed' && $order['stock_after_confirm']): ?>
                                                            <div class="stok-info">
                                                                Stok setelah konfirmasi
                                                            </div>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="fw-bold">
                                                        Rp <?= number_format($subtotal, 0, ',', '.') ?>
                                                    </td>
                                                    <td>
                                                        <form method="POST" class="d-inline mb-2">
                                                            <input type="hidden" name="order_id" value="<?= $order['order_id'] ?>">
                                                            <select name="ppn_type" class="form-select form-select-sm"
                                                                onchange="this.form.submit()">
                                                                <option value="no_ppn" <?= $ppn_type == 'no_ppn' ? 'selected' : '' ?>>
                                                                    No PPN</option>
                                                                <option value="ppn" <?= $ppn_type == 'ppn' ? 'selected' : '' ?>>PPN 11%
                                                                </option>
                                                            </select>
                                                            <input type="hidden" name="update_ppn" value="1">
                                                        </form>
                                                        <?php if ($ppn_amount > 0): ?>
                                                            <small class="text-muted d-block">
                                                                PPN: Rp <?= number_format($ppn_amount, 0, ',', '.') ?>
                                                            </small>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <form method="POST" class="d-inline">
                                                            <input type="hidden" name="order_id" value="<?= $order['order_id'] ?>">
                                                            <select name="payment_terms" class="form-select form-select-sm"
                                                                onchange="this.form.submit()">
                                                                <option value="cash_immediate" <?= $payment_terms == 'cash_immediate' ? 'selected' : '' ?>>Cash Langsung (0%)</option>
                                                                <option value="cash_7" <?= $payment_terms == 'cash_7' ? 'selected' : '' ?>>7 Hari (5%)</option>
                                                                <option value="cash_15" <?= $payment_terms == 'cash_15' ? 'selected' : '' ?>>15 Hari (10%)</option>
                                                                <option value="cash_30" <?= $payment_terms == 'cash_30' ? 'selected' : '' ?>>30 Hari (15%)</option>
                                                                <option value="cash_45" <?= $payment_terms == 'cash_45' ? 'selected' : '' ?>>45 Hari (25%)</option>
                                                            </select>
                                                            <input type="hidden" name="update_payment_terms" value="1">
                                                        </form>
                                                        <?php if ($markup_amount > 0): ?>
                                                            <small class="markup-info d-block mt-1">
                                                                Markup: Rp <?= number_format($markup_amount, 0, ',', '.') ?>
                                                                (<?= number_format(($order['markup_percentage'] ?? 0) * 100, 0) ?>%)
                                                            </small>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="fw-bold text-success">
                                                        Rp <?= number_format($total_with_all, 0, ',', '.') ?>
                                                        <?php if ($total_mismatch): ?>
                                                            <span class="badge bg-danger repair-btn" 
                                                                onclick="repairOrder(<?= $order['order_id'] ?>, <?= $subtotal ?>, <?= $ppn_amount ?>, <?= $markup_amount ?>)"
                                                                title="Total tidak sesuai! Klik untuk memperbaiki">
                                                                <i class="bi bi-exclamation-triangle"></i> Repair
                                                            </span>
                                                        <?php endif; ?>
                                                        <div class="total-breakdown">
                                                            <small>
                                                                Sub: <?= number_format($subtotal, 0, ',', '.') ?>
                                                                <?php if ($ppn_amount > 0): ?><br>PPN:
                                                                    <?= number_format($ppn_amount, 0, ',', '.') ?>        <?php endif; ?>
                                                                <?php if ($markup_amount > 0): ?><br>Markup:
                                                                    <?= number_format($markup_amount, 0, ',', '.') ?>        <?php endif; ?>
                                                            </small>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <?php
                                                        $status_badge = [
                                                            'pending' => ['bg-warning', 'Menunggu'],
                                                            'confirmed' => ['bg-info', 'Diproses'],
                                                            'shipped' => ['bg-primary', 'Dikirim'],
                                                            'delivered' => ['bg-success', 'Selesai'],
                                                            'cancelled' => ['bg-danger', 'Dibatalkan']
                                                        ];
                                                        $status_info = $status_badge[$order['status']] ?? ['bg-secondary', 'Unknown'];
                                                        ?>
                                                        <span class="badge <?= $status_info[0] ?> status-badge">
                                                            <?= $status_info[1] ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <small><?= date('d M Y', strtotime($order['created_at'])) ?></small><br>
                                                        <small
                                                            class="text-muted"><?= date('H:i', strtotime($order['created_at'])) ?></small>
                                                    </td>
                                                    <td>
                                                        <a href="invoice_order.php?order_id=<?= $order['order_id'] ?>"
                                                            class="btn btn-outline-primary btn-sm" target="_blank">
                                                            <i class="bi bi-receipt"></i> Invoice
                                                        </a>
                                                    </td>
                                                    <td>
                                                        <a href="order_tracking.php?order_id=<?= $order['order_id'] ?>"
                                                            class="btn btn-outline-info btn-sm" target="_blank">
                                                            <i class="bi bi-eye"></i> Tracking
                                                        </a>
                                                    </td>
                                                    <td>
                                                        <div class="btn-group-vertical btn-group-sm">
                                                            <?php if ($order['status'] == 'pending'): ?>
                                                                <?php if (in_array($_SESSION['level'], ['super_admin', 'admin'])): ?>
                                                                    <a href="?confirm_order=<?= $order['order_id'] ?>"
                                                                        class="btn btn-outline-success mb-1">
                                                                        <i class="bi bi-check-lg"></i> Confirm
                                                                    </a>
                                                                    <a href="?cancel_order=<?= $order['order_id'] ?>"
                                                                        class="btn btn-outline-danger"
                                                                        onclick="return confirm('Batalkan order ini? Stok TIDAK akan dikembalikan karena order belum dikonfirmasi.')">
                                                                        <i class="bi bi-x-lg"></i> Cancel
                                                                    </a>
                                                                <?php endif; ?>
                                                            <?php elseif ($order['status'] == 'confirmed'): ?>
                                                                <?php if (canEditAdminOrder($_SESSION['level'])): ?>
                                                                    <button type="button" class="btn btn-outline-warning mb-1"
                                                                        onclick="openEditModal(<?= $order['order_id'] ?>, `<?= htmlspecialchars($order['product_name']) ?>`, <?= $order['quantity'] ?>, <?= $order['unit_price'] ?>)">
                                                                        <i class="bi bi-pencil"></i> Edit Qty
                                                                    </button>
                                                                <?php endif; ?>
                                                                <?php if (in_array($_SESSION['level'], ['super_admin', 'admin'])): ?>
                                                                    <a href="?update_status&order_id=<?= $order['order_id'] ?>&new_status=shipped"
                                                                        class="btn btn-outline-info mb-1"
                                                                        onclick="return confirm('Update status menjadi Dikirim?')">
                                                                        <i class="bi bi-truck"></i> Ship
                                                                    </a>
                                                                    <a href="?cancel_order=<?= $order['order_id'] ?>"
                                                                        class="btn btn-outline-danger"
                                                                        onclick="return confirm('Batalkan order ini? Stok akan dikembalikan karena order sudah dikonfirmasi.')">
                                                                        <i class="bi bi-x-lg"></i> Cancel
                                                                    </a>
                                                                <?php endif; ?>
                                                            <?php elseif ($order['status'] == 'shipped'): ?>
                                                                <?php if (in_array($_SESSION['level'], ['super_admin', 'admin'])): ?>
                                                                    <a href="?update_status&order_id=<?= $order['order_id'] ?>&new_status=delivered"
                                                                        class="btn btn-outline-success mb-1"
                                                                        onclick="return confirm('Update status menjadi Selesai/Delivered?')">
                                                                        <i class="bi bi-check-circle"></i> Deliver
                                                                    </a>
                                                                <?php endif; ?>
                                                                <?php if (canEditAdminOrder($_SESSION['level'])): ?>
                                                                    <button type="button" class="btn btn-outline-warning mb-1"
                                                                        onclick="openEditModal(<?= $order['order_id'] ?>, `<?= htmlspecialchars($order['product_name']) ?>`, <?= $order['quantity'] ?>, <?= $order['unit_price'] ?>)">
                                                                        <i class="bi bi-pencil"></i> Edit Qty
                                                                    </button>
                                                                <?php endif; ?>
                                                                <?php if (in_array($_SESSION['level'], ['super_admin', 'admin'])): ?>
                                                                    <a href="?cancel_order=<?= $order['order_id'] ?>"
                                                                        class="btn btn-outline-danger"
                                                                        onclick="return confirm('Batalkan order ini? Stok akan dikembalikan karena order sudah dikonfirmasi.')">
                                                                        <i class="bi bi-x-lg"></i> Cancel
                                                                    </a>
                                                                <?php endif; ?>
                                                            <?php elseif ($order['status'] == 'delivered'): ?>
                                                                <?php if (canEditAdminOrder($_SESSION['level'])): ?>
                                                                    <button type="button" class="btn btn-outline-warning mb-1"
                                                                        onclick="openEditModal(<?= $order['order_id'] ?>, `<?= htmlspecialchars($order['product_name']) ?>`, <?= $order['quantity'] ?>, <?= $order['unit_price'] ?>)">
                                                                        <i class="bi bi-pencil"></i> Edit Qty
                                                                    </button>
                                                                <?php endif; ?>
                                                            <?php endif; ?>
                                                            
                                                            <?php if ($_SESSION['level'] == 'super_admin' && $total_mismatch): ?>
                                                                <button type="button" class="btn btn-outline-dark btn-sm mt-1 repair-btn"
                                                                    onclick="repairOrder(<?= $order['order_id'] ?>, <?= $subtotal ?>, <?= $ppn_amount ?>, <?= $markup_amount ?>)"
                                                                    title="Repair Total Amount">
                                                                    <i class="bi bi-wrench"></i> Repair
                                                                </button>
                                                            <?php endif; ?>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endwhile; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-5">
                            <i class="bi bi-cart-x display-1 text-muted"></i>
                            <h4 class="text-muted mt-3">
                                <?php if ($status_filter == 'all'): ?>
                                    Belum ada orders dari website
                                <?php else: ?>
                                    tidak ada order dengan status  "<?= $status_filter ?>"
                                <?php endif; ?>
                            </h4>
                            <p class="text-muted">Pilih status lain untuk melihat orders</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Stok Alert -->
            <div class="card mt-4">
                <div class="card-header bg-warning">
                    <h5 class="card-title mb-0">
                        <i class="bi bi-exclamation-triangle me-2"></i>Stok Alert
                    </h5>
                </div>
                <div class="card-body">
                    <?php
                    $low_stock = $conn->query("SELECT * FROM products WHERE stock < 10 AND stock > 0 ORDER BY stock ASC");
                    $out_of_stock = $conn->query("SELECT * FROM products WHERE stock = 0 ORDER BY name ASC");
                    ?>

                    <?php if ($low_stock->num_rows > 0): ?>
                        <div class="alert alert-warning">
                            <h6>⚠️ Stok Rendah (Kurang dari 10 kg):</h6>
                            <ul class="mb-0">
                                <?php while ($p = $low_stock->fetch_assoc()): ?>
                                    <li><?= htmlspecialchars($p['name']) ?> - <?= $p['stock'] ?> kg tersisa</li>
                                <?php endwhile; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <?php if ($out_of_stock->num_rows > 0): ?>
                        <div class="alert alert-danger">
                            <h6>❌ Stok Habis:</h6>
                            <ul class="mb-0">
                                <?php while ($p = $out_of_stock->fetch_assoc()): ?>
                                    <li><?= htmlspecialchars($p['name']) ?></li>
                                <?php endwhile; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Modal Edit Order Quantity -->
        <div class="modal fade" id="editOrderModal" tabindex="-1">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Edit Quantity Order</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <form method="POST" id="editOrderForm">
                        <div class="modal-body">
                            <input type="hidden" name="order_id" id="edit_order_id">
                            <input type="hidden" name="edit_order" value="1">

                            <div class="mb-3">
                                <label class="form-label">Produk</label>
                                <input type="text" class="form-control" id="edit_product_name" readonly>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Quantity (kg)</label>
                                <input type="number" step="0.1" min="0.1" class="form-control" name="quantity"
                                    id="edit_quantity" required>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Harga Satuan</label>
                                <input type="text" class="form-control" id="edit_unit_price" readonly>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Subtotal</label>
                                <input type="text" class="form-control" id="edit_subtotal" readonly>
                            </div>

                            <div class="alert alert-info">
                                <small>
                                    <strong>Note:</strong> Mengubah quantity akan mempengaruhi stok secara otomatis.
                                    Stok akan disesuaikan berdasarkan selisih quantity baru dan lama.
                                </small>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-primary">Update Quantity</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Modal Edit Customer Data -->
        <div class="modal fade" id="editCustomerModal" tabindex="-1">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Edit Data Customer</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <form method="POST" id="editCustomerForm">
                        <div class="modal-body">
                            <input type="hidden" name="order_id" id="edit_customer_order_id">
                            <input type="hidden" name="edit_customer" value="1">

                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label required">Nama Lengkap</label>
                                        <input type="text" class="form-control" name="customer_name" id="edit_customer_name"
                                            required>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label required">No. WhatsApp</label>
                                        <input type="text" class="form-control" name="customer_phone"
                                            id="edit_customer_phone" required>
                                    </div>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Email</label>
                                <input type="email" class="form-control" name="customer_email" id="edit_customer_email">
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Alamat Lengkap</label>
                                <textarea class="form-control" name="customer_address" id="edit_customer_address" rows="4"
                                    placeholder="Masukkan alamat lengkap..."></textarea>
                            </div>

                            <div class="alert alert-info">
                                <small>
                                    <strong>Note:</strong> Field dengan tanda <span class="text-danger">*</span> wajib
                                    diisi.
                                    Perubahan akan langsung terupdate di invoice.
                                </small>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-primary">Update Data Customer</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
        <script>
            // Modal Edit Quantity
            function openEditModal(orderId, productName, quantity, unitPrice) {
                document.getElementById('edit_order_id').value = orderId;
                document.getElementById('edit_product_name').value = productName;
                document.getElementById('edit_quantity').value = quantity;
                document.getElementById('edit_unit_price').value = 'Rp ' + parseFloat(unitPrice).toLocaleString('id-ID');

                // Hitung subtotal awal
                calculateEditSubtotal();

                const modal = new bootstrap.Modal(document.getElementById('editOrderModal'));
                modal.show();
            }

            // Modal Edit Customer
            function openEditCustomerModal(orderId, customerName, customerEmail, customerPhone, customerAddress) {
                document.getElementById('edit_customer_order_id').value = orderId;
                document.getElementById('edit_customer_name').value = customerName || '';
                document.getElementById('edit_customer_email').value = customerEmail || '';
                document.getElementById('edit_customer_phone').value = customerPhone || '';
                document.getElementById('edit_customer_address').value = customerAddress || '';

                const modal = new bootstrap.Modal(document.getElementById('editCustomerModal'));
                modal.show();
            }

            // Hitung subtotal saat quantity berubah
            function calculateEditSubtotal() {
                const quantity = parseFloat(document.getElementById('edit_quantity').value) || 0;
                const unitPriceText = document.getElementById('edit_unit_price').value;
                const unitPrice = parseFloat(unitPriceText.replace(/[^\d]/g, '')) || 0;
                const subtotal = quantity * unitPrice;

                document.getElementById('edit_subtotal').value = 'Rp ' + subtotal.toLocaleString('id-ID');
            }

            // Fungsi repair order
            function repairOrder(orderId, subtotal, ppn, markup) {
                const correctTotal = subtotal + ppn + markup;
                
                if (confirm(`Repair Order #${orderId}?\n\nSubtotal: Rp ${subtotal.toLocaleString('id-ID')}\nPPN: Rp ${ppn.toLocaleString('id-ID')}\nMarkup: Rp ${markup.toLocaleString('id-ID')}\nCorrect Total: Rp ${correctTotal.toLocaleString('id-ID')}\n\nKlik OK untuk memperbaiki.`)) {
                    window.location.href = `admin_orders.php?repair_order=${orderId}`;
                }
            }

            // Event listener untuk quantity input
            document.addEventListener('DOMContentLoaded', function () {
                const quantityInput = document.getElementById('edit_quantity');
                if (quantityInput) {
                    quantityInput.addEventListener('input', calculateEditSubtotal);
                }
            });

            // Auto refresh setiap 30 detik untuk update real-time
            setInterval(function () {
                const currentUrl = window.location.href;
                if (!currentUrl.includes('edit_customer') && !currentUrl.includes('edit_order')) {
                    window.location.reload();
                }
            }, 30000); // 30 detik
        </script>
    </body>

    </html>