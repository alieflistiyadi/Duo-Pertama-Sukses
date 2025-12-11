<?php
session_start();
include('../includes/config.php');
include('../includes/auth.php');

checkAuth();
checkLevel(['super_admin', 'admin']);

if (!isset($_GET['order_id'])) {
    die("
        <div style='padding: 50px; text-align: center; font-family: Arial;'>
            <h1 style='color: #dc3545;'>⚠️ Order ID Tidak Ditemukan</h1>
            <p>Silakan masukkan Order ID yang valid</p>
            <a href='../index.html' style='color: #007bff;'>Kembali ke Home</a>
        </div>
    ");
}

$order_id = intval($_GET['order_id']);
$sql = "SELECT 
            fo.*, 
            p.name as actual_product_name,
            p.description as product_description
        FROM frontend_orders fo
        LEFT JOIN products p ON fo.product_id = p.product_id
        WHERE fo.order_id = $order_id 
        LIMIT 1";

$result = $conn->query($sql);

if (!$result || $result->num_rows == 0) {
    die("
        <div style='padding: 50px; text-align: center; font-family: Arial;'>
            <h1 style='color: #dc3545;'>⚠️ Order ID Tidak Ditemukan</h1>
            <p>Order ID <strong>#$order_id</strong> tidak ditemukan dalam sistem.</p>
            <p>Pastikan Order ID yang dimasukkan sudah benar.</p>
            <a href='../index.html' style='color: #007bff; text-decoration: none;'>
                <i class='bi bi-house'></i> Kembali ke Home
            </a>
        </div>
    ");
}

$order = $result->fetch_assoc();

// Data tracking status 
$tracking_status = [
    'pending' => [
        'status' => 'Menunggu Konfirmasi',
        'description' => 'Pesanan telah diterima dan menunggu konfirmasi admin',
        'icon' => 'bi-clock',
        'color' => 'warning'
    ],
    'confirmed' => [
        'status' => 'Diproses',
        'description' => 'Pesanan telah dikonfirmasi dan sedang dipersiapkan',
        'icon' => 'bi-gear',
        'color' => 'info'
    ],
    'shipped' => [
        'status' => 'Dikirim',
        'description' => 'Pesanan sedang dalam pengiriman',
        'icon' => 'bi-truck',
        'color' => 'primary'
    ],
    'delivered' => [
        'status' => 'Selesai',
        'description' => 'Pesanan telah sampai ke tujuan',
        'icon' => 'bi-check-circle',
        'color' => 'success'
    ],
    'cancelled' => [
        'status' => 'Dibatalkan',
        'description' => 'Pesanan telah dibatalkan',
        'icon' => 'bi-x-circle',
        'color' => 'danger'
    ]
];

// Timeline events berdasarkan status aktual 
$timeline_events = [];

// Event 1: Pesanan Dibuat (selalu completed)
$timeline_events[] = [
    'date' => $order['created_at'],
    'title' => 'Pesanan Dibuat',
    'description' => 'Pesanan berhasil dibuat melalui website',
    'icon' => 'bi-cart-plus',
    'status' => 'completed'
];

// Event 2: Menunggu Pembayaran
$payment_status = 'completed';
if ($order['status'] == 'pending') {
    $payment_status = 'current';
} elseif (in_array($order['status'], ['cancelled'])) {
    $payment_status = 'pending';
}

$timeline_events[] = [
    'date' => $order['status'] == 'pending' ? '' : date('Y-m-d H:i:s', strtotime($order['created_at'] . ' + 1 hour')),
    'title' => 'Menunggu Konfirmasi',
    'description' => 'Pesanan menunggu konfirmasi dari admin',
    'icon' => 'bi-credit-card',
    'status' => $payment_status
];

// Event 3: Pesanan Diproses
$process_status = 'pending';
if (in_array($order['status'], ['confirmed', 'shipped', 'delivered'])) {
    $process_status = 'completed';
} elseif ($order['status'] == 'confirmed') {
    $process_status = 'current';
}

$timeline_events[] = [
    'date' => in_array($order['status'], ['confirmed', 'shipped', 'delivered']) ? date('Y-m-d H:i:s', strtotime($order['created_at'] . ' + 2 hours')) : '',
    'title' => 'Pesanan Diproses',
    'description' => 'Pesanan sedang dipersiapkan untuk pengiriman',
    'icon' => 'bi-gear',
    'status' => $process_status
];

// Event 4: Pesanan Dikirim
$shipped_status = 'pending';
if (in_array($order['status'], ['shipped', 'delivered'])) {
    $shipped_status = 'completed';
} elseif ($order['status'] == 'shipped') {
    $shipped_status = 'current';
}

$timeline_events[] = [
    'date' => in_array($order['status'], ['shipped', 'delivered']) ? date('Y-m-d H:i:s', strtotime($order['created_at'] . ' + 1 day')) : '',
    'title' => 'Pesanan Dikirim',
    'description' => 'Pesanan telah dikirim ke alamat tujuan',
    'icon' => 'bi-truck',
    'status' => $shipped_status
];

// Event 5: Pesanan Selesai
$delivered_status = 'pending';
if ($order['status'] == 'delivered') {
    $delivered_status = 'completed';
}

$timeline_events[] = [
    'date' => $order['status'] == 'delivered' ? date('Y-m-d H:i:s', strtotime($order['created_at'] . ' + 2 days')) : '',
    'title' => 'Pesanan Selesai',
    'description' => 'Pesanan telah sampai ke tujuan',
    'icon' => 'bi-check-circle',
    'status' => $delivered_status
];

// Filter hanya events yang relevan untuk status cancelled
if ($order['status'] == 'cancelled') {
    $timeline_events = array_slice($timeline_events, 0, 2); // Hanya tampilkan 2 event pertama
    // Tambahkan event cancelled
    $timeline_events[] = [
        'date' => date('Y-m-d H:i:s', strtotime($order['created_at'] . ' + 1 hour')),
        'title' => 'Pesanan Dibatalkan',
        'description' => 'Pesanan telah dibatalkan oleh sistem',
        'icon' => 'bi-x-circle',
        'status' => 'completed'
    ];
}

// Hitung harga
$subtotal = $order['quantity'] * $order['unit_price'];
$ppn_amount = $order['ppn_amount'] ?? 0;
$markup_amount = $order['markup_amount'] ?? 0;
$total_amount = $order['total_amount'] ?? ($subtotal + $ppn_amount + $markup_amount);
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lacak Pesanan #<?= $order['order_id'] ?> - Duo Pertama Sukses</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/admin.css">

</head>

<body>
    <div class="container py-4">
        <!-- Header -->
        <div class="card tracking-card mb-4">
            <div class="card-body">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <h1 class="h4 mb-2">
                            <i class="bi bi-truck text-primary"></i>
                            Lacak Pesanan
                        </h1>
                        <p class="mb-0 text-muted">
                            <strong>Order ID: #<?= $order['order_id'] ?></strong> |
                            Tanggal: <?= date('d M Y', strtotime($order['created_at'])) ?>
                        </p>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <?php if (isset($tracking_status[$order['status']])): ?>
                            <span class="badge bg-<?= $tracking_status[$order['status']]['color'] ?> fs-6 p-2">
                                <i class="bi <?= $tracking_status[$order['status']]['icon'] ?>"></i>
                                <?= $tracking_status[$order['status']]['status'] ?>
                            </span>
                        <?php else: ?>
                            <span class="badge bg-secondary fs-6 p-2">
                                <i class="bi bi-question-circle"></i>
                                Status Tidak Dikenal
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Progress Tracking -->
            <div class="col-lg-8">
                <!-- Status -->
                <div class="card tracking-card mb-4">
                    <?php if (isset($tracking_status[$order['status']])): ?>
                        <div class="card-header bg-<?= $tracking_status[$order['status']]['color'] ?> text-white">
                            <h5 class="card-title mb-0">
                                <i class="bi <?= $tracking_status[$order['status']]['icon'] ?>"></i>
                                Status Saat Ini
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="alert alert-<?= $tracking_status[$order['status']]['color'] ?> mb-0">
                                <h6 class="alert-heading"><?= $tracking_status[$order['status']]['status'] ?></h6>
                                <p class="mb-0"><?= $tracking_status[$order['status']]['description'] ?></p>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="card-header bg-secondary text-white">
                            <h5 class="card-title mb-0">
                                <i class="bi bi-question-circle"></i>
                                Status Tidak Dikenal
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="alert alert-secondary mb-0">
                                <h6 class="alert-heading">Status Tidak Dikenal</h6>
                                <p class="mb-0">Status pesanan tidak dapat dikenali.</p>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Timeline Progress -->
                <div class="card tracking-card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            <i class="bi bi-list-check text-primary"></i>
                            Progress Pesanan
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="timeline">
                            <?php if (!empty($timeline_events)): ?>
                                <?php foreach ($timeline_events as $event): ?>
                                    <div class="timeline-item <?= $event['status'] ?>">
                                        <div class="card mb-3 border-0 shadow-sm">
                                            <div class="card-body">
                                                <div class="row align-items-center">
                                                    <div class="col-auto">
                                                        <i class="bi <?= $event['icon'] ?> fs-4 text-<?=
                                                               $event['status'] == 'completed' ? 'success' :
                                                               ($event['status'] == 'current' ? 'primary' : 'secondary')
                                                               ?>"></i>
                                                    </div>
                                                    <div class="col">
                                                        <h6 class="card-title mb-1"><?= $event['title'] ?></h6>
                                                        <p class="card-text text-muted mb-1"><?= $event['description'] ?></p>
                                                        <?php if (!empty($event['date'])): ?>
                                                            <small class="text-muted">
                                                                <i class="bi bi-clock"></i>
                                                                <?= date('d M Y H:i', strtotime($event['date'])) ?>
                                                            </small>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="col-auto">
                                                        <span class="badge bg-<?=
                                                            $event['status'] == 'completed' ? 'success' :
                                                            ($event['status'] == 'current' ? 'primary' : 'secondary')
                                                            ?>">
                                                            <?= $event['status'] == 'completed' ? 'Selesai' :
                                                                ($event['status'] == 'current' ? 'Sedang Berlangsung' : 'Menunggu') ?>
                                                        </span>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="text-center py-4">
                                    <i class="bi bi-info-circle display-4 text-muted"></i>
                                    <p class="text-muted mt-3">Tidak ada data progress untuk pesanan ini.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Informasi Pesanan -->
            <div class="col-lg-4 mt-4 mt-lg-0">
                <!-- Informasi Produk -->
                <div class="card tracking-card mb-4">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            <i class="bi bi-box-seam text-primary"></i>
                            Detail Produk
                        </h5>
                    </div>

                    <div class="card-body">

                        <!-- Foto + nama produk -->
                        <div class="d-flex align-items-center mb-3">
                            <?php
                            $product_image = "assets/img/produk/biji plastik hitam.jpg";
                            if (stripos($order['product_name'], 'ABS') !== false) {
                                $product_image = "assets/img/produk/biji plastik abs hitam.jpg";
                            } elseif (stripos($order['product_name'], 'PE') !== false || stripos($order['product_name'], 'LDPE') !== false) {
                                $product_image = "assets/img/produk/biji plastik pe bening.jpg";
                            }
                            ?>
                            <img src="../<?= $product_image ?>" alt="<?= htmlspecialchars($order['product_name']) ?>"
                                class="product-image me-3">

                            <div>
                                <h6 class="mb-1"><?= htmlspecialchars($order['product_name']) ?></h6>
                                <p class="text-muted mb-0 small">
                                    <?= htmlspecialchars($order['product_description'] ?? 'Biji Plastik Premium') ?>
                                </p>
                            </div>
                        </div>

                        <!-- TABLE RESPONSIVE FIX -->
                        <div class="table-responsive">
                            <table class="table table-sm table-borderless mb-0">
                                <tr>
                                    <td><strong>Jumlah:</strong></td>
                                    <td class="text-end"><?= number_format($order['quantity'], 2) ?> kg</td>
                                </tr>
                                <tr>
                                    <td><strong>Harga Satuan:</strong></td>
                                    <td class="text-end">Rp <?= number_format($order['unit_price'], 0, ',', '.') ?>/kg
                                    </td>
                                </tr>
                                <tr>
                                    <td><strong>Subtotal:</strong></td>
                                    <td class="text-end">Rp <?= number_format($subtotal, 0, ',', '.') ?></td>
                                </tr>

                                <?php if ($ppn_amount > 0): ?>
                                    <tr>
                                        <td><strong>PPN (11%):</strong></td>
                                        <td class="text-end">Rp <?= number_format($ppn_amount, 0, ',', '.') ?></td>
                                    </tr>
                                <?php endif; ?>

                                <?php if ($markup_amount > 0): ?>
                                    <tr>
                                        <td><strong>Markup:</strong></td>
                                        <td class="text-end">Rp <?= number_format($markup_amount, 0, ',', '.') ?></td>
                                    </tr>
                                <?php endif; ?>

                                <tr class="table-primary">
                                    <td><strong>Total:</strong></td>
                                    <td class="text-end">
                                        <strong>Rp <?= number_format($total_amount, 0, ',', '.') ?></strong>
                                    </td>
                                </tr>
                            </table>
                        </div>

                    </div>
                </div>
                <!-- Informasi Pengiriman -->
                <div class="card tracking-card mb-4">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            <i class="bi bi-geo-alt text-primary"></i>
                            Alamat Pengiriman
                        </h5>
                    </div>
                    <div class="card-body">
                        <h6><?= htmlspecialchars($order['customer_name']) ?></h6>
                        <p class="mb-2 text-muted small"><?= htmlspecialchars($order['customer_address']) ?></p>
                        <div class="contact-box">
                            <p class="mb-1 small">
                                <i class="bi bi-telephone text-primary"></i>
                                <strong><?= htmlspecialchars($order['customer_phone']) ?></strong>
                            </p>
                            <?php if (!empty($order['customer_email'])): ?>
                                <p class="mb-0 small">
                                    <i class="bi bi-envelope text-primary"></i>
                                    <?= htmlspecialchars($order['customer_email']) ?>
                                </p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>


                <div class="card tracking-card">
                    <div class="card-body text-center">
                        <a href="invoice_order.php?order_id=<?= $order['order_id'] ?>"
                            class="btn btn-outline-primary w-100 mb-2" target="_blank">
                            <i class="bi bi-receipt"></i> Lihat Invoice
                        </a>
                        <a href="https://wa.me/6282112914079?text=Halo Admin Duo Pertama Sukses,%0A%0ASaya ingin bertanya tentang pesanan saya:%0AOrder ID: #<?= $order['order_id'] ?>%0ANama: <?= urlencode($order['customer_name']) ?>%0AProduk: <?= urlencode($order['product_name']) ?>"
                            class="btn btn-success w-100" target="_blank">
                            <i class="bi bi-whatsapp"></i> Hubungi via WhatsApp
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>