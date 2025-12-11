<?php
session_start();
include('../includes/config.php');
include('../includes/auth.php');

checkAuth();
checkLevel(['super_admin', 'admin']); 

if (!isset($_GET['po_id'])) {
    die("⚠️ Purchase Order ID tidak ditemukan.");
}

$po_id = intval($_GET['po_id']);

// Ambil data dari purchase_orders
$sql = "SELECT * FROM purchase_orders WHERE po_id = $po_id LIMIT 1";
$result = $conn->query($sql);
if (!$result || $result->num_rows == 0) {
    die("⚠️ Data Purchase Order tidak ditemukan.");
}

$po = $result->fetch_assoc();

// Ambil Data item 
$items = $conn->query("
SELECT i.*, 
       COALESCE(p.name, i.description, 'Tidak ada deskripsi') AS product_name
FROM purchase_order_items i
LEFT JOIN products p ON i.product_id = p.product_id
WHERE i.po_id = $po_id
");

// Hitung total 
$subtotal = $po['subtotal'] ?? 0;
$ppn = $po['ppn'] ?? ($subtotal * 0.11);
$total = $po['total'] ?? ($subtotal + $ppn);

?>

<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title>Invoice <?= htmlspecialchars($po['order_no']) ?></title>
  <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body class="invoice-body">
  <div class="invoice-container">
    <header class="invoice-header">
      <!-- logo & info perusahaan -->
      <div class="company-header">
        <img src="../assets/img/dps-logo.png" alt="DPS Logo" />
        <div class="company-text">
          <h2>CV. Duo Pertama Sukses</h2>
          <p>Jl. Industri Raya No. 12, Cikarang, Indonesia</p>
          <p>Email: info@duopertamasukses.com</p>
        </div>
      </div>

      <!-- Nomor & tanggal invoice -->
      <div class="invoice-title">
        <h1>INVOICE</h1>
        <p>No: <strong><?= htmlspecialchars('DPS/INV/' . date('Y') . '/' . str_pad($po['po_id'], 3, '0', STR_PAD_LEFT)) ?></strong></p>
        <p>Date: <strong><?= date('d F Y', strtotime($po['order_date'])) ?></strong></p>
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
        <p><strong><?= htmlspecialchars($po['to_name'] ?? '-') ?></strong></p>
        <p><?= htmlspecialchars($po['address'] ?? '-') ?></p>
      </div>
    </section>

    <table class="invoice-table">
      <thead>
        <tr>
          <th>No</th>
          <th>Description</th>
          <th>Satuan</th>
          <th>Quantity</th>
          <th>Unit Price (Rp)</th>
          <th>Total (Rp)</th>
        </tr>
      </thead>
      <tbody>
        <?php
        $no = 1;
        if ($items && $items->num_rows > 0) {
          while ($item = $items->fetch_assoc()):
        ?>
          <tr>
            <td><?= $no++ ?></td>
            <td><?= htmlspecialchars($item['product_name']) ?></td>
            <td><?= htmlspecialchars($item['satuan']) ?></td>
            <td><?= htmlspecialchars($item['qty']) ?></td>
            <td><?= number_format($item['price'], 0, ',', '.') ?></td>
            <td><?= number_format($item['amount'], 0, ',', '.') ?></td>
          </tr>
        <?php
          endwhile;
        } else {
          echo "<tr><td colspan='6' class='text-center'>Tidak ada item dalam Purchase Order ini</td></tr>";
        }
        ?>
      </tbody>
    </table>

    <div class="invoice-totals">
      <table>
        <tr>
          <td class="label">Subtotal</td>
          <td class="value">Rp <?= number_format($subtotal, 2, ',', '.') ?></td>
        </tr>
        <tr>
          <td class="label">PPN (11%)</td>
          <td class="value">Rp <?= number_format($ppn, 2, ',', '.') ?></td>
        </tr>
        <tr>
          <td class="label"><strong>Total</strong></td>
          <td class="value"><strong>Rp <?= number_format($total, 2, ',', '.') ?></strong></td>
        </tr>
      </table>
    </div>

    <div class="invoice-notes">
      <p><strong>Payment Terms:</strong></p>
      <p>Payment is due within <strong>7 (seven) days</strong> from the date of invoice.<br>
      Late payment may result in additional administrative fees.</p>
      <p>
        Please make payment to:<br>
        <strong>Bank BCA – Account No. 123 456 7890<br>
        a.n. PT DuoPertamaSukses</strong>
      </p>
    </div>

    <footer class="invoice-footer">
      <p>This document was generated electronically and does not require a physical signature.</p>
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