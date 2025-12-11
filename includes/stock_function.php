<?php
/**
 * Fungsi untuk mendapatkan stok saat ini dari database
 */
function getCurrentStockFromDB($product_id) {
    global $conn;
    
    $query = "SELECT stock FROM products WHERE product_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        $stmt->close();
        return 0;
    }
    
    $product = $result->fetch_assoc();
    $stmt->close();
    
    return $product['stock'];
}

/**
 * Fungsi untuk update stok produk dengan custom date dan format note yang konsisten
 */
function updateStock($product_id, $change_type, $quantity, $reference_table = null, $reference_id = null, $note = null, $custom_date = null) {
    global $conn;
    
    if (!$conn) {
        error_log("Database connection not available");
        return false;
    }
    
    try {
        // Gunakan custom_date jika tersedia, jika tidak gunakan waktu sekarang
        $created_at = $custom_date ?: date('Y-m-d H:i:s');
        
        // Dapatkan stok saat ini sebelum update
        $current_stock_before = getCurrentStockFromDB($product_id);
        
        // Update stock di tabel products
        $operator = ($change_type == 'IN') ? '+' : '-';
        $update_query = "UPDATE products SET stock = stock $operator ? WHERE product_id = ?";
        
        $update_stmt = $conn->prepare($update_query);
        if (!$update_stmt) {
            throw new Exception("Prepare update stock failed: " . $conn->error);
        }
        
        $update_stmt->bind_param("di", $quantity, $product_id);
        if (!$update_stmt->execute()) {
            throw new Exception("Failed to update product stock: " . $update_stmt->error);
        }
        $update_stmt->close();
        
        // Dapatkan stok setelah update
        $current_stock_after = getCurrentStockFromDB($product_id);
        
        // Format note yang konsisten jika note tidak disediakan
        if ($note === null) {
            if ($reference_table === 'purchase_orders') {
                $note = "Barang masuk dari Purchase Order";
            } elseif ($reference_table === 'frontend_orders') {
                $note = "Order dikonfirmasi - stok dari $current_stock_before menjadi $current_stock_after";
            } else {
                $note = "Stok $change_type - $quantity kg";
            }
        }
        
        // Tambahkan informasi tambahan untuk PO
        if ($reference_table === 'purchase_orders' && $reference_id) {
            $po_query = "SELECT order_no FROM purchase_orders WHERE po_id = ?";
            $po_stmt = $conn->prepare($po_query);
            $po_stmt->bind_param("i", $reference_id);
            $po_stmt->execute();
            $po_result = $po_stmt->get_result();
            if ($po_result->num_rows > 0) {
                $po = $po_result->fetch_assoc();
                $note .= " " . $po['order_no'];
            }
            $po_stmt->close();
        }
        
        // Log perubahan stock dengan custom_date
        $log_query = "INSERT INTO stock_log (product_id, change_type, quantity, reference_table, reference_id, note, created_at) 
                     VALUES (?, ?, ?, ?, ?, ?, ?)";
        
        $log_stmt = $conn->prepare($log_query);
        if (!$log_stmt) {
            throw new Exception("Prepare stock log failed: " . $conn->error);
        }
        
        $log_stmt->bind_param("isdisss", $product_id, $change_type, $quantity, $reference_table, $reference_id, $note, $created_at);
        if (!$log_stmt->execute()) {
            throw new Exception("Failed to insert stock log: " . $log_stmt->error);
        }
        $log_stmt->close();
        
        error_log("Stock updated successfully - Product: $product_id, Type: $change_type, Qty: $quantity, Date: $created_at");
        return true;
        
    } catch (Exception $e) {
        error_log("Stock update error: " . $e->getMessage());
        return false;
    }
}

/**
 * Fungsi untuk sync stok dari PO dengan custom date
 */
