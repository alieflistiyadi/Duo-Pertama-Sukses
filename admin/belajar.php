
<?php
session_start();
include('../includes/config.php');
include('../includes/auth.php');
include('../includes/navigation.php');

checkAuth();
checkLevel(['super_admin', 'admin', 'staff']);
renderNavigation('profit_dashboard');

// FILTER UNTUK STATISTIK UTAMA (Berdasarkan Tanggal)
$stat_start_date = $_GET['start_date'] ?? date('Y-m-01');
$stat_end_date = $_GET['end_date'] ?? date('Y-m-t');

// Validasi tanggal statistik
if (!empty($stat_start_date) && !empty($stat_end_date) && $stat_start_date > $stat_end_date) {
    $temp = $stat_start_date;
    $stat_start_date = $stat_end_date;
    $stat_end_date = $temp;
}

// FILTER UNTUK CHART (Berdasarkan Tahun)
$chart_year = $_GET['year'] ?? date('Y');
$chart_start_date = $chart_year . '-01-01';
$chart_end_date = $chart_year . '-12-31';

// Validasi tahun chart
$allowed_years = ['2025', '2026', '2026', '2027'];
if (!in_array($chart_year, $allowed_years)) {
    $chart_year = date('Y');
}

// DATA KEUNTUNGAN DARI PURCHASE ORDERS (PO) - UNTUK STATISTIK
$po_profit_query = "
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
    ";

$stmt_po = $conn->prepare($po_profit_query);
if (!$stmt_po) {
    die("Error preparing PO profit query: " . $conn->error);
}
$stmt_po->bind_param("ss", $stat_start_date, $stat_end_date);
if (!$stmt_po->execute()) {
    error_log("PO Profit Query Error: " . $stmt_po->error);
    die("Error executing PO profit query");
}
$po_profits = $stmt_po->get_result();

// DATA KEUNTUNGAN DARI WEBSITE ORDERS (TANPA PPN) - UNTUK STATISTIK
$order_profit_query = "
        SELECT 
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
    ";

$stmt_order = $conn->prepare($order_profit_query);
if (!$stmt_order) {
    die("Error preparing order profit query: " . $conn->error);
}
$stmt_order->bind_param("ss", $stat_start_date, $stat_end_date);
if (!$stmt_order->execute()) {
    error_log("Order Profit Query Error: " . $stmt_order->error);
    die("Error executing order profit query");
}
$order_profits = $stmt_order->get_result();

// Hitung total pendapatan untuk STATISTIK
$total_net_revenue = 0;
$total_successful_orders = 0;
$total_markup = 0;
$total_sale_value = 0;

$order_profits_data = [];
while ($product = $order_profits->fetch_assoc()) {
    $order_profits_data[] = $product;
    $total_net_revenue += $product['total_revenue'];
    $total_markup += $product['total_markup'];
    $total_sale_value += $product['total_sale_value'];
    $total_successful_orders += $product['order_count'];
}

$order_profits = new ArrayIterator($order_profits_data);

// QUERY TAMBAHAN UNTUK PROFIT STATISTIK
$revenue_query = "
        SELECT 
            COUNT(*) as successful_orders,
            COALESCE(SUM(ppn_amount), 0) as total_ppn_collected
        FROM frontend_orders 
        WHERE created_at BETWEEN ? AND ? 
        AND status NOT IN ('cancelled', 'pending')
    ";

$revenue_stmt = $conn->prepare($revenue_query);
if (!$revenue_stmt) {
    die("Error preparing revenue query: " . $conn->error);
}
$revenue_stmt->bind_param("ss", $stat_start_date, $stat_end_date);
if (!$revenue_stmt->execute()) {
    error_log("Revenue Query Error: " . $revenue_stmt->error);
    die("Error executing revenue query");
}
$revenue_data = $revenue_stmt->get_result()->fetch_assoc();

$purchase_query = "
        SELECT 
            COALESCE(SUM(poi.amount), 0) as total_purchase,
            COUNT(DISTINCT po.po_id) as total_po
        FROM purchase_order_items poi
        JOIN purchase_orders po ON poi.po_id = po.po_id
        WHERE po.order_date BETWEEN ? AND ?
    ";

