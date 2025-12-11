<?php
include('../includes/config.php');
session_start();
include('../includes/auth.php');

checkAuth();
checkLevel(['super_admin', 'admin']); 

// mengambil parameter order id
if (!isset($_GET['order_id'])) {
  die("⚠️ Order ID tidak ditemukan.");
}

$order_id = intval($_GET['order_id']);

// Ambil data dari frontend_orders 
$sql = "SELECT * FROM frontend_orders WHERE order_id = $order_id LIMIT 1";
$result = $conn->query($sql);

if (!$result || $result->num_rows == 0) {
  die("⚠️ Data order tidak ditemukan.");
}

$order = $result->fetch_assoc();

// Hitung subtotal otomatis jika tidak ada di tabel 
$subtotal = $order['quantity'] * $order['unit_price'];

// Hitung PPN berdasarkan jenis PPN 
$ppn_type = $order['ppn_type'] ?? 'no_ppn';
$ppn = $order['ppn_amount'] ?? 0;

if ($ppn_type == 'ppn' && $ppn == 0) {
  $ppn = $subtotal * 0.11;
}

// Hitung markup berdasarkan payment terms
$payment_terms = $order['payment_terms'] ?? 'cash_immediate';
$markup_percentage = $order['markup_percentage'] ?? 0;
$markup_amount = $order['markup_amount'] ?? 0;

if ($markup_amount == 0 && $markup_percentage > 0) {
  $markup_amount = $subtotal * $markup_percentage;
}

$total = $subtotal + $ppn + $markup_amount;

// Format payment terms 
$payment_terms_display = [
  'cash_immediate' => 'Cash Langsung',
  'cash_7' => '7 Hari',
  'cash_15' => '15 Hari',
  'cash_30' => '30 Hari',
  'cash_45' => '45 Hari'
][$payment_terms] ?? 'Cash Langsung';

// Hitung tanggal jatuh tempo
$order_date = !empty($order['order_date']) ? $order['order_date'] : $order['created_at'];
$due_days = str_replace('cash_', '', $payment_terms);
if ($due_days == 'immediate') {
  $due_date = date('d F Y', strtotime($order_date));
} else {
  $due_date = date('d F Y', strtotime($order_date . ' + ' . $due_days . ' days'));
}

// Format tanggal order 
$order_date_formatted = date('d F Y', strtotime($order_date));
?>

<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <title>Invoice <?= htmlspecialchars('DPS/INV/' . date('Y') . '/' . str_pad($order['order_id'], 3, '0', STR_PAD_LEFT)) ?></title>
  <link rel="stylesheet" href="../assets/css/admin.css">
</head>

<body class="invoice-body">
  <div class="invoice-container">
    <header class="invoice-header">
      <!--logo & info perusahaan -->
      <div class="company-header">
        <img src="../assets/img/dps-logo.png" alt="DPS Logo" />
        <div class="company-text">
          <h2>CV. Duo Pertama Sukses</h2>
          <p>Krajan, Desa/Kelurahan Sukapura, Kec. Rawamerta,</p>
          <p>Kab. Karawang, Provinsi Jawa Barat, 41382, Indonesia</p>
          <p>Email: cvduopertamasukses@gmail.com</p>
        </div>
      </div>

      <div class="invoice-title">
        <h1>INVOICE</h1>
        <p>No: <strong><?= htmlspecialchars('DPS/INV/' . date('Y') . '/' . str_pad($order['order_id'], 3, '0', STR_PAD_LEFT)) ?></strong></p>
        <p>Date: <strong><?= $order_date_formatted ?></strong></p>
      </div>
    </header>

    <section class="invoice-metadata">
      <div class="metadata-section">
        <h3>Bill From</h3>
        <p><strong>CV. Duo Pertama Sukses</strong></p>
        <p>Jl. Industri Raya No. 12, Cikarang, Bekasi</p>
        <p>Email: finance@duopertamasukses.com</p>
        <p>Phone: +62 21 555 8909</p>
      </div>

      <div class="metadata-section">
        <h3>Bill To</h3>
        <p><strong><?= htmlspecialchars($order['customer_name'] ?? '-') ?></strong></p>
        <p><?= htmlspecialchars($order['customer_address'] ?? '-') ?></p>
        <p>Email: <?= htmlspecialchars($order['customer_email'] ?? '-') ?></p>
        <p>Phone: <?= htmlspecialchars($order['customer_phone'] ?? '-') ?></p>
      </div>
    </section>
    <br>

    <table class="invoice-table">
      <thead>
        <tr>
          <th>No</th>
          <th>Product</th>
          <th>Quantity</th>
          <th>Unit Price (Rp)</th>
          <th>Total (Rp)</th>
        </tr>
      </thead>
      <tbody>
        <tr>
          <td>1</td>
          <td><?= htmlspecialchars($order['product_name']) ?></td>
          <td><?= htmlspecialchars($order['quantity']) ?> kg</td>
          <td><?= number_format($order['unit_price'], 0, ',', '.') ?></td>
          <td><?= number_format($subtotal, 0, ',', '.') ?></td>
        </tr>
      </tbody>
    </table>

    <div class="invoice-totals">
      <table>
        <tr>
          <td class="label">Subtotal</td>
          <td class="value">Rp <?= number_format($subtotal, 2, ',', '.') ?></td>
        </tr>
        <?php if ($ppn > 0): ?>
        <tr>
          <td class="label">PPN (11%)</td>
          <td class="value">Rp <?= number_format($ppn, 2, ',', '.') ?></td>
        </tr>
        <?php endif; ?>
        <?php if ($markup_amount > 0): ?>
          <tr>
            <td class="label">Markup (<?= number_format($markup_percentage * 100, 0) ?>%)</td>
            <td class="value">Rp <?= number_format($markup_amount, 2, ',', '.') ?></td>
          </tr>
        <?php endif; ?>
        <tr>
          <td class="label"><strong>Total Amount</strong></td>
          <td class="value"><strong>Rp <?= number_format($total, 2, ',', '.') ?></strong></td>
        </tr>
      </table>
    </div>

    <div class="invoice-notes">
      <p><strong>Note:</strong></p>
      <p>
        Payment term di lakukan
        <strong>
          <?= $payment_terms == 'cash_immediate' ? 'segera' : str_replace('cash_', '', $payment_terms) . ' hari' ?>
        </strong>
        setelah tanggal invoice.
      </p>
      <?php if ($ppn > 0): ?>
        <p><strong>Invoice ini sudah termasuk PPN 11%.</strong></p>
      <?php else: ?>
        <p><strong>Invoice ini tidak termasuk PPN.</strong></p>
      <?php endif; ?>

      <p><strong>Rekening Pembayaran:</strong></p>
      <p>
        Silakan transfer ke rekening berikut:<br>
        <strong>Bank BCA – 123 456 7890 a.n. CV DuoPertamaSukses</strong>
      </p>

      <p><strong>Tanggal Jatuh Tempo:</strong> <?= $due_date ?></p>
    </div>

    <footer class="invoice-footer">
        <p>Dokumen ini dibuat otomatis dan tidak memerlukan tanda tangan basah.</p>
      <p>&copy; <?= date('Y') ?> DuoPertamaSukses. All Rights Reserved.</p>
    </footer>
  </div>
  
    
  <script>
    window.onload = function() {
        // Auto-print jika diperlukan (opsional)
        // window.print();
    };
  </script>
</body>
</html>