function syncStockFromPO($po_id, $custom_date = null) {
    global $conn;
    
    try {
        // Dapatkan order_date dari PO untuk digunakan sebagai created_at
        $po_data = $conn->query("SELECT order_date FROM purchase_orders WHERE po_id = $po_id");
        if ($po_data && $po_data->num_rows > 0) {
            $po = $po_data->fetch_assoc();
            $order_date = $po['order_date'] . ' ' . date('H:i:s');
        } else {
            $order_date = $custom_date ?: date('Y-m-d H:i:s');
        }
        
        $items = $conn->query("
            SELECT poi.product_id, poi.qty, po.order_no 
            FROM purchase_order_items poi 
            JOIN purchase_orders po ON poi.po_id = po.po_id
            WHERE poi.po_id = $po_id AND poi.product_id IS NOT NULL
        ");
        
        $synced_count = 0;
        while ($item = $items->fetch_assoc()) {
            $success = updateStock(
                $item['product_id'],
                'IN',
                $item['qty'],
                'purchase_orders',
                $po_id,
                null, // Biarkan fungsi updateStock membuat note otomatis
                $order_date
            );
            
            if ($success) {
                $synced_count++;
            }
        }
        
        error_log("Stock sync completed for PO $po_id: $synced_count items synced");
        return $synced_count > 0;
        
    } catch (Exception $e) {
        error_log("Stock sync error for PO $po_id: " . $e->getMessage());
        return false;
    }
}

/**
 * Fungsi untuk update stok dari order website dengan format note yang konsisten
 */
function updateStockFromOrder($order_id, $status, $custom_date = null) {
    global $conn;
    
    try {
        // Dapatkan data order
        $order_query = "
            SELECT fo.product_id, fo.quantity, fo.product_name, fo.created_at, p.stock as current_stock
            FROM frontend_orders fo
            JOIN products p ON fo.product_id = p.product_id
            WHERE fo.order_id = ?
        ";
        
        $stmt = $conn->prepare($order_query);
        $stmt->bind_param("i", $order_id);
        $stmt->execute();
        $order_result = $stmt->get_result();
        
        if ($order_result->num_rows === 0) {
            $stmt->close();
            return false;
        }
        
        $order = $order_result->fetch_assoc();
        $stmt->close();
        
        $created_at = $custom_date ?: $order['created_at'];
        
        // Hanya update stok untuk status tertentu
        if (in_array($status, ['delivered', 'shipped', 'completed'])) {
            $current_stock_before = $order['current_stock'];
            $stock_after_confirm = $current_stock_before - $order['quantity'];
            
            $success = updateStock(
                $order['product_id'],
                'OUT',
                $order['quantity'],
                'frontend_orders',
                $order_id,
                "Order dikonfirmasi - stok dari $current_stock_before menjadi $stock_after_confirm",
                $created_at
            );
            
            if ($success) {
                // Update stock_after_confirm di frontend_orders
                $update_order_query = "UPDATE frontend_orders SET stock_after_confirm = ? WHERE order_id = ?";
                $update_stmt = $conn->prepare($update_order_query);
                $update_stmt->bind_param("ii", $stock_after_confirm, $order_id);
                $update_stmt->execute();
                $update_stmt->close();
                
                error_log("Stock updated from order $order_id: {$order['quantity']} kg {$order['product_name']}");
                return true;
            }
        }
        
        return false;
        
    } catch (Exception $e) {
        error_log("Update stock from order error: " . $e->getMessage());
        return false;
    }
}

/**
 * Fungsi untuk mendapatkan history stok produk
 */
function getStockHistory($product_id = null, $start_date = null, $end_date = null) {
    global $conn;
    
    $query = "
        SELECT sl.*, p.name as product_name, p.price
        FROM stock_log sl 
        LEFT JOIN products p ON sl.product_id = p.product_id
        WHERE 1=1
    ";
    
    $params = [];
    $types = "";
    
    if ($product_id) {
        $query .= " AND sl.product_id = ?";
        $params[] = $product_id;
        $types .= "i";
    }
    
    if ($start_date) {
        $query .= " AND DATE(sl.created_at) >= ?";
        $params[] = $start_date;
        $types .= "s";
    }
    
    if ($end_date) {
        $query .= " AND DATE(sl.created_at) <= ?";
        $params[] = $end_date;
        $types .= "s";
    }
    
    $query .= " ORDER BY sl.created_at DESC";
    
    $stmt = $conn->prepare($query);
    
    if ($params) {
        $stmt->bind_param($types, ...$params);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    $history = [];
    while ($row = $result->fetch_assoc()) {
        $history[] = $row;
    }
    
    $stmt->close();
    return $history;
}

/**
 * Fungsi untuk mendapatkan stok saat ini
 */
function getCurrentStock($product_id = null) {
    global $conn;
    
    $query = "SELECT product_id, name, stock, price FROM products";
    
    if ($product_id) {
        $query .= " WHERE product_id = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $product_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $stock = $result->fetch_assoc();
        $stmt->close();
        return $stock;
    } else {
        $result = $conn->query($query);
        $stocks = [];
        while ($row = $result->fetch_assoc()) {
            $stocks[] = $row;
        }
        return $stocks;
    }
}

/**
 * Fungsi untuk mendapatkan ringkasan stok per bulan
 */
function getMonthlyStockSummary($year = null) {
    global $conn;
    
    $current_year = $year ?: date('Y');
    
    $query = "
        SELECT 
            months.month,
            COALESCE(po_data.total_po_qty, 0) as po_qty,
            COALESCE(sales_data.total_sales_qty, 0) as sales_qty,
            COALESCE(po_data.total_po_qty, 0) - COALESCE(sales_data.total_sales_qty, 0) as net_change,
            @running_stock := @running_stock + (COALESCE(po_data.total_po_qty, 0) - COALESCE(sales_data.total_sales_qty, 0)) as ending_stock
        FROM (
            SELECT 1 as month
            UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 
            UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 
            UNION SELECT 8 UNION SELECT 9 UNION SELECT 10 
            UNION SELECT 11 UNION SELECT 12
        ) months
        LEFT JOIN (
            SELECT 
                MONTH(po.order_date) as month,
                SUM(poi.qty) as total_po_qty
            FROM purchase_order_items poi
            JOIN purchase_orders po ON poi.po_id = po.po_id
            WHERE YEAR(po.order_date) = ?
            GROUP BY MONTH(po.order_date)
        ) po_data ON months.month = po_data.month
        LEFT JOIN (
            SELECT 
                MONTH(fo.created_at) as month,
                SUM(fo.quantity) as total_sales_qty
            FROM frontend_orders fo
            WHERE YEAR(fo.created_at) = ?
            AND fo.status NOT IN ('cancelled', 'pending')
            GROUP BY MONTH(fo.created_at)
        ) sales_data ON months.month = sales_data.month
        CROSS JOIN (SELECT @running_stock := 0) as vars
        ORDER BY months.month
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ss", $current_year, $current_year);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $summary = [];
    while ($row = $result->fetch_assoc()) {
        $summary[$row['month']] = $row;
    }
    
    $stmt->close();
    return $summary;
}

/**
 * Fungsi untuk validasi stok sebelum penjualan
 */
function validateStockForSale($product_id, $quantity) {
    global $conn;
    
    $query = "SELECT stock FROM products WHERE product_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $product_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        $stmt->close();
        return false;
    }
    
    $product = $result->fetch_assoc();
    $stmt->close();
    
    return $product['stock'] >= $quantity;
}

/**
 * Fungsi untuk mendapatkan low stock alert
 */
function getLowStockAlert($threshold = 10) {
    global $conn;
    
    $query = "
        SELECT product_id, name, stock, price 
        FROM products 
        WHERE stock <= ? 
        ORDER BY stock ASC
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $threshold);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $low_stock = [];
    while ($row = $result->fetch_assoc()) {
        $low_stock[] = $row;
    }
    
    $stmt->close();
    return $low_stock;
}