$purchase_stmt = $conn->prepare($purchase_query);
if (!$purchase_stmt) {
    die("Error preparing purchase query: " . $conn->error);
}
$purchase_stmt->bind_param("ss", $stat_start_date, $stat_end_date);
if (!$purchase_stmt->execute()) {
    error_log("Purchase Query Error: " . $purchase_stmt->error);
    die("Error executing purchase query");
}
$purchase_data = $purchase_stmt->get_result()->fetch_assoc();

// Gabungkan semua data profit untuk STATISTIK
$total_profit = array_merge($revenue_data, $purchase_data);
$total_profit['net_revenue'] = $total_net_revenue;
$total_profit['total_markup'] = $total_markup;
$total_profit['total_sale_value'] = $total_sale_value;
$total_profit['successful_orders'] = $total_successful_orders;
$total_profit['estimated_gross_profit'] = $total_profit['net_revenue'] - $purchase_data['total_purchase'];
$total_profit['gross_margin'] = $total_profit['net_revenue'] > 0 ?
    ($total_profit['estimated_gross_profit'] / $total_profit['net_revenue']) * 100 : 0;

// DATA UNTUK CHART (DENGAN CARRY FORWARD SYSTEM) - BERDASARKAN TAHUN
$initial_stock = 0;
if ($chart_year > '2024') {
    $previous_year = $chart_year - 1;

    // Query untuk mendapatkan stok akhir tahun sebelumnya
    $previous_year_stock_query = "
            SELECT 
                COALESCE(SUM(
                    (SELECT COALESCE(SUM(poi2.qty), 0) FROM purchase_order_items poi2 
                    JOIN purchase_orders po2 ON poi2.po_id = po2.po_id 
                    WHERE poi2.product_id = p.product_id AND YEAR(po2.order_date) <= ?)
                    -
                    (SELECT COALESCE(SUM(fo2.quantity), 0) FROM frontend_orders fo2 
                    WHERE fo2.product_id = p.product_id 
                    AND fo2.status NOT IN ('cancelled', 'pending')
                    AND YEAR(fo2.created_at) <= ?)
                ), 0) as ending_stock_previous_year,
                -- Cari harga rata-rata PO terakhir di tahun sebelumnya untuk menghitung nilai
                (
                    SELECT COALESCE(AVG(poi3.price), 0)
                    FROM purchase_order_items poi3
                    JOIN purchase_orders po3 ON poi3.po_id = po3.po_id
                    WHERE YEAR(po3.order_date) = ?
                    AND poi3.product_id = p.product_id
                    ORDER BY po3.order_date DESC
                    LIMIT 1
                ) as last_price_previous_year
            FROM products p
        ";

    $prev_stmt = $conn->prepare($previous_year_stock_query);
    if ($prev_stmt) {
        $prev_stmt->bind_param("sss", $previous_year, $previous_year, $previous_year);
        $prev_stmt->execute();
        $prev_result = $prev_stmt->get_result()->fetch_assoc();
        $initial_stock = $prev_result['ending_stock_previous_year'] ?? 0;
        $last_price = $prev_result['last_price_previous_year'] ?? 0;
        $prev_stmt->close();
    }
}

// Jika tidak ada data stok dari query, set default berdasarkan tahun
if ($initial_stock == 0 && $chart_year == '2026') {
    $initial_stock = 105; // Default stok akhir Desember 2025 untuk tahun 2026
}

