<?php
session_start();
include('../includes/config.php');
include('../includes/auth.php');

checkAuth();
checkLevel(['super_admin', 'admin', 'staff']);

// Filter untuk laporan
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-t');

// Validasi tanggal
if (!empty($start_date) && !empty($end_date) && $start_date > $end_date) {
    $temp = $start_date;
    $start_date = $end_date;
    $end_date = $temp;
}

// Query data profit
$profit_query = "
    SELECT 
        p.product_id,
        p.name AS product_name,
        SUM(fo.quantity) AS total_qty,
        AVG(fo.unit_price) AS avg_sale_price,
        SUM(fo.quantity * fo.unit_price) AS total_sale_value,
        SUM(fo.markup_amount) AS total_markup,
        SUM(fo.quantity * fo.unit_price + fo.markup_amount) AS total_revenue,
        COUNT(DISTINCT fo.order_id) AS order_count
    FROM frontend_orders fo
    JOIN products p ON fo.product_id = p.product_id
    WHERE fo.created_at BETWEEN ? AND ? 
    AND fo.status NOT IN ('cancelled', 'pending')
    GROUP BY p.product_id, p.name
    ORDER BY total_revenue DESC
";

$profit_stmt = $conn->prepare($profit_query);
$profit_stmt->bind_param("ss", $start_date, $end_date);
$profit_stmt->execute();
$profit_result = $profit_stmt->get_result();

// Simpan data ke array untuk digunakan berkali-kali
$profit_data = [];
$total_revenue = 0;
$total_qty = 0;
$total_orders = 0;
$total_markup = 0;