/**
 * Fungsi untuk memperbaiki stok yang tidak sesuai
 */
function fixStockDiscrepancy($product_id) {
    global $conn;
    
    try {
        // Hitung stok aktual dari stock_log
        $actual_stock_query = "
            SELECT 
                SUM(CASE WHEN change_type = 'IN' THEN quantity ELSE -quantity END) as calculated_stock
            FROM stock_log 
            WHERE product_id = ?
        ";
        
        $stmt = $conn->prepare($actual_stock_query);
        $stmt->bind_param("i", $product_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $calculated = $result->fetch_assoc();
        $stmt->close();
        
        $calculated_stock = $calculated['calculated_stock'] ?? 0;
        
        // Dapatkan stok saat ini dari tabel products
        $current_stock = getCurrentStockFromDB($product_id);
        
        // Jika ada perbedaan, perbaiki
        if ($calculated_stock != $current_stock) {
            $adjustment = $calculated_stock - $current_stock;
            $change_type = $adjustment > 0 ? 'IN' : 'OUT';
            $quantity = abs($adjustment);
            
            $success = updateStock(
                $product_id,
                $change_type,
                $quantity,
                'system',
                null,
                "Stock adjustment: $current_stock -> $calculated_stock"
            );
            
            if ($success) {
                error_log("Stock discrepancy fixed for product $product_id: $current_stock -> $calculated_stock");
                return true;
            }
        }
        
        return false;
        
    } catch (Exception $e) {
        error_log("Fix stock discrepancy error: " . $e->getMessage());
        return false;
    }
}

/**
 * Fungsi untuk mendapatkan total nilai stok
 */
function getTotalStockValue() {
    global $conn;
    
    $query = "
        SELECT 
            SUM(p.stock * p.price) as total_value,
            COUNT(*) as total_products,
            SUM(p.stock) as total_quantity
        FROM products p
    ";
    
    $result = $conn->query($query);
    return $result->fetch_assoc();
}

/**
 * Fungsi untuk memperbaiki data stock_log yang sudah ada dengan format yang konsisten
 */
function fixExistingStockLogNotes() {
    global $conn;
    
    try {
        // Update note untuk frontend_orders dengan format yang konsisten
        $update_query = "
            UPDATE stock_log sl
            JOIN frontend_orders fo ON sl.reference_id = fo.order_id AND sl.reference_table = 'frontend_orders'
            SET sl.note = CONCAT('Order dikonfirmasi - stok dari ', (fo.stock_after_confirm + fo.quantity), ' menjadi ', fo.stock_after_confirm)
            WHERE sl.change_type = 'OUT'
            AND sl.reference_table = 'frontend_orders'
        ";
        
        $result = $conn->query($update_query);
        $affected_rows = $conn->affected_rows;
        
        error_log("Fixed stock log notes: $affected_rows records updated");
        return $affected_rows;
        
    } catch (Exception $e) {
        error_log("Fix stock log notes error: " . $e->getMessage());
        return false;
    }
}

/**
 * FUNGSI BARU: Untuk mencatat stok akhir bulan dan membuat stok awal bulan depan
 */
function processEndOfMonthStock($month, $year) {
    global $conn;
    
    // Cek apakah sudah diproses untuk bulan ini
    $check_query = "SELECT * FROM monthly_stock_summary 
                   WHERE month = ? AND year = ?";
    $check_stmt = $conn->prepare($check_query);
    $check_stmt->bind_param("ii", $month, $year);
    $check_stmt->execute();
    $result = $check_stmt->get_result();
    
    if ($result->num_rows > 0) {
        return "Stok akhir bulan sudah diproses untuk " . date('F Y', mktime(0, 0, 0, $month, 1, $year));
    }
    
    $conn->begin_transaction();
    try {
        // Ambil stok akhir bulan dari tabel products
        $products = $conn->query("SELECT product_id, name, stock, price FROM products");
        
        while ($product = $products->fetch_assoc()) {
            $product_id = $product['product_id'];
            $ending_stock = $product['stock'];
            $stock_value = $ending_stock * $product['price'];
            
            // Simpan ke monthly_stock_summary
            $insert_query = "INSERT INTO monthly_stock_summary 
                           (product_id, month, year, ending_stock, stock_value, created_at) 
                           VALUES (?, ?, ?, ?, ?, NOW())";
            $insert_stmt = $conn->prepare($insert_query);
            $insert_stmt->bind_param("iiidd", $product_id, $month, $year, $ending_stock, $stock_value);
            $insert_stmt->execute();
            $insert_stmt->close();
        }
        
        $conn->commit();
        return "Stok akhir bulan " . date('F Y', mktime(0, 0, 0, $month, 1, $year)) . " berhasil dicatat";
        
    } catch (Exception $e) {
        $conn->rollback();
        return "Error: " . $e->getMessage();
    }
}

/**
 * FUNGSI BARU: Untuk mendapatkan stok awal bulan
 */
function getBeginningStock($month, $year) {
    global $conn;
    
    // Jika bulan = 1, maka tahun sebelumnya bulan 12
    if ($month == 1) {
        $prev_month = 12;
        $prev_year = $year - 1;
    } else {
        $prev_month = $month - 1;
        $prev_year = $year;
    }
    
    $query = "SELECT 
                mss.product_id,
                p.name as product_name,
                mss.ending_stock as beginning_stock,
                mss.stock_value as beginning_value
              FROM monthly_stock_summary mss
              JOIN products p ON mss.product_id = p.product_id
              WHERE mss.month = ? AND mss.year = ?";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ii", $prev_month, $prev_year);
    $stmt->execute();
    return $stmt->get_result();
}

