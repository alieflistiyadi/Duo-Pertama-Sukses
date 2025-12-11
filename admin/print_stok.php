<?php
session_start();
include('../includes/config.php');
include('../includes/auth.php');

checkAuth();
checkLevel(['super_admin', 'admin', 'staff']); 
    
// Filter tanggal
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-t');

// Validasi tanggal
if (!empty($start_date) && !empty($end_date) && $start_date > $end_date) {
    $temp = $start_date;
    $start_date = $end_date;
    $end_date = $temp;
}

// Query produk dengan filter
$products_query = $conn->prepare("
    SELECT 
        p.*,
        COALESCE(SUM(CASE WHEN sl.change_type = 'IN' THEN sl.quantity ELSE 0 END), 0) as total_in,
        COALESCE(SUM(CASE WHEN sl.change_type = 'OUT' THEN sl.quantity ELSE 0 END), 0) as total_out
    FROM products p
    LEFT JOIN stock_log sl ON p.product_id = sl.product_id 
        AND sl.created_at BETWEEN ? AND ?
    GROUP BY p.product_id, p.name, p.description, p.price, p.stock, p.created_at
    ORDER BY p.product_id ASC
");

$products_query->bind_param("ss", $start_date, $end_date);
$products_query->execute();
$products = $products_query->get_result();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Print Stock Report - DPS</title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- DataTables CSS -->
    <link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
    <link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.dataTables.min.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body class="print-stok-page">
    <div class="container-fluid">

        <!-- Filter -->
        <div class="filter-box">
            <form method="GET" class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Tanggal Mulai</label>
                    <input type="date" name="start_date" class="form-control" value="<?= $start_date ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Tanggal Selesai</label>
                    <input type="date" name="end_date" class="form-control" value="<?= $end_date ?>">
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary me-2">
                        <i class="bi bi-filter"></i> Filter
                    </button>
                    <a href="stock_report.php" class="btn btn-secondary">
                        <i class="bi bi-arrow-left"></i> Kembali
                    </a>
                </div>
            </form>
        </div>

        <!-- Data Table -->
        <div class="data-tables">
            <table id="stockTable" class="table table-striped table-bordered table-hover">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Kode</th>
                        <th>Nama Produk</th>
                        <th>Deskripsi</th>
                        <th>Harga</th>
                        <th>Stok Akhir</th>
                        <th>Stok Masuk</th>
                        <th>Stok Keluar</th>
                        <th>Status</th>
                        <th>Nilai Stok</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $no = 1;
                    $total_stock = 0;
                    $total_value = 0;
                    $total_in = 0;
                    $total_out = 0;
                    
                    while ($product = $products->fetch_assoc()): 
                        $stock_value = $product['stock'] * $product['price'];
                        $total_stock += $product['stock'];
                        $total_value += $stock_value;
                        $total_in += $product['total_in'];
                        $total_out += $product['total_out'];
                        
                        $status = ($product['stock'] == 0) ? 'Habis' : 
                                 (($product['stock'] < 10) ? 'Rendah' : 'Aman');
                        $status_class = ($product['stock'] == 0) ? 'danger' : 
                                       (($product['stock'] < 10) ? 'warning' : 'success');
                    ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td>DPS-PROD-<?= str_pad($product['product_id'], 3, '0', STR_PAD_LEFT) ?></td>
                            <td><?= htmlspecialchars($product['name']) ?></td>
                            <td><?= htmlspecialchars(substr($product['description'] ?? '', 0, 50)) ?>...</td>
                            <td class="text-end">Rp <?= number_format($product['price'], 0, ',', '.') ?></td>
                            <td class="text-end"><?= number_format($product['stock'], 2) ?></td>
                            <td class="text-end"><?= number_format($product['total_in'], 2) ?></td>
                            <td class="text-end"><?= number_format($product['total_out'], 2) ?></td>
                            <td class="text-center">
                                <span class="badge bg-<?= $status_class ?>"><?= $status ?></span>
                            </td>
                            <td class="text-end">Rp <?= number_format($stock_value, 0, ',', '.') ?></td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
                <tfoot style="background-color: #f2f2f2; font-weight: bold;">
                    <tr>
                        <td colspan="5" class="text-end">TOTAL</td>
                        <td class="text-end"><?= number_format($total_stock, 2) ?> kg</td>
                        <td class="text-end"><?= number_format($total_in, 2) ?> kg</td>
                        <td class="text-end"><?= number_format($total_out, 2) ?> kg</td>
                        <td></td>
                        <td class="text-end">Rp <?= number_format($total_value, 0, ',', '.') ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.1/js/dataTables.buttons.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.html5.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.print.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">

    <script>
        $(document).ready(function () {
            $('#stockTable').DataTable({
                dom: 'Bfrtip',
                buttons: [
                    'copy', 'csv', 'excel', 'pdf', 'print'
                ],
                pageLength: 25,
                language: {
                    url: '//cdn.datatables.net/plug-ins/1.13.6/i18n/id.json'
                }
            });
        });
    </script>
</body>
</html>