<?php
// includes/functions.php

/**
 * ========================================
 * AUTH & PERMISSION FUNCTIONS
 * ========================================
 */

function canEditPurchaseOrder($user_level) {
    return in_array($user_level, ['super_admin', 'staff']);
}

function canDeletePurchaseOrder($user_level) {
    return in_array($user_level, ['super_admin', 'staff']);
}

function canEditAdminOrder($user_level) {
    return in_array($user_level, ['super_admin', 'staff']);
}

function canConfirmOrder($user_level) {
    return in_array($user_level, ['super_admin', 'admin']);
}

/**
 * ========================================
 * PURCHASE ORDER FUNCTIONS
 * ========================================
 */

function generatePONumber($conn) {
    $year = date('Y');
    
    $result = $conn->query("
        SELECT order_no 
        FROM purchase_orders 
        WHERE order_no LIKE 'DPS/PO-HTP/%/$year'
        ORDER BY CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(order_no, '/', 3), '/', -1) AS UNSIGNED) DESC
        LIMIT 1
    ");
    
    $last_number = 0;
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $order_no_parts = explode('/', $row['order_no']);
        if (count($order_no_parts) >= 4) {
            $last_number = intval($order_no_parts[2]);
        }
    }
    
    $new_number = str_pad($last_number + 1, 3, '0', STR_PAD_LEFT);
    return "DPS/PO-HTP/{$new_number}/{$year}";
}

function getPOStatistics($conn) {
    return $conn->query("
        SELECT 
            COUNT(*) as total_po,
            SUM(total) as total_value,
            SUM(subtotal) as total_subtotal,
            SUM(ppn) as total_ppn
        FROM purchase_orders
    ")->fetch_assoc();
}

function getAllPurchaseOrders($conn) {
    $sql = "SELECT * FROM purchase_orders 
            ORDER BY 
                CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(order_no, '/', 3), '/', -1) AS UNSIGNED) ASC,
                po_id ASC";
    return $conn->query($sql);
}

function calculatePOTotals($items) {
    $subtotal = 0;
    foreach ($items as $item) {
        $subtotal += floatval($item['qty']) * floatval($item['price']);
    }
    $ppn = $subtotal * 0.11;
    $total = $subtotal + $ppn;
    
    return [
        'subtotal' => $subtotal,
        'ppn' => $ppn,
        'total' => $total
    ];
}

function getPOById($conn, $po_id) {
    $result = $conn->query("SELECT * FROM purchase_orders WHERE po_id = $po_id");
    if ($result->num_rows > 0) {
        return $result->fetch_assoc();
    }
    return null;
}

function getPOItems($conn, $po_id) {
    return $conn->query("SELECT * FROM purchase_order_items WHERE po_id = $po_id")->fetch_all(MYSQLI_ASSOC);
}

/**
 * ========================================
 * STOCK FUNCTIONS
 * ========================================
 */