// QUERY UNTUK CHART (DATA PER BULAN DALAM SATU TAHUN)
$monthly_summary_query = "
        SELECT 
            months.month as month,
            months.year as year,
            COALESCE(SUM(fo_data.monthly_revenue), 0) AS monthly_revenue,
            COALESCE(SUM(po_data.monthly_purchase), 0) AS monthly_purchase,
            COALESCE(SUM(fo_data.monthly_orders), 0) AS monthly_orders
        FROM (
            SELECT 1 as month, ? as year
            UNION SELECT 2, ? UNION SELECT 3, ? UNION SELECT 4, ? 
            UNION SELECT 5, ? UNION SELECT 6, ? UNION SELECT 7, ? 
            UNION SELECT 8, ? UNION SELECT 9, ? UNION SELECT 10, ? 
            UNION SELECT 11, ? UNION SELECT 12, ?
        ) months
        LEFT JOIN (
            SELECT 
                MONTH(created_at) as month,
                YEAR(created_at) as year,
                SUM(CASE WHEN status NOT IN ('cancelled', 'pending') THEN (quantity * unit_price + markup_amount) ELSE 0 END) as monthly_revenue,
                COUNT(DISTINCT CASE WHEN status NOT IN ('cancelled', 'pending') THEN order_id ELSE NULL END) as monthly_orders
            FROM frontend_orders 
            WHERE YEAR(created_at) = ?
            GROUP BY YEAR(created_at), MONTH(created_at)
        ) fo_data ON months.month = fo_data.month AND months.year = fo_data.year
        LEFT JOIN (
            SELECT 
                MONTH(po.order_date) as month,
                YEAR(po.order_date) as year,
                SUM(poi.amount) as monthly_purchase
            FROM purchase_order_items poi
            JOIN purchase_orders po ON poi.po_id = po.po_id
            WHERE YEAR(po.order_date) = ?
            GROUP BY YEAR(po.order_date), MONTH(po.order_date)
        ) po_data ON months.month = po_data.month AND months.year = po_data.year
        GROUP BY months.year, months.month
        ORDER BY months.year, months.month
        LIMIT 12
    ";

$monthly_stmt = $conn->prepare($monthly_summary_query);
if (!$monthly_stmt) {
    die("Error preparing monthly summary query: " . $conn->error);
}

$params = array_fill(0, 12, $chart_year);
$params[] = $chart_year;
$params[] = $chart_year;

$monthly_stmt->bind_param(str_repeat('s', 14), ...$params);
if (!$monthly_stmt->execute()) {
    error_log("Monthly Summary Query Error: " . $monthly_stmt->error);
    die("Error executing monthly summary query");
}

$monthly_summary = $monthly_stmt->get_result();

// QUERY UNTUK NILAI SISA STOK PER BULAN (CHART)
$stock_query = "
        WITH monthly_data AS (
            SELECT 
                months.month,
                months.year,
                COALESCE(po_data.total_po_qty, 0) as po_qty,
                COALESCE(po_data.total_po_value, 0) as po_value,
                COALESCE(po_data.avg_po_price, 0) as avg_po_price,
                COALESCE(sales_data.total_sales_qty, 0) as sales_qty,
                COALESCE(po_data.total_po_qty, 0) - COALESCE(sales_data.total_sales_qty, 0) as net_qty_change,
                CASE 
                    WHEN COALESCE(po_data.total_po_qty, 0) > 0 OR COALESCE(sales_data.total_sales_qty, 0) > 0 
                    THEN 1 
                    ELSE 0 
                END as has_transaction
            FROM (
                SELECT 1 as month, ? as year
                UNION SELECT 2, ? UNION SELECT 3, ? UNION SELECT 4, ? 
                UNION SELECT 5, ? UNION SELECT 6, ? UNION SELECT 7, ? 
                UNION SELECT 8, ? UNION SELECT 9, ? UNION SELECT 10, ? 
                UNION SELECT 11, ? UNION SELECT 12, ?
            ) months
            LEFT JOIN (
                SELECT 
                    MONTH(po.order_date) as month,
                    YEAR(po.order_date) as year,
                    SUM(poi.qty) as total_po_qty,
                    SUM(poi.amount) as total_po_value,
                    CASE 
                        WHEN SUM(poi.qty) > 0 THEN SUM(poi.amount) / SUM(poi.qty)
                        ELSE 0 
                    END as avg_po_price
                FROM purchase_order_items poi
                JOIN purchase_orders po ON poi.po_id = po.po_id
                WHERE YEAR(po.order_date) = ?
                GROUP BY YEAR(po.order_date), MONTH(po.order_date)
            ) po_data ON months.month = po_data.month AND months.year = po_data.year
            LEFT JOIN (
                SELECT 
                    MONTH(fo.created_at) as month,
                    YEAR(fo.created_at) as year,
                    SUM(fo.quantity) as total_sales_qty
                FROM frontend_orders fo
                WHERE YEAR(fo.created_at) = ?
                AND fo.status NOT IN ('cancelled', 'pending')
                GROUP BY YEAR(fo.created_at), MONTH(fo.created_at)
            ) sales_data ON months.month = sales_data.month AND months.year = sales_data.year
        ),
        running_stock AS (
            SELECT 
                month,
                year,
                po_qty,
                po_value,
                avg_po_price,
                sales_qty,
                net_qty_change,
                has_transaction,
                @running_stock := CASE 
                    WHEN month = 1 THEN ? + net_qty_change
                    ELSE @running_stock + net_qty_change
                END as ending_stock_qty,
                CASE 
                    WHEN @running_stock > 0 AND has_transaction = 1 THEN 
                        (@running_stock * (
                            CASE 
                                WHEN avg_po_price > 0 THEN avg_po_price
                                ELSE @last_price
                            END
                        ))
                    ELSE 0 
                END as ending_stock_value,
                @last_price := CASE 
                    WHEN avg_po_price > 0 THEN avg_po_price
                    ELSE @last_price
                END as last_avg_price
            FROM monthly_data
            CROSS JOIN (SELECT @running_stock := 0, @last_price := 0) vars
            ORDER BY year, month
        )
        SELECT * FROM running_stock
        ORDER BY month
    ";

