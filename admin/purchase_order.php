<?php 
session_start();
include('../includes/config.php');
include('../includes/auth.php');
include("../includes/navigation.php");

checkAuth();
checkLevel(['super_admin', 'admin', 'staff']); 
    
renderNavigation('purchase_order')
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Daftar Purchase Order - DPS</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
<link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>

<div class="admin-container">
    <!-- Header  -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-mobile-column page-header">
        <h2 class="page-title mb-3 mb-md-0">
            <i class="bi bi-cart-plus"></i>Daftar Purchase Order
        </h2>
        <div class="header-actions">
            <?php if (in_array($_SESSION['level'], ['super_admin', 'admin', 'staff'])): ?>
                <a href="add_purchase_order.php" class="btn btn-success">
                    <i class="bi bi-plus-circle me-2"></i>Tambah PO Baru
                </a>
            <?php endif; ?>

            <?php if (in_array($_SESSION['level'], ['super_admin', 'staff'])): ?>
            <a href="stock.php" class="btn btn-primary">
                <i class="bi bi-box-seam me-2"></i>Lihat Stok
            </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Statistics -->
    <?php
    $stats = $conn->query("
        SELECT 
            COUNT(*) as total_po,
            SUM(total) as total_value,
            SUM(subtotal) as total_subtotal,
            SUM(ppn) as total_ppn
        FROM purchase_orders
    ")->fetch_assoc();
    ?>
     <?php if (in_array($_SESSION['level'], ['super_admin', 'staff'])): ?>
    <div class="stats-grid">
        <div class="card stat-card h-100">
            <div class="card-body text-center">
                <div class="stat-icon">
                    <i class="bi bi-file-text"></i>
                </div>
                <h3><?= $stats['total_po'] ?></h3>
                <p>Total PO</p>
            </div>
        </div>
        <div class="card stat-card h-100">
            <div class="card-body text-center">
                <div class="stat-icon">
                    <i class="bi bi-currency-dollar"></i>
                </div>
                <h3>Rp <?= number_format($stats['total_value'], 0, ',', '.') ?></h3>
                <p>Total Nilai</p>
            </div>
        </div>
        <div class="card stat-card h-100">
            <div class="card-body text-center">
                <div class="stat-icon">
                    <i class="bi bi-receipt"></i>
                </div>
                <h3>Rp <?= number_format($stats['total_subtotal'], 0, ',', '.') ?></h3>
                <p>Subtotal</p>
            </div>
        </div>
        <div class="card stat-card h-100">
            <div class="card-body text-center">
                <div class="stat-icon">
                    <i class="bi bi-percent"></i>
                </div>
                <h3>Rp <?= number_format($stats['total_ppn'], 0, ',', '.') ?></h3>
                <p>Total PPN</p>
            </div>
        </div>
    </div>
<?php endif ;?>
    <!-- Tabel Purchase Order -->
<div class="card">
    <div class="card-header">
        <h5 class="card-title mb-0">
            <i class="bi bi-list-ul me-2"></i>Daftar Semua Purchase Order
        </h5>
    </div>
    <div class="card-body">
        <?php
        // SOLUSI: Urutkan berdasarkan nomor urut di order_no secara ASCENDING (001, 002, 003)
        $sql = "SELECT * FROM purchase_orders 
                ORDER BY 
                    CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(order_no, '/', 3), '/', -1) AS UNSIGNED) ASC,
                    po_id ASC";
        $result = $conn->query($sql);
        
        if ($result->num_rows > 0): ?>
        
        <!-- Mobile table hint -->
        <div class="mobile-table-hint">
            <i class="bi bi-arrow-left-right"></i>
            Geser ke samping untuk melihat semua kolom
        </div>
 
        <div class="table-responsive">
            <div class="table-scroll-container">                
                <table class="table table-hover">
                    <thead class="table-dark">
                        <tr>
                            <th>No</th>
                            <th>Order No</th>
                            <th>Tanggal</th>
                            <th>Nama Penerima</th>
                            <th>Subtotal</th>
                            <th>PPN</th>
                            <th>Total</th>
                            <th>Invoice</th>
                            <?php if (canEditPurchaseOrder($_SESSION['level']) || canDeletePurchaseOrder($_SESSION['level'])): ?>
                                <th>Aksi</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php
                    $no = 1;
                    while ($row = $result->fetch_assoc()): 
                    ?>
                        <tr>
                            <td><strong><?= $no++ ?></strong></td>
                            <td>
                                <span class="badge bg-primary"><?= $row['order_no'] ?></span>
                            </td>
                            <td>
                                <small><?= date('d M Y', strtotime($row['order_date'])) ?></small>
                            </td>
                            <td><?= htmlspecialchars($row['to_name']) ?></td>
                            <td class="text-success">
                                <strong>Rp <?= number_format($row['subtotal'], 0, ',', '.') ?></strong>
                            </td>
                            <td class="text-info">
                                Rp <?= number_format($row['ppn'], 0, ',', '.') ?>
                            </td>
                            <td class="fw-bold text-primary">
                                Rp <?= number_format($row['total'], 0, ',', '.') ?>
                            </td>
                            <td>
                                <a href='invoice.php?po_id=<?= $row['po_id'] ?>' 
                                   class='btn btn-outline-primary btn-sm' 
                                   target="_blank">
                                    <i class="bi bi-receipt"></i> <span class="d-none d-md-inline">Invoice</span>
                                </a>
                            </td>
                            <?php if (canEditPurchaseOrder($_SESSION['level']) || canDeletePurchaseOrder($_SESSION['level'])): ?>
                                <td>
                                    <div class="btn-group btn-group-sm flex-wrap">
                                        <?php if (canEditPurchaseOrder($_SESSION['level'])): ?>
                                            <a href='edit_purchase_order.php?po_id=<?= $row['po_id'] ?>' 
                                               class='btn btn-warning' 
                                               title="Edit PO">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                        <?php endif; ?>
                                        <?php if (canDeletePurchaseOrder($_SESSION['level'])): ?>
                                            <a href='delete_purchase_order.php?po_id=<?= $row['po_id'] ?>' 
                                               class='btn btn-danger'
                                               onclick="return confirm('Yakin ingin menghapus PO <?= $row['order_no'] ?>? Tindakan ini tidak dapat dibatalkan!')"
                                               title="Hapus PO">
                                                <i class="bi bi-trash"></i>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php else: ?>
            <div class="empty-state">
                <i class="bi bi-cart-x"></i>
                <h4 class="mt-3">Belum ada Purchase Order</h4>
                <p>Mulai dengan membuat Purchase Order pertama Anda</p>
                <?php if (in_array($_SESSION['level'], ['super_admin', 'admin', 'staff'])): ?>
                    <a href="add_purchase_order.php" class="btn btn-primary">
                        <i class="bi bi-plus-circle"></i>
                        <br>
                        Buat Purchase Order 
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?> 
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body> 
</html>