function getStockStatistics($conn) {
    return $conn->query("
        SELECT 
            COUNT(*) AS total_products,
            SUM(stock) AS total_stock,
            SUM(CASE WHEN stock < 10 AND stock > 0 THEN 1 ELSE 0 END) AS low_stock,
            SUM(CASE WHEN stock = 0 THEN 1 ELSE 0 END) AS out_of_stock
        FROM products
    ")->fetch_assoc();
}

function getStockSummary($conn) {
    return $conn->query("
        SELECT 
            SUM(CASE WHEN change_type = 'IN' THEN quantity ELSE 0 END) AS total_in,
            SUM(CASE WHEN change_type = 'OUT' THEN quantity ELSE 0 END) AS total_out,
            SUM(CASE WHEN change_type = 'ADJUST' THEN quantity ELSE 0 END) AS total_adjust
        FROM stock_log
    ")->fetch_assoc();
}

function getStockHistory($conn, $limit = 100) {
    return $conn->query("
        SELECT 
            sl.id,
            sl.change_type,
            sl.quantity,
            sl.reference_table,
            sl.reference_id,
            sl.note,
            sl.created_at,
            p.name AS product_name,
            po.order_date AS po_order_date
        FROM stock_log sl
        LEFT JOIN products p ON sl.product_id = p.product_id
        LEFT JOIN purchase_orders po ON sl.reference_id = po.po_id AND sl.reference_table = 'purchase_orders'
        ORDER BY COALESCE(po.order_date, sl.created_at) DESC
        LIMIT $limit
    ");
}

function getAllProducts($conn) {
    return $conn->query("SELECT * FROM products ORDER BY product_id ASC");
}

function getLowStockProducts($conn) {
    return $conn->query("SELECT * FROM products WHERE stock < 10 AND stock > 0 ORDER BY stock ASC");
}

function getOutOfStockProducts($conn) {
    return $conn->query("SELECT * FROM products WHERE stock = 0 ORDER BY name ASC");
}

/**
 * ========================================
 * ORDER FUNCTIONS
 * ========================================
 */

function getOrderStatistics($conn) {
    return $conn->query("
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
}

function getOrdersWithFilter($conn, $status_filter = 'pending') {
    $sql = "
        SELECT fo.*, p.stock as current_stock, p.name as actual_product_name
        FROM frontend_orders fo
        LEFT JOIN products p ON fo.product_id = p.product_id
    ";
    
    if ($status_filter != 'all') {
        $sql .= " WHERE fo.status = '$status_filter'";
    }
    
    $sql .= " ORDER BY fo.created_at DESC";
    
    return $conn->query($sql);
}

function validateStatusFilter($status) {
    $allowed_statuses = ['pending', 'confirmed', 'shipped', 'delivered', 'cancelled', 'all'];
    return in_array($status, $allowed_statuses) ? $status : 'pending';
}

function calculateOrderTotals($order) {
    $subtotal = $order['quantity'] * $order['unit_price'];
    $ppn_amount = $order['ppn_amount'] ?? 0;
    $markup_amount = $order['markup_amount'] ?? 0;
    $total_amount = $subtotal + $ppn_amount + $markup_amount;
    
    return [
        'subtotal' => $subtotal,
        'ppn_amount' => $ppn_amount,
        'markup_amount' => $markup_amount,
        'total_amount' => $total_amount
    ];
}

function getStatusBadgeInfo($status) {
    $status_badge = [
        'pending' => ['bg-warning', 'Menunggu'],
        'confirmed' => ['bg-info', 'Diproses'],
        'shipped' => ['bg-primary', 'Dikirim'],
        'delivered' => ['bg-success', 'Selesai'],
        'cancelled' => ['bg-danger', 'Dibatalkan']
    ];
    
    return $status_badge[$status] ?? ['bg-secondary', 'Unknown'];
}

function getOrderStatusTitle($status_filter) {
    $status_titles = [
        'pending' => 'Orders Pending',
        'confirmed' => 'Orders Confirmed',
        'shipped' => 'Orders Shipped',
        'delivered' => 'Orders Delivered',
        'cancelled' => 'Orders Cancelled',
        'all' => 'Semua Orders'
    ];
    
    return $status_titles[$status_filter] ?? 'Daftar Orders';
}

function getStatusColor($status_filter) {
    return $status_filter == 'pending' ? 'warning' :
           ($status_filter == 'confirmed' ? 'info' :
           ($status_filter == 'shipped' ? 'primary' :
           ($status_filter == 'delivered' ? 'success' :
           ($status_filter == 'cancelled' ? 'danger' : 'secondary'))));
}

/**
 * ========================================
 * ORDER ACTION FUNCTIONS
 * ========================================
 */

function processRepairOrder($conn, $order_id) {
    $order = $conn->query("SELECT * FROM frontend_orders WHERE order_id = $order_id")->fetch_assoc();
    
    if ($order) {
        $subtotal = $order['quantity'] * $order['unit_price'];
        $ppn_amount = $order['ppn_amount'] ?? 0;
        $markup_amount = $order['markup_amount'] ?? 0;
        $correct_total = $subtotal + $ppn_amount + $markup_amount;
        
        $conn->query("UPDATE frontend_orders SET total_amount = $correct_total WHERE order_id = $order_id");
        
        return "Order #" . $order_id . " telah diperbaiki. Total: " . formatCurrency($correct_total);
    }
    return false;
}

function processEditOrder($conn, $post_data, $user_level) {
    if (!canEditAdminOrder($user_level)) {
        return ['error' => 'Akses ditolak: Tidak bisa edit order'];
    }

    $order_id = (int) $post_data['order_id'];
    $new_quantity = (float) $post_data['quantity'];

    // Data Order Lama
    $old_order = $conn->query("SELECT * FROM frontend_orders WHERE order_id = $order_id")->fetch_assoc();

    if (!$old_order || $old_order['status'] != 'confirmed') {
        return ['error' => 'Order tidak dapat diupdate'];
    }

    $old_quantity = $old_order['quantity'];
    $product_id = $old_order['product_id'];

    // Stok sebelum edit
    $current_stock = $conn->query("SELECT stock FROM products WHERE product_id = $product_id")->fetch_assoc()['stock'];

    $quantity_diff = $new_quantity - $old_quantity;
    $new_stock = $current_stock - $quantity_diff;

    // Stok tidak boleh minus
    if ($new_stock < 0) {
        return ['error' => 'Stok tidak cukup. Stok tersedia: ' . $current_stock . ' kg'];
    }

    // Update stok produk
    $conn->query("UPDATE products SET stock = $new_stock WHERE product_id = $product_id");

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

    return ['success' => 'Quantity order berhasil diupdate dan stok diperbarui'];
}

function processUpdateStatus($conn, $order_id, $new_status) {
    // Validasi status 
    $allowed_status = ['confirmed', 'shipped', 'delivered'];
    if (!in_array($new_status, $allowed_status)) {
        return ['error' => 'Status tidak valid'];
    }

    // Update status order
    $result = $conn->query("UPDATE frontend_orders SET status = '$new_status' WHERE order_id = $order_id");

    if ($result) {
        return ['success' => 'Status order berhasil diupdate ke ' . $new_status];
    } else {
        return ['error' => 'Gagal update status: ' . $conn->error];
    }
}

function processEditCustomer($conn, $post_data, $user_level) {
    if (!canEditAdminOrder($user_level)) {
        return ['error' => 'Akses ditolak: Tidak bisa edit customer'];
    }

    $order_id = (int) $post_data['order_id'];
    $customer_name = $conn->real_escape_string(trim($post_data['customer_name']));
    $customer_email = $conn->real_escape_string(trim($post_data['customer_email']));
    $customer_phone = $conn->real_escape_string(trim($post_data['customer_phone']));
    $customer_address = $conn->real_escape_string(trim($post_data['customer_address']));

    // Validasi input
    if (empty($customer_name) || empty($customer_phone)) {
        return ['error' => 'Nama dan nomor telepon harus diisi'];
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
        return ['success' => 'Data customer berhasil diupdate'];
    } else {
        return ['error' => 'Gagal update data customer: ' . $conn->error];
    }
}

function processConfirmOrder($conn, $order_id) {
    // Detail order
    $order = $conn->query("SELECT * FROM frontend_orders WHERE order_id = $order_id")->fetch_assoc();

    if (!$order || $order['status'] != 'pending') {
        return ['error' => 'Order tidak dapat dikonfirmasi'];
    }

    // VALIDASI STOK SEBELUM KONFIRMASI
    $current_stock = $conn->query("
        SELECT stock, name FROM products WHERE product_id = {$order['product_id']}
    ")->fetch_assoc();

    $available_stock = $current_stock['stock'];
    $product_name = $current_stock['name'];
    $order_quantity = $order['quantity'];

    if ($order_quantity > $available_stock) {
        return ['error' => 'Stok tidak mencukupi. Stok tersedia ' . $product_name . ': ' . $available_stock . ' kg. Order quantity: ' . $order_quantity . ' kg'];
    }

    // Hitung stok baru
    $new_stock = $available_stock - $order_quantity;
    if ($new_stock < 0) $new_stock = 0;

    // Update stok produk
    $conn->query("UPDATE products SET stock = $new_stock WHERE product_id = {$order['product_id']}");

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

    return ['success' => 'Order confirmed dan stok diperbarui'];
}

function processCancelOrder($conn, $order_id) {
    $order = $conn->query("SELECT * FROM frontend_orders WHERE order_id = $order_id")->fetch_assoc();

    if (!$order || $order['status'] == 'cancelled') {
        return ['error' => 'Order tidak dapat dibatalkan'];
    }

    $message = 'Order dibatalkan';

    // HANYA kembalikan stok jika order sebelumnya 'confirmed'
    if ($order['status'] == 'confirmed') {
        // Ambil stok produk saat ini
        $current_stock = $conn->query("SELECT stock FROM products WHERE product_id = {$order['product_id']}")->fetch_assoc()['stock'];

        // Kembalikan stok yang sebelumnya dikurangi
        $new_stock = $current_stock + $order['quantity'];

        // Update stok produk
        $conn->query("UPDATE products SET stock = $new_stock WHERE product_id = {$order['product_id']}");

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

        $message .= ' dan stok dikembalikan';
    } else {
        $message .= ' stok tidak berubah karena belum dikonfirmasi';
    }

    // Update status order menjadi cancelled (tanpa mengubah stok untuk order yang belum confirmed)
    $conn->query("UPDATE frontend_orders SET status = 'cancelled' WHERE order_id = $order_id");

    return ['success' => $message];
}

function processUpdatePPN($conn, $post_data) {
    $order_id = (int) $post_data['order_id'];
    $ppn_type = $conn->real_escape_string($post_data['ppn_type']);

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

        return ['success' => 'PPN berhasil diupdate'];
    }
    
    return ['error' => 'Order tidak ditemukan'];
}

function processUpdatePaymentTerms($conn, $post_data) {
    $order_id = (int) $post_data['order_id'];
    $payment_terms = $conn->real_escape_string($post_data['payment_terms']);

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

        return ['success' => 'Payment terms berhasil diupdate'];
    }
    
    return ['error' => 'Order tidak ditemukan'];
}

function processOrderActions($conn) {
    global $_SESSION;
    
    if (isset($_GET['repair_order']) && $_SESSION['level'] == 'super_admin') {
        $result = processRepairOrder($conn, $_GET['repair_order']);
        if ($result) {
            redirectWithMessage('admin_orders.php', $result);
        }
    }

    if (isset($_POST['edit_order'])) {
        $result = processEditOrder($conn, $_POST, $_SESSION['level']);
        redirectWithMessage('admin_orders.php', 
            isset($result['success']) ? $result['success'] : $result['error'], 
            isset($result['success']) ? 'success' : 'error'
        );
    }

    if (isset($_GET['update_status'])) {
        $result = processUpdateStatus($conn, $_GET['order_id'], $_GET['new_status']);
        redirectWithMessage('admin_orders.php', 
            isset($result['success']) ? $result['success'] : $result['error'], 
            isset($result['success']) ? 'success' : 'error'
        );
    }

    if (isset($_POST['edit_customer'])) {
        $result = processEditCustomer($conn, $_POST, $_SESSION['level']);
        redirectWithMessage('admin_orders.php', 
            isset($result['success']) ? $result['success'] : $result['error'], 
            isset($result['success']) ? 'success' : 'error'
        );
    }

    if (isset($_GET['confirm_order'])) {
        $result = processConfirmOrder($conn, $_GET['confirm_order']);
        redirectWithMessage('admin_orders.php', 
            isset($result['success']) ? $result['success'] : $result['error'], 
            isset($result['success']) ? 'success' : 'error'
        );
    }

    if (isset($_GET['cancel_order'])) {
        $result = processCancelOrder($conn, $_GET['cancel_order']);
        redirectWithMessage('admin_orders.php', 
            isset($result['success']) ? $result['success'] : $result['error'], 
            isset($result['success']) ? 'success' : 'error'
        );
    }

    if (isset($_POST['update_ppn'])) {
        $result = processUpdatePPN($conn, $_POST);
        redirectWithMessage('admin_orders.php', 
            isset($result['success']) ? $result['success'] : $result['error'], 
            isset($result['success']) ? 'success' : 'error'
        );
    }

    if (isset($_POST['update_payment_terms'])) {
        $result = processUpdatePaymentTerms($conn, $_POST);
        redirectWithMessage('admin_orders.php', 
            isset($result['success']) ? $result['success'] : $result['error'], 
            isset($result['success']) ? 'success' : 'error'
        );
    }
}

/**
 * ========================================
 * VALIDATION FUNCTIONS
 * ========================================
 */

function validateRequiredFields($data, $fields) {
    $errors = [];
    
    foreach ($fields as $field) {
        if (empty(trim($data[$field] ?? ''))) {
            $errors[] = ucfirst(str_replace('_', ' ', $field)) . " wajib diisi.";
        }
    }
    
    return $errors;
}

function validatePOItems($descriptions, $satuans, $qtys, $prices) {
    $errors = [];
    $valid_items = 0;
    
    foreach ($descriptions as $k => $d) {
        $d_trim = trim($d);
        $satuan_trim = trim($satuans[$k] ?? '');
        $qty_val = floatval($qtys[$k] ?? 0);
        $price_val = floatval($prices[$k] ?? 0);
        
        $has_data = $d_trim || $satuan_trim || $qty_val > 0 || $price_val > 0;
        
        if ($has_data) {
            if ($d_trim === '') {
                $errors[] = "Baris " . ($k + 1) . ": Deskripsi harus diisi";
            }
            if ($satuan_trim === '') {
                $errors[] = "Baris " . ($k + 1) . ": Satuan harus diisi";
            }
            if ($qty_val <= 0) {
                $errors[] = "Baris " . ($k + 1) . ": Quantity harus lebih dari 0";
            }
            if ($price_val <= 0) {
                $errors[] = "Baris " . ($k + 1) . ": Harga harus lebih dari 0";
            }
            
            if ($d_trim && $satuan_trim && $qty_val > 0 && $price_val > 0) {
                $valid_items++;
            }
        }
    }
    
    if ($valid_items === 0) {
        $errors[] = "Minimal 1 barang harus diisi dengan lengkap (Deskripsi, Satuan, Qty, Harga)";
    }
    
    return ['errors' => $errors, 'valid_items' => $valid_items];
}

function sanitizeInput($data) {
    if (is_array($data)) {
        foreach ($data as $key => $value) {
            $data[$key] = is_string($value) ? htmlspecialchars(trim($value)) : $value;
        }
        return $data;
    }
    return htmlspecialchars(trim($data));
}

/**
 * ========================================
 * UTILITY FUNCTIONS
 * ========================================
 */

function formatCurrency($amount) {
    return 'Rp ' . number_format($amount, 0, ',', '.');
}

function formatDate($date, $format = 'd M Y') {
    return date($format, strtotime($date));
}

function displayErrors($errors) {
    if (!empty($errors)) {
        echo '<div class="alert alert-danger">';
        echo '<h6><i class="bi bi-exclamation-triangle"></i> Validasi Gagal</h6>';
        echo '<ul class="mb-0">';
        foreach ($errors as $err) {
            echo '<li>' . htmlspecialchars($err) . '</li>';
        }
        echo '</ul>';
        echo '</div>';
    }
}

function displaySuccess($message) {
    if (!empty($message)) {
        echo '<div class="alert alert-success">';
        echo '<i class="bi bi-check-circle"></i> ' . htmlspecialchars($message);
        echo '</div>';
    }
}

function redirectWithMessage($url, $message, $type = 'success') {
    $param = $type == 'success' ? 'message' : 'messageerror';
    header("Location: $url?$param=" . urlencode($message));
    exit;
}

function getCurrentUrl() {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return $protocol . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
}
?>