$stock_stmt = $conn->prepare($stock_query);
if (!$stock_stmt) {
    die("Error preparing stock query: " . $conn->error);
}

$params = array_fill(0, 12, $chart_year);
$params[] = $chart_year; // untuk po_data
$params[] = $chart_year; // untuk sales_data
$params[] = $initial_stock; // untuk stok awal tahun

$stock_stmt->bind_param(str_repeat('s', 15), ...$params);
if (!$stock_stmt->execute()) {
    error_log("Stock Query Error: " . $stock_stmt->error);
    die("Error executing stock query");
}
$stock_data = $stock_stmt->get_result();

// Simpan data untuk chart
$monthly_stock_values = [];
$monthly_stock_details = [];
$last_price = 0;

while ($stock = $stock_data->fetch_assoc()) {
    if ($stock['has_transaction'] == 1) {
        $monthly_stock_values[$stock['month']] = $stock['ending_stock_value'];
    } else {
        $monthly_stock_values[$stock['month']] = null;
    }

    $monthly_stock_details[$stock['month']] = [
        'ending_stock_qty' => $stock['ending_stock_qty'],
        'ending_stock_value' => $stock['ending_stock_value'],
        'avg_po_price' => $stock['avg_po_price'] > 0 ? $stock['avg_po_price'] : $last_price,
        'po_qty' => $stock['po_qty'],
        'sales_qty' => $stock['sales_qty'],
        'net_change' => $stock['net_qty_change'],
        'has_transaction' => $stock['has_transaction']
    ];
    $last_price = $stock['avg_po_price'] > 0 ? $stock['avg_po_price'] : $last_price;
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profit Dashboard - DPS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>

<body>
    <div class="admin-container">
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-4 flex-mobile-column page-header">
            <h2 class="page-title mb-3 mb-md-0">
                <i class="bi bi-graph-up"></i> Profit Dashboard
            </h2>
            <div class="header-actions">
                <a href="admin_dashboard.php" class="btn btn-secondary">
                    <i class="bi bi-arrow-left me-2"></i> Kembali
                </a>
            </div>
        </div>

        <a href="print_profit.php">
            <button type="" class="btn btn-primary mb-4">
                <i class="bi bi-download me-2"></i>Download Laporan Profit
            </button>
        </a>

        <!-- Filter Periode & Tahun -->
        <div class="card mb-6">
            <div class="card-header">
                <h5 class="card-title mb-0"><i class="bi bi-calendar-range me-2"></i>Filter Periode & Tahun</h5>
            </div>
            <div class="card-body">
                <!-- Form untuk Filter Statistik -->
                <form method="GET" class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Tanggal Mulai (Statistik)</label>
                        <input type="date" name="start_date" class="form-control"
                            value="<?= htmlspecialchars($stat_start_date) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Tanggal Selesai (Statistik)</label>
                        <input type="date" name="end_date" class="form-control"
                            value="<?= htmlspecialchars($stat_end_date) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Tahun Chart</label>
                        <select name="year" class="form-select">
                            <option value="2024" <?= $chart_year == '2024' ? 'selected' : '' ?>>2024</option>
                            <option value="2025" <?= $chart_year == '2025' ? 'selected' : '' ?>>2025</option>
                            <option value="2026" <?= $chart_year == '2026' ? 'selected' : '' ?>>2026</option>
                            <option value="2027" <?= $chart_year == '2027' ? 'selected' : '' ?>>2027</option>
                        </select>
                    </div>
                    <div class="col-md-12 mt-3">
                        <div class="d-flex justify-content-between">
                            <div>
                                <button type="submit" class="btn btn-primary me-2">
                                    <i class="bi bi-filter"></i> Terapkan Semua Filter
                                </button>
                                <a href="profit_dashboard.php" class="btn btn-outline-secondary">
                                    <i class="bi bi-arrow-clockwise"></i> Reset
                                </a>
                            </div>
                            <div class="text-end">
                                <small class="text-muted">
                                    <strong>Statistik:</strong> <?= date('d M Y', strtotime($stat_start_date)) ?> -
                                    <?= date('d M Y', strtotime($stat_end_date)) ?><br>
                                    <strong>Chart:</strong> Tahun <?= $chart_year ?>
                                </small>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Statistik Utama (BERDASARKAN FILTER TANGGAL) -->
        <div class="stats-grid mb-6">
            <div class="card net-revenue-card h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h6 class="card-title text-muted">Pendapatan Bersih</h6>
                            <h3 class="text-primary">Rp <?= number_format($total_profit['net_revenue'], 0, ',', '.') ?>
                            </h3>
                        </div>
                        <div class="stat-icon">
                            <i class="bi bi-currency-dollar text-primary fs-4"></i>
                        </div>
                    </div>
                    <small class="text-muted">
                        Periode: <?= date('d M Y', strtotime($stat_start_date)) ?> -
                        <?= date('d M Y', strtotime($stat_end_date)) ?><br>
                        <?= $total_profit['successful_orders'] ?> orders berhasil
                    </small>
                </div>
            </div>

            <div class="card purchase-card h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h6 class="card-title text-muted">Total Pembelian (PO)</h6>
                            <h3 class="text-warning">Rp
                                <?= number_format($total_profit['total_purchase'], 0, ',', '.') ?>
                            </h3>
                        </div>
                        <div class="stat-icon">
                            <i class="bi bi-cart-plus text-warning fs-4"></i>
                        </div>
                    </div>
                    <small class="text-muted">
                        Periode: <?= date('d M Y', strtotime($stat_start_date)) ?> -
                        <?= date('d M Y', strtotime($stat_end_date)) ?><br>
                        <?= $total_profit['total_po'] ?> purchase orders
                    </small>
                </div>
            </div>

            <div class="card profit-card h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h6 class="card-title text-muted">Estimasi Keuntungan Kotor</h6>
                            <h3
                                class="<?= $total_profit['estimated_gross_profit'] >= 0 ? 'profit-positive' : 'profit-negative' ?>">
                                Rp <?= number_format($total_profit['estimated_gross_profit'], 0, ',', '.') ?>
                            </h3>
                        </div>
                        <div class="stat-icon">
                            <i class="bi bi-graph-up-arrow text-success fs-4"></i>
                        </div>
                    </div>
                    <small class="text-muted">
                        Periode: <?= date('d M Y', strtotime($stat_start_date)) ?> -
                        <?= date('d M Y', strtotime($stat_end_date)) ?><br>
                        Pendapatan - Pembelian
                    </small>
                </div>
            </div>

            <div class="card stats-card h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <div>
                            <h6 class="card-title text-muted">Komponen Lainnya</h6>
                        </div>
                        <div class="stat-icon">
                            <i class="bi bi-percent text-info fs-4"></i>
                        </div>
                    </div>
                    <small class="text-muted">
                        PPN Terkumpul: Rp <?= number_format($total_profit['total_ppn_collected'], 0, ',', '.') ?><br>
                        Total Orders: <?= $total_profit['successful_orders'] ?><br>
                        Total PO: <?= $total_profit['total_po'] ?>
                    </small>
                </div>
            </div>
        </div>

        <!-- Chart Ringkasan Bulanan (BERDASARKAN TAHUN) -->
            <div class="chart-container mb-5">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            <i class="bi bi-bar-chart me-2"></i>Ringkasan Bulanan (Tahun <?= $chart_year ?>)
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="chart-info mb-3">
                            <small class="text-info">
                                <i class="bi bi-info-circle"></i>
                                <strong>Perhatian:</strong> Chart ini menampilkan data untuk <strong>Tahun
                                    <?= $chart_year ?></strong>.
                                Filter tanggal di atas hanya mempengaruhi statistik kartu, tidak mempengaruhi chart.    
                            </small>
                        </div>
                        <div class="chart-wrapper">
                            <canvas id="monthlyChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>


            <!-- Tabel Keuntungan dan Pembelian (BERDASARKAN FILTER TANGGAL) -->
            <div class="row">
                <div class="col-lg-6 mb-4">
                    <div class="card h-100">
                        <div class="card-header bg-success text-white">
                            <h5 class="card-title mb-0">
                                <i class="bi bi-cart-check me-2"></i>Keuntungan per Produk
                                <small class="fs-6">(<?= date('d M Y', strtotime($stat_start_date)) ?> -
                                    <?= date('d M Y', strtotime($stat_end_date)) ?>)</small>
                            </h5>
                        </div>
                        <div class="card-body">
                            <?php if (count($order_profits_data) > 0): ?>
                                <div class="table-responsive">
                                    <table class="table table-sm table-hover">
                                        <thead>
                                            <tr>
                                                <th>Produk</th>
                                                <th>Qty</th>
                                                <th>Harga Rata²</th>
                                                <th>Total</th>
                                                <th>Orders</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($order_profits_data as $product): ?>
                                                <tr>
                                                    <td><strong><?= htmlspecialchars($product['product_name']) ?></strong></td>
                                                    <td><?= number_format($product['total_qty'], 2) ?> kg</td>
                                                    <td>Rp <?= number_format($product['avg_sale_price'], 0, ',', '.') ?></td>
                                                    <td class="fw-bold text-success">
                                                        Rp <?= number_format($product['total_revenue'], 0, ',', '.') ?>
                                                    </td>
                                                    <td><span class="badge bg-primary"><?= $product['order_count'] ?></span>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                            <tr class="table-active fw-bold total-row">
                                                <td colspan="3"><strong>TOTAL</strong></td>
                                                <td class="text-success">Rp
                                                    <?= number_format($total_profit['net_revenue'], 0, ',', '.') ?>
                                                </td>
                                                <td><span
                                                        class="badge bg-dark"><?= $total_profit['successful_orders'] ?></span>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-4 text-muted">
                                    <i class="bi bi-cart-x display-4"></i>
                                    <p class="mt-3">Tidak ada data penjualan pada periode ini</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6 mb-4">
                    <div class="card h-100">
                        <div class="card-header bg-warning text-dark">
                            <h5 class="card-title mb-0">
                                <i class="bi bi-cart-plus me-2"></i>Pembelian per Produk
                                <small class="fs-6">(<?= date('d M Y', strtotime($stat_start_date)) ?> -
                                    <?= date('d M Y', strtotime($stat_end_date)) ?>)</small>
                            </h5>
                        </div>
                        <div class="card-body">
                            <?php if ($po_profits->num_rows > 0): ?>
                                <div class="table-responsive">
                                    <table class="table table-sm table-hover">
                                        <thead>
                                            <tr>
                                                <th>Produk</th>
                                                <th>Qty</th>
                                                <th>Harga Rata²</th>
                                                <th>Total</th>
                                                <th>PO</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $total_po_value = 0;
                                            $total_po_count = 0;
                                            $total_po_qty = 0;
                                            ?>
                                            <?php while ($product = $po_profits->fetch_assoc()): ?>
                                                <?php
                                                $total_po_value += $product['total_purchase_value'];
                                                $total_po_count += $product['po_count'];
                                                $total_po_qty += $product['total_qty'];
                                                ?>
                                                <tr>
                                                    <td><strong><?= htmlspecialchars($product['product_name']) ?></strong></td>
                                                    <td><?= number_format($product['total_qty'], 2) ?> kg</td>
                                                    <td>Rp <?= number_format($product['avg_purchase_price'], 0, ',', '.') ?>
                                                    </td>
                                                    <td class="fw-bold text-warning">
                                                        Rp <?= number_format($product['total_purchase_value'], 0, ',', '.') ?>
                                                    </td>
                                                    <td><span
                                                            class="badge bg-warning text-dark"><?= $product['po_count'] ?></span>
                                                    </td>
                                                </tr>
                                            <?php endwhile; ?>
                                            <tr class="table-active fw-bold total-row">
                                                <td colspan="2"><strong>TOTAL</strong></td>
                                                <td><strong></strong></td>
                                                <td class="text-warning"><strong>Rp
                                                        <?= number_format($total_po_value, 0, ',', '.') ?></strong></td>
                                                <td><span class="badge bg-dark"><?= $total_po_count ?></span></td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-4 text-muted">
                                    <i class="bi bi-cart-plus display-4"></i>
                                    <p class="mt-3">Tidak ada data pembelian pada periode ini</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Spacer sebelum Ringkasan Profitabilitas -->
            <div class="mt-5 mb-4">
                <hr class="border-secondary opacity-25">
            </div>

            <!-- Ringkasan Profitabilitas -->
            <div class="card">
                <div class="card-header bg-info text-white">
                    <h5 class="card-title mb-0">
                        <i class="bi bi-calculator me-2"></i>Ringkasan Profitabilitas
                        <small class="fs-6">(<?= date('d M Y', strtotime($stat_start_date)) ?> -
                            <?= date('d M Y', strtotime($stat_end_date)) ?>)</small>
                    </h5>
                </div>
                <div class="card-body">
                    <div class="row text-center">
                        <div class="col-md-3">
                            <h6>Margin Kotor</h6>
                            <h4
                                class="<?= $total_profit['gross_margin'] >= 0 ? 'profit-positive' : 'profit-negative' ?>">
                                <?= number_format($total_profit['gross_margin'], 1) ?>%
                            </h4>
                        </div>
                        <div class="col-md-3">
                            <h6>Rata² Order Value</h6>
                            <h4 class="text-primary">
                                Rp
                                <?= $total_profit['successful_orders'] > 0 ?
                                    number_format($total_profit['net_revenue'] / $total_profit['successful_orders'], 0, ',', '.') : 0 ?>
                            </h4>
                        </div>
                        <div class="col-md-3">
                            <h6>Rata² PO Value</h6>
                            <h4 class="text-warning">
                                Rp
                                <?= $total_profit['total_po'] > 0 ?
                                    number_format($total_profit['total_purchase'] / $total_profit['total_po'], 0, ',', '.') : 0 ?>
                            </h4>
                        </div>
                        <div class="col-md-3">
                            <h6>Efisiensi</h6>
                            <h4 class="text-success">
                                <?= $total_profit['total_purchase'] > 0 ?
                                    number_format(($total_profit['net_revenue'] / $total_profit['total_purchase']) * 100, 1) : 0 ?>%
                            </h4>
                        </div>
                    </div>
                </div>
            </div>
    </div>

    <script>
        // Data untuk chart (TAHUN <?= $chart_year ?>)
        const monthlyData = {
            labels: [
                <?php
                $months = [];
                $revenues = [];
                $purchases = [];
                $profits = [];
                $stock_values = [];

                $monthly_summary->data_seek(0);
                while ($month = $monthly_summary->fetch_assoc()) {
                    $month_label = date('M Y', mktime(0, 0, 0, $month['month'], 1, $month['year']));
                    $months[] = $month_label;
                    $revenues[] = $month['monthly_revenue'];
                    $purchases[] = $month['monthly_purchase'];
                    $profits[] = $month['monthly_revenue'] - $month['monthly_purchase'];

                    $stock_month = $month['month'];
                    $has_transaction = false;
                    $stock_value = null;

                    if (isset($monthly_stock_details[$stock_month])) {
                        $has_transaction = ($monthly_stock_details[$stock_month]['has_transaction'] == 1);
                        $stock_value = $has_transaction ? $monthly_stock_details[$stock_month]['ending_stock_value'] : null;
                    }

                    $stock_values[] = ($has_transaction && $stock_value > 0) ? $stock_value : null;
                }

                if (empty($months)) {
                    for ($i = 1; $i <= 12; $i++) {
                        $months[] = date('M Y', mktime(0, 0, 0, $i, 1, $chart_year));
                        $revenues[] = 0;
                        $purchases[] = 0;
                        $profits[] = 0;
                        $stock_values[] = null;
                    }
                }

                echo "'" . implode("','", $months) . "'";
                ?>
            ],
            revenue: [<?= implode(",", $revenues) ?>],
            purchase: [<?= implode(",", $purchases) ?>],
            profit: [<?= implode(",", $profits) ?>],
            stock_value: [<?= implode(",", $stock_values) ?>],
            stock_details: <?= json_encode($monthly_stock_details) ?>,
            initial_stock: <?= $initial_stock ?>,
            chart_year: '<?= $chart_year ?>'
        };

        // Inisialisasi chart
        const ctx = document.getElementById('monthlyChart').getContext('2d');
        const monthlyChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: monthlyData.labels,
                datasets: [
                    {
                        label: 'Pendapatan (Tahun ' + monthlyData.chart_year + ')',
                        data: monthlyData.revenue,
                        backgroundColor: 'rgba(54, 162, 235, 0.8)',
                        borderColor: 'rgba(54, 162, 235, 1)',
                        borderWidth: 1,
                        order: 4
                    },
                    {
                        label: 'Pembelian (PO) (Tahun ' + monthlyData.chart_year + ')',
                        data: monthlyData.purchase,
                        backgroundColor: 'rgba(255, 206, 86, 0.8)',
                        borderColor: 'rgba(255, 206, 86, 1)',
                        borderWidth: 1,
                        order: 3
                    },
                    {
                        label: 'Keuntungan (Tahun ' + monthlyData.chart_year + ')',
                        data: monthlyData.profit,
                        backgroundColor: 'rgba(40, 167, 69, 0.8)',
                        borderColor: 'rgba(40, 167, 69, 1)',
                        borderWidth: 1,
                        order: 2
                    },
                    {
                        label: 'Nilai Stok (Carry Forward)',
                        data: monthlyData.stock_value,
                        backgroundColor: 'rgba(255, 102, 102, 0.8)',
                        borderColor: 'rgba(255, 102, 102, 1)',
                        borderWidth: 2,
                        order: 1,
                        hidden: false
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function (value) {
                                return 'Rp ' + value.toLocaleString('id-ID');
                            }
                        },
                        title: {
                            display: true,
                            text: 'Nilai (Rupiah) - Tahun ' + monthlyData.chart_year
                        }
                    },
                    x: {
                        ticks: {
                            autoSkip: false,
                            maxRotation: 45,
                        }
                    }
                },
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: function (context) {
                                let label = context.dataset.label || '';
                                if (label) {
                                    label += ': ';
                                }

                                if (context.dataset.label === 'Nilai Stok (Carry Forward)') {
                                    if (context.parsed.y === null) {
                                        return null;
                                    }

                                    const monthIndex = context.dataIndex;
                                    const monthKey = monthIndex + 1;

                                    if (monthlyData.stock_details[monthKey]) {
                                        const stockDetail = monthlyData.stock_details[monthKey];
                                        label += 'Rp ' + context.parsed.y.toLocaleString('id-ID');
                                        label += ` (${stockDetail.ending_stock_qty.toLocaleString('id-ID')} kg)`;
                                    }
                                } else {
                                    label += 'Rp ' + context.parsed.y.toLocaleString('id-ID');
                                }

                                return label;
                            }
                        }
                    },
                    legend: {
                        onClick: function (e, legendItem) {
                            const index = legendItem.datasetIndex;
                            const ci = this.chart;
                            const meta = ci.getDatasetMeta(index);

                            meta.hidden = meta.hidden === null ? !ci.data.datasets[index].hidden : null;

                            ci.update();
                        }
                    }
                }
            }
        });
    </script>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>

<?php
// Tutup statement dengan aman
$stmt_po->close();
$stmt_order->close();
$revenue_stmt->close();
$purchase_stmt->close();
$monthly_stmt->close();
$stock_stmt->close();
?>	