while ($row = $profit_result->fetch_assoc()) {
    $profit_data[] = $row;
    $total_revenue += $row['total_revenue'];
    $total_qty += $row['total_qty'];
    $total_orders += $row['order_count'];
    $total_markup += $row['total_markup'];
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Profit - DPS</title>

    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- DataTables CSS -->
    <link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
    <link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.dataTables.min.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>

<body class="print-profit-page">
    <div class="container-fluid">

        <!-- Filter Tanggal -->
        <div class="filter-box">
            <form method="GET" class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Tanggal Mulai</label>
                    <input type="date" name="start_date" class="form-control"
                        value="<?= htmlspecialchars($start_date) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Tanggal Selesai</label>
                    <input type="date" name="end_date" class="form-control" value="<?= htmlspecialchars($end_date) ?>">
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary me-2">
                        <i class="bi bi-filter"></i> Filter
                    </button>
                    <a href="profit_dashboard.php" class="btn btn-secondary">
                        <i class="bi bi-arrow-left"></i> Kembali
                    </a>
                </div>
            </form>
        </div>

        <!-- Statistik Ringkas -->
        <div class="row mb-4">
            <?php
            // Query total purchase
            $purchase_query = "SELECT COALESCE(SUM(poi.amount), 0) as total_purchase FROM purchase_order_items poi 
                              JOIN purchase_orders po ON poi.po_id = po.po_id 
                              WHERE po.order_date BETWEEN ? AND ?";
            $purchase_stmt = $conn->prepare($purchase_query);
            $purchase_stmt->bind_param("ss", $start_date, $end_date);
            $purchase_stmt->execute();
            $purchase_result = $purchase_stmt->get_result()->fetch_assoc();
            $total_purchase = $purchase_result['total_purchase'] ?? 0;

            $gross_profit = $total_revenue - $total_purchase;
            $gross_margin = $total_revenue > 0 ? ($gross_profit / $total_revenue) * 100 : 0;
            ?>

            <!-- Tabel Data -->
            <div class="data-tables">
                <h5 class="mb-3"><i class="bi bi-cart-plus"></i> Data Penjualan (Pur Orders)</h5>
                <table id="profitTable" class="table table-striped table-bordered table-hover">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama Produk</th>
                            <th>Quantity (kg)</th>
                            <th>Harga Rata²</th>
                            <th>Nilai Penjualan</th>
                            <th>Markup</th>
                            <th>Total Revenue</th>
                            <th>Jumlah Order</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $no = 1;
                        foreach ($profit_data as $product):
                            ?>
                            <tr>
                                <td><?= $no++ ?></td>
                                <td><?= htmlspecialchars($product['product_name']) ?></td>
                                <td class="text-end"><?= number_format($product['total_qty'], 2) ?></td>
                                <td class="text-end">Rp <?= number_format($product['avg_sale_price'], 0, ',', '.') ?></td>
                                <td class="text-end">Rp <?= number_format($product['total_sale_value'], 0, ',', '.') ?></td>
                                <td class="text-end">Rp <?= number_format($product['total_markup'], 0, ',', '.') ?></td>
                                <td class="text-end"><strong>Rp
                                        <?= number_format($product['total_revenue'], 0, ',', '.') ?></strong></td>
                                <td class="text-center"><span class="badge bg-primary"><?= $product['order_count'] ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="table-active">
                            <th colspan="2" class="text-end">TOTAL</th>
                            <th class="text-end"><?= number_format($total_qty, 2) ?> kg</th>
                            <th></th>
                            <th class="text-end">Rp <?= number_format($total_revenue - $total_markup, 0, ',', '.') ?>
                            </th>
                            <th class="text-end">Rp <?= number_format($total_markup, 0, ',', '.') ?></th>
                            <th class="text-end">Rp <?= number_format($total_revenue, 0, ',', '.') ?></th>
                            <th class="text-center"><?= $total_orders ?></th>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <!-- Tabel Pembelian -->
            <?php
            // Query data pembelian
            $purchase_detail_query = "
            SELECT 
                p.name AS product_name,
                SUM(poi.qty) AS total_qty,
                AVG(poi.price) AS avg_purchase_price,
                SUM(poi.amount) AS total_purchase_value,
                COUNT(DISTINCT po.po_id) AS po_count
            FROM purchase_order_items poi
            JOIN purchase_orders po ON poi.po_id = po.po_id
            JOIN products p ON poi.product_id = p.product_id
            WHERE po.order_date BETWEEN ? AND ?
            GROUP BY p.product_id, p.name
            ORDER BY total_purchase_value DESC
        ";

            $purchase_detail_stmt = $conn->prepare($purchase_detail_query);
            $purchase_detail_stmt->bind_param("ss", $start_date, $end_date);
            $purchase_detail_stmt->execute();
            $purchase_detail_result = $purchase_detail_stmt->get_result();

            $purchase_detail_data = [];
            $total_purchase_qty = 0;
            $total_purchase_value = 0;
            $total_po_count = 0;

            while ($row = $purchase_detail_result->fetch_assoc()) {
                $purchase_detail_data[] = $row;
                $total_purchase_qty += $row['total_qty'];
                $total_purchase_value += $row['total_purchase_value'];
                $total_po_count += $row['po_count'];
            }
            ?>

            <div class="data-tables mt-4">
                <h5 class="mb-3"><i class="bi bi-cart-plus"></i> Data Pembelian (Purchase Orders)</h5>
                <table id="purchaseTable" class="table table-striped table-bordered table-hover">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama Produk</th>
                            <th>Quantity (kg)</th>
                            <th>Harga Rata²</th>
                            <th>Total Pembelian</th>
                            <th>Jumlah PO</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $no = 1;
                        foreach ($purchase_detail_data as $purchase):
                            ?>
                            <tr>
                                <td><?= $no++ ?></td>
                                <td><?= htmlspecialchars($purchase['product_name']) ?></td>
                                <td class="text-end"><?= number_format($purchase['total_qty'], 2) ?></td>
                                <td class="text-end">Rp <?= number_format($purchase['avg_purchase_price'], 0, ',', '.') ?>
                                </td>
                                <td class="text-end"><strong>Rp
                                        <?= number_format($purchase['total_purchase_value'], 0, ',', '.') ?></strong></td>
                                <td class="text-center"><span
                                        class="badge bg-warning text-dark"><?= $purchase['po_count'] ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="table-active">
                            <th colspan="2" class="text-end">TOTAL</th>
                            <th class="text-end"><?= number_format($total_purchase_qty, 2) ?> kg</th>
                            <th></th>
                            <th class="text-end">Rp <?= number_format($total_purchase_value, 0, ',', '.') ?></th>
                            <th class="text-center"><?= $total_po_count ?></th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- jQuery -->
        <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>

        <!-- DataTables & Buttons -->
        <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
        <script src="https://cdn.datatables.net/buttons/2.4.1/js/dataTables.buttons.min.js"></script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>
        <script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.html5.min.js"></script>
        <script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.print.min.js"></script>

        <script>
            $(document).ready(function () {
                // Tabel Profit
                $('#profitTable').DataTable({
                    dom: 'Bfrtip',
                    buttons: [
                        {
                            extend: 'copy',
                            text: '<i class="bi bi-clipboard"></i> Copy',
                            className: 'btn btn-secondary btn-sm'
                        },
                        {
                            extend: 'csv',
                            text: '<i class="bi bi-file-earmark-text"></i> CSV',
                            className: 'btn btn-info btn-sm',
                            title: 'Laporan_Profit_<?= date('Ymd_His') ?>'
                        },
                        {
                            extend: 'excel',
                            text: '<i class="bi bi-file-earmark-excel"></i> Excel',
                            className: 'btn btn-success btn-sm',
                            title: 'Laporan_Profit_<?= date('Ymd_His') ?>'
                        },
                        {
                            extend: 'pdf',
                            text: '<i class="bi bi-file-earmark-pdf"></i> PDF',
                            className: 'btn btn-danger btn-sm',
                            title: 'Laporan Profit DPS - <?= date('d/m/Y H:i:s') ?>',
                            message: 'Periode: <?= date('d M Y', strtotime($start_date)) ?> - <?= date('d M Y', strtotime($end_date)) ?>'
                        },
                        {
                            extend: 'print',
                            text: '<i class="bi bi-printer"></i> Print',
                            className: 'btn btn-warning btn-sm',
                            title: '<h3>Laporan Profit DPS</h3><p>Periode: <?= date('d M Y', strtotime($start_date)) ?> - <?= date('d M Y', strtotime($end_date)) ?></p>'
                        }
                    ],
                    pageLength: 10,
                    language: {
                        url: '//cdn.datatables.net/plug-ins/1.13.6/i18n/id.json'
                    }
                });

                // Tabel Purchase
                $('#purchaseTable').DataTable({
                    dom: 'Bfrtip',
                    buttons: [
                        'copy', 'csv', 'excel', 'pdf', 'print'
                    ],
                    pageLength: 10,
                    language: {
                        url: '//cdn.datatables.net/plug-ins/1.13.6/i18n/id.json'
                    }
                });
            });
        </script>

        <!-- Bootstrap JS -->
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

        <!-- Bootstrap Icons -->
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">

</body>

</html>

<?php
// Tutup statement
$profit_stmt->close();
$purchase_stmt->close();
$purchase_detail_stmt->close();
?>