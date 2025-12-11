<?php
session_start();
include('../includes/config.php');
include('../includes/auth.php');
include('../includes/navigation.php');

checkAuth();
checkLevel(['super_admin', 'admin', 'staff']); 
renderNavigation('stock');

//  Ambil statistik produk
$stats = $conn->query("
      SELECT 
          COUNT(*) AS total_products,
          SUM(stock) AS total_stock,
          SUM(CASE WHEN stock < 10 AND stock > 0 THEN 1 ELSE 0 END) AS low_stock,
          SUM(CASE WHEN stock = 0 THEN 1 ELSE 0 END) AS out_of_stock
      FROM products
  ")->fetch_assoc();

// Ambil Total Masuk Dan Keluar
$stock_summary = $conn->query("
      SELECT 
          SUM(CASE WHEN change_type = 'IN' THEN quantity ELSE 0 END) AS total_in,
          SUM(CASE WHEN change_type = 'OUT' THEN quantity ELSE 0 END) AS total_out,
          SUM(CASE WHEN change_type = 'ADJUST' THEN quantity ELSE 0 END) AS total_adjust
      FROM stock_log
  ")->fetch_assoc();    

// Ambil Riwayat Stok Masuk Dan Keluar
$stock_detail = $conn->query("
    SELECT 
        sl.id,
        sl.change_type,
        sl.quantity,
        sl.reference_table,
        sl.reference_id,
        sl.note,
        sl.created_at,
        p.name AS product_name,
        po.order_date AS po_order_date  -- AMBIL TANGGAL DARI PO
    FROM stock_log sl
    LEFT JOIN products p ON sl.product_id = p.product_id
    LEFT JOIN purchase_orders po ON sl.reference_id = po.po_id AND sl.reference_table = 'purchase_orders'
    ORDER BY COALESCE(po.order_date, sl.created_at) DESC  -- UTAMAKAN TANGGAL PO
    LIMIT 100
");

if (!$stock_detail) {
    die('Query error: ' . $conn->error);
}

// DEBUG: Tampilkan data untuk verifikasi
$debug_query = $conn->query("
    SELECT 
        sl.id,
        sl.created_at AS log_created,
        po.order_date AS po_date,
        po.order_no,
        p.name,
        sl.quantity,
        sl.note
    FROM stock_log sl
    LEFT JOIN purchase_orders po ON sl.reference_id = po.po_id
    LEFT JOIN products p ON sl.product_id = p.product_id
    WHERE sl.reference_table = 'purchase_orders'
    ORDER BY po.order_date DESC, sl.created_at DESC
    LIMIT 10
");
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Stok Produk - Real Time</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>

<body>
    <div class="admin-container">
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-4 flex-mobile-column page-header">
            <h2 class="page-title mb-3 mb-md-0">
                <i class="bi bi-box-seam"></i> Laporan Stok Produk - Real Time
            </h2>
            <div class="header-actions">
                <?php if (in_array($_SESSION['level'], ['super_admin', 'admin'])): ?>
                    <a href="add_purchase_order.php" class="btn btn-success me-2">
                        <i class="bi bi-plus-circle me-2"></i> Tambah PO
                    </a>                
                <?php endif; ?>
            </div>
        </div>

        <a href="print_stok.php">
            <button type="" class="btn btn-primary mb-4">
                <i class="bi bi-download me-2"></i> Download Stock 
            </button>
        </a>
        
        <!-- Statistics -->
        <div class="stats-grid">
            <div class="card stat-card h-100">
                <div class="card-body text-center">
                    <div class="stat-icon">
                        <i class="bi bi-box"></i>
                    </div>
                    <h3><?= $stats['total_products'] ?></h3>
                    <p>Total Produk</p>
                </div>
            </div>
            <div class="card stat-card h-100">
                <div class="card-body text-center">
                    <div class="stat-icon">
                        <i class="bi bi-graph-up"></i>
                    </div>
                    <h3><?= number_format($stats['total_stock'] ?? 0) ?> kg</h3>
                    <p>Total Stok</p>
                </div>
            </div>
            <div class="card stat-card h-100">
                <div class="card-body text-center">
                    <div class="stat-icon">
                        <i class="bi bi-arrow-down-circle"></i>
                    </div>
                    <h3><?= number_format($stock_summary['total_in'] ?? 0) ?> kg</h3>
                    <p>Stok Masuk</p>
                </div>
            </div>
            <div class="card stat-card h-100">
                <div class="card-body text-center">
                    <div class="stat-icon">
                        <i class="bi bi-arrow-up-circle"></i>
                    </div>
                    <h3><?= number_format($stock_summary['total_out'] ?? 0) ?> kg</h3>
                    <p>Stok Keluar</p>
                </div>
            </div>
        </div>

        <!-- Detail Produk -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="card-title mb-0"><i class="bi bi-box-seam me-2"></i>Detail Stok Produk</h5>
            </div>
            <div class="card-body">
                <?php
                // Urutkan berdasarkan product_id (sesuai urutan pembuatan)
                $products = $conn->query("SELECT * FROM products ORDER BY product_id ASC");
                if ($products && $products->num_rows > 0):
                    ?>
                    <!-- Mobile table hint -->
                    <div class="mobile-table-hint">
                        <i class="bi bi-arrow-left-right"></i>
                        Geser ke samping untuk melihat semua kolom
                    </div>

                    <div class="table-responsive">
                        <div class="table-scroll-container">
                            <table class="table table-bordered align-middle">
                                <thead class="table-dark">
                                    <tr>
                                        <th>No</th>
                                        <th>Nama Produk</th>
                                        <th>Deskripsi</th>
                                        <th>Harga</th>
                                        <th>Stok</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $no = 1;
                                    while ($p = $products->fetch_assoc()): 
                                    ?>
                                        <tr>
                                            <td><strong><?= $no++ ?></strong></td>
                                            <td><?= htmlspecialchars($p['name']) ?></td>
                                            <td><?= htmlspecialchars($p['description']) ?></td>
                                            <td>Rp <?= number_format($p['price'], 0, ',', '.') ?></td>
                                            <td><span class="badge bg-primary"><?= $p['stock'] ?> kg</span></td>
                                            <td>
                                                <?php if ($p['stock'] == 0): ?>
                                                    <span class="badge bg-danger">Habis</span>
                                                <?php elseif ($p['stock'] < 10): ?>
                                                    <span class="badge bg-warning text-dark">Rendah</span>
                                                <?php else: ?>
                                                    <span class="badge bg-success">Aman</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="bi bi-box-x"></i>
                        <h4 class="mt-3">Belum ada data produk</h4>
                        <p>Mulai dengan menambahkan produk pertama Anda</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>  

        <!-- Riwayat Stok -->
        <div class="card">
            <div class="card-header bg-info text-white">
                <h5 class="card-title mb-0"><i class="bi bi-arrow-left-right me-2"></i>Riwayat Stok Masuk & Keluar</h5>
            </div>
            <div class="card-body">
                <?php if ($stock_detail && $stock_detail->num_rows > 0): ?>
                    <!-- Mobile table hint -->
                    <div class="mobile-table-hint">
                        <i class="bi bi-arrow-left-right"></i>
                        Geser ke samping untuk melihat semua kolom
                    </div>

                    <div class="table-responsive">
                        <div class="table-scroll-container">
                            <table class="table table-striped align-middle">
                                <thead>
                                    <tr>
                                        <th>Tanggal</th>
                                        <th>Jenis</th>
                                        <th>Produk</th>
                                        <th>Jumlah</th>
                                        <th>Keterangan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($log = $stock_detail->fetch_assoc()): ?>
                                        <tr>
                                            <td>
                                                <small>
                                                    <?php 
                                                    // Gunakan tanggal PO jika ada, jika tidak gunakan created_at
                                                    $display_date = !empty($log['po_order_date']) ? $log['po_order_date'] : $log['created_at'];
                                                    echo date('d M Y H:i', strtotime($display_date));
                                                    
                                                    // Tampilkan info jika menggunakan tanggal PO
                                                    if (!empty($log['po_order_date'])): ?>
                                                        <br><span class="text-success"><small>PO: <?= date('d M Y', strtotime($log['po_order_date'])) ?></small></span>
                                                    <?php endif; ?>
                                                </small>
                                            </td>
                                            <td>
                                                <?php if ($log['change_type'] == 'IN'): ?>
                                                    <span class="badge bg-success">Masuk</span>
                                                <?php elseif ($log['change_type'] == 'OUT'): ?>
                                                    <span class="badge bg-danger">Keluar</span>
                                                <?php elseif ($log['change_type'] == 'ADJUST'): ?>
                                                    <span class="badge bg-warning text-dark">Revisi</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= htmlspecialchars($log['product_name']) ?></td>
                                            <td><?= $log['quantity'] ?> kg</td>
                                            <td><?= htmlspecialchars($log['note'] ?? '-') ?></td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="bi bi-clock-history"></i>
                        <h4 class="mt-3">Belum ada riwayat stok</h4>
                        <p>Riwayat stok akan muncul setelah ada transaksi</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Debug Section (akan muncul di source code) -->
        <div style="display: none;">
            <h4>Debug Info:</h4>
            <?php
            echo "<!-- DEBUG STOCK LOG vs PO DATE -->";
            while ($debug = $debug_query->fetch_assoc()) {
                echo "<!-- 
                    PO: {$debug['po_date']} | {$debug['order_no']}
                    Log: {$debug['log_created']} 
                    Product: {$debug['name']} - {$debug['quantity']}kg
                    Note: {$debug['note']}
                -->";
            }
            ?>
        </div>
    </div>

    <script>
        
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>