/**
 * FUNGSI BARU: Untuk mendapatkan perbandingan stok bulanan
 */
function getMonthlyStockComparison($month, $year) {
    global $conn;
    
    $beginning_stock = getBeginningStock($month, $year);
    $current_stock = $conn->query("SELECT product_id, name, stock, price FROM products");
    
    $comparison = [];
    
    // Data stok awal bulan
    $beginning_data = [];
    while ($row = $beginning_stock->fetch_assoc()) {
        $beginning_data[$row['product_id']] = $row;
    }
    
    // Data stok saat ini
    while ($product = $current_stock->fetch_assoc()) {
        $product_id = $product['product_id'];
        $current_stock_qty = $product['stock'];
        $current_value = $product['stock'] * $product['price'];
        
        $beginning_stock_qty = isset($beginning_data[$product_id]) ? $beginning_data[$product_id]['beginning_stock'] : 0;
        $beginning_value = isset($beginning_data[$product_id]) ? $beginning_data[$product_id]['beginning_value'] : 0;
        
        $stock_change = $current_stock_qty - $beginning_stock_qty;
        $value_change = $current_value - $beginning_value;
        
        $comparison[] = [
            'product_id' => $product_id,
            'product_name' => $product['name'],
            'beginning_stock' => $beginning_stock_qty,
            'beginning_value' => $beginning_value,
            'current_stock' => $current_stock_qty,
            'current_value' => $current_value,
            'stock_change' => $stock_change,
            'value_change' => $value_change,
            'change_percentage' => $beginning_stock_qty > 0 ? ($stock_change / $beginning_stock_qty) * 100 : 0
        ];
    }
    
    return $comparison;
}

/**
 * FUNGSI BARU: Untuk mendapatkan riwayat stok bulanan
 */
function getMonthlyStockHistory($limit = 12) {
    global $conn;
    
    $query = "
        SELECT 
            month,
            year,
            COUNT(*) as total_products,
            SUM(stock_value) as total_stock_value,
            MAX(created_at) as processed_at
        FROM monthly_stock_summary 
        GROUP BY year, month 
        ORDER BY year DESC, month DESC 
        LIMIT ?
    ";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $limit);
    $stmt->execute();
    return $stmt->get_result();
}
?>