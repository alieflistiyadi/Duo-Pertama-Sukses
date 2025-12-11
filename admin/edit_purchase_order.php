<?php
session_start();
include('../includes/config.php');
include('../includes/auth.php');
include_once('../includes/stock_function.php'); 
include('../includes/navigation.php');

checkAuth();
checkLevel(['super_admin', 'staff']); // Hanya staff dan super_admin yang bisa edit

renderNavigation('edit_po');

if (!isset($_GET['po_id']) || empty($_GET['po_id'])) {
    die("⚠️ Error: ID Purchase Order tidak ditemukan. <a href='purchase_order.php'>Kembali</a>");
}

$po_id = intval($_GET['po_id']);

// Data Utama PO
$result = $conn->query("SELECT * FROM purchase_orders WHERE po_id = $po_id");
if (!$result || $result->num_rows == 0) {
    die("⚠️ Data PO tidak ditemukan. <a href='purchase_order.php'>Kembali</a>");
}
$po = $result->fetch_assoc();

// Data Item
$items = $conn->query("SELECT * FROM purchase_order_items WHERE po_id = $po_id")->fetch_all(MYSQLI_ASSOC);

$errors = [];
$success = null;

if (isset($_POST['submit'])) {
      $order_no = $conn->real_escape_string(trim($_POST['order_no'] ?? ''));
      $order_date = $conn->real_escape_string(trim($_POST['order_date'] ?? ''));
      $to_name = $conn->real_escape_string(trim($_POST['to_name'] ?? ''));
      $address = $conn->real_escape_string(trim($_POST['address'] ?? ''));

      $desc = $_POST['description'] ?? [];
      $satuan = $_POST['satuan'] ?? [];
      $qty = $_POST['qty'] ?? [];
      $price = $_POST['price'] ?? [];

      // Validasi Awal
      if (trim($to_name) === '') $errors[] = "Nama penerima wajib diisi.";
      if (trim($address) === '') $errors[] = "Alamat wajib diisi.";
      if (trim($order_date) === '') $errors[] = "Tanggal PO wajib diisi.";

      $valid_items = 0;
      foreach ($desc as $k => $d) {
          $d = trim($d);
          $q = floatval($qty[$k] ?? 0);
          $p = floatval($price[$k] ?? 0);
          if ($d && $q > 0 && $p > 0) $valid_items++;
      }

      if ($valid_items === 0) {
          $errors[] = "Minimal 1 barang harus diisi lengkap.";
      }

      if (empty($errors)) {
          $old_items = $conn->query("SELECT * FROM purchase_order_items WHERE po_id = $po_id")->fetch_all(MYSQLI_ASSOC);
          $conn->begin_transaction();

          try {
              // Hitung total baru
              $subtotal = 0;
              foreach ($qty as $i => $q) {
                  $subtotal += floatval($q) * floatval($price[$i]);
              }
              $ppn = $subtotal * 0.11;
              $total = $subtotal + $ppn;

              // Update header
              $conn->query("UPDATE purchase_orders SET
                  order_no='$order_no',
                  order_date='$order_date',
                  to_name='$to_name',
                  address='$address',
                  subtotal='$subtotal',
                  ppn='$ppn',
                  total='$total'
                  WHERE po_id=$po_id
              ");

              // Mapping lama untuk deteksi perubahan
              $old_map = [];
              foreach ($old_items as $oi) {
                  $old_map[$oi['description']] = $oi;
              }

              // Hapus semua item lama
              $conn->query("DELETE FROM purchase_order_items WHERE po_id=$po_id");

              // Tambah item baru & Validasi stok dengan product_id 
              foreach ($desc as $i => $d) {
                  $d = trim($d);
                  if (!$d) continue;

                  $s = $conn->real_escape_string(trim($satuan[$i]));
                  $q = floatval($qty[$i]);
                  $p = floatval($price[$i]);
                  $amount = $q * $p;

                  // Cari atau buat produk dengan product_id
                  $check = $conn->query("SELECT product_id FROM products WHERE LOWER(name)=LOWER('$d') LIMIT 1");
                  if ($check && $check->num_rows > 0) {
                      $product = $check->fetch_assoc();
                      $product_id = $product['product_id'];
                      
                      // Update harga produk jika berubah
                      $conn->query("UPDATE products SET price = $p WHERE product_id = $product_id");
                  } else {
                      $conn->query("INSERT INTO products (name, description, price, stock) VALUES ('$d','$d','$p', 0)");
                      $product_id = $conn->insert_id;
                  }

                  // Tambahkan item baru dengan product_id
                  $conn->query("INSERT INTO purchase_order_items (po_id, product_id, description, satuan, qty, price, amount)
                                VALUES ('$po_id','$product_id','$d','$s','$q','$p','$amount')");

                  // Hitung Selisih Qty Lama dengan Qty baru
                  $old_qty = isset($old_map[$d]) ? floatval($old_map[$d]['qty']) : 0;
                  $diff = $q - $old_qty;

                  if ($diff != 0 && function_exists('updateStock')) {
                      updateStock(
                          $product_id,
                          $diff > 0 ? 'IN' : 'OUT',
                          abs($diff),
                          'purchase_orders',
                          $po_id,
                          'Perubahan Qty pada Edit PO ' . $order_no
                      );
                  }
              }

              $conn->commit();

              echo "<script>
                  alert('✅ PO berhasil diupdate. Stok dan laporan stok ikut diperbarui!');
                  window.location='purchase_order.php';
              </script>";
              exit;

          } catch (Exception $e) {
              $conn->rollback();
              $errors[] = "Gagal update PO: " . $e->getMessage();
          }
      }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>✏️ Edit Purchase Order - DPS</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
<link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>

<div class="admin-container">
    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-mobile-column page-header">
        <h2 class="page-title mb-3 mb-md-0">
            <i class="bi bi-pencil-square"></i> Edit Purchase Order
        </h2>
        <div class="header-actions">
            <a href="purchase_order.php" class="btn btn-secondary">
                <i class="bi bi-arrow-left me-2"></i> Kembali ke Daftar PO
            </a>
        </div>
    </div>

    <div class="alert alert-info">
        <i class="bi bi-info-circle me-2"></i>
        <strong>Perhatian:</strong> Mengedit PO akan menyesuaikan stok produk secara otomatis.
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <h6><i class="bi bi-exclamation-triangle"></i> Validasi Gagal</h6>
            <ul class="mb-0">
            <?php foreach ($errors as $err): ?>
                <li><?= htmlspecialchars($err) ?></li>
            <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" id="poForm">
        <!-- Informasi PO -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="card-title mb-0"><i class="bi bi-file-text me-2"></i>Informasi PO</h5>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label"><strong>No. Order</strong></label>
                        <input type="text" name="order_no" class="form-control" value="<?= htmlspecialchars($po['order_no']) ?>" readonly>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label required"><strong>Tanggal</strong></label>
                        <input type="date" name="order_date" class="form-control" value="<?= htmlspecialchars($po['order_date']) ?>" required>
                    </div>
                </div>

                <div class="row g-3 mt-2">
                    <div class="col-12">
                        <label class="form-label required"><strong>Nama Penerima</strong></label>
                        <input type="text" name="to_name" class="form-control" value="<?= htmlspecialchars($po['to_name']) ?>" required>
                    </div>
                </div>

                <div class="row g-3 mt-2">
                    <div class="col-12">
                        <label class="form-label required"><strong>Alamat</strong></label>
                        <textarea name="address" class="form-control" rows="2" required><?= htmlspecialchars($po['address']) ?></textarea>
                    </div>
                </div>
            </div>
        </div>

        <!-- Daftar Barang -->
        <div class="card">
            <div class="card-header">
                <h5 class="card-title mb-0"><i class="bi bi-list-ul me-2"></i>Daftar Barang</h5>
            </div>
            <div class="card-body">
                <!-- Mobile table hint -->
                <div class="mobile-table-hint">
                    <i class="bi bi-arrow-left-right"></i>
                    Geser ke samping untuk melihat semua kolom
                </div>
                
                <div class="table-responsive">
                    <div class="table-scroll-container">
                        <table id="itemTable" class="table table-bordered table-striped align-middle">
                            <thead class="table-light text-center">
                                <tr>
                                    <th style="width: 5%">No</th>
                                    <th style="width: 25%">Deskripsi *</th>
                                    <th style="width: 10%">Satuan *</th>
                                    <th style="width: 10%">Qty *</th>
                                    <th style="width: 15%">Harga *</th>
                                    <th style="width: 15%">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $no = 1; 
                                $old_desc = $_POST['description'] ?? array_column($items, 'description');
                                $old_satuan = $_POST['satuan'] ?? array_column($items, 'satuan');
                                $old_qty = $_POST['qty'] ?? array_column($items, 'qty');
                                $old_price = $_POST['price'] ?? array_column($items, 'price');
                                
                                $rows = max(count($old_desc), count($items));
                                for ($i = 0; $i < $rows; $i++):
                                    $descVal = htmlspecialchars($old_desc[$i] ?? '');
                                    $satVal = htmlspecialchars($old_satuan[$i] ?? 'KG');
                                    $qtyVal = htmlspecialchars($old_qty[$i] ?? '');
                                    $priceVal = htmlspecialchars($old_price[$i] ?? '');
                                    $amountVal = ($qtyVal !== '' && $priceVal !== '') ? number_format(floatval($qtyVal) * floatval($priceVal), 2, '.', '') : '';
                                ?>
                                <tr>
                                    <td class="text-center"><?= $i + 1 ?></td>
                                    <td><input type="text" name="description[]" class="form-control" value="<?= $descVal ?>" placeholder="Nama barang"></td>
                                    <td><input type="text" name="satuan[]" class="form-control" value="<?= $satVal ?>" placeholder="KG"></td>
                                    <td><input type="number" name="qty[]" class="form-control qty" value="<?= $qtyVal ?>" step="0.01" min="0" placeholder="0.00"></td>
                                    <td><input type="number" name="price[]" class="form-control price" value="<?= $priceVal ?>" step="0.01" min="0" placeholder="0.00"></td>
                                    <td><input type="number" class="form-control amount" value="<?= $amountVal ?>" readonly></td>
                                </tr>
                                <?php endfor; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="alert alert-warning mt-3">
                    <small>
                        <i class="bi bi-info-circle"></i> 
                        <strong>Perhatian:</strong> Semua field bertanda (*) wajib diisi. 
                        Jika satu field diisi, maka semua field dalam baris tersebut harus lengkap.
                    </small>
                </div>

                <!-- Summary -->
                <div class="row mt-3">
                    <div class="col-12 col-md-6 offset-md-6">
                        <div class="mb-2">
                            <label class="form-label"><strong>Subtotal</strong></label>
                            <input type="number" id="subtotal" class="form-control" value="<?= htmlspecialchars($po['subtotal']) ?>" readonly>
                        </div>
                        <div class="mb-2">
                            <label class="form-label"><strong>PPN (11%)</strong></label>
                            <input type="number" id="ppn" class="form-control" value="<?= htmlspecialchars($po['ppn']) ?>" readonly>
                        </div>
                        <div class="mb-2">
                            <label class="form-label"><strong>Total</strong></label>
                            <input type="number" id="total" class="form-control" value="<?= htmlspecialchars($po['total']) ?>" readonly>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="d-flex justify-content-end gap-2 mt-4 flex-mobile-column">
            <a href="purchase_order.php" class="btn btn-secondary mb-2 mb-md-0">
                <i class="bi bi-x-circle me-2"></i> Batal
            </a>
            <button type="submit" name="submit" class="btn btn-primary">
                <i class="bi bi-check-circle me-2"></i> Simpan Perubahan
            </button>
        </div>
    </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
  document.getElementById('poForm').addEventListener('submit', function(e) {
      const errors = [];
      
      // Validasi manual seperti sebelumnya...
      const toName = document.querySelector('input[name="to_name"]').value.trim();
      const address = document.querySelector('textarea[name="address"]').value.trim();
      const orderDate = document.querySelector('input[name="order_date"]').value.trim();
      
      if (!toName) errors.push('Nama penerima harus diisi');
      if (!address) errors.push('Alamat harus diisi');
      if (!orderDate) errors.push('Tanggal PO harus diisi');
      
      let hasValidItem = false;
      document.querySelectorAll('#itemTable tbody tr').forEach((row, index) => {
          const description = row.querySelector('input[name="description[]"]').value.trim();
          const satuan = row.querySelector('input[name="satuan[]"]').value.trim();
          const qty = parseFloat(row.querySelector('input[name="qty[]"]').value) || 0;
          const price = parseFloat(row.querySelector('input[name="price[]"]').value) || 0;
          if (description && satuan && qty > 0 && price > 0) hasValidItem = true;
      });
      
      if (!hasValidItem) errors.push('Minimal 1 barang harus diisi lengkap.');

      // Jika ada error → hentikan submit
      if (errors.length > 0) {
          e.preventDefault();
          showValidationErrors(errors);
          return;
      }
      // Form otomatis submit normal ke PHP
  });
  
  // Fungsi untuk menampilkan error validasi
  function showValidationErrors(errors) {
      // Hapus alert lama jika ada
      const oldAlert = document.querySelector('.validation-alert');
      if (oldAlert) oldAlert.remove();
      
      const errorHtml = `
          <div class="alert alert-danger validation-alert">
              <h6><i class="bi bi-exclamation-triangle"></i> Validasi Gagal</h6>
              <ul class="mb-0">
                  ${errors.map(error => `<li>${error}</li>`).join('')}
              </ul>
          </div>
      `;
      
      // Sisipkan alert di atas form
      const form = document.getElementById('poForm');
      form.insertAdjacentHTML('beforebegin', errorHtml);
      
      // Scroll ke atas untuk melihat error
      window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  function updateAmount(row) {
    const qty = parseFloat(row.querySelector('.qty').value) || 0;
    const price = parseFloat(row.querySelector('.price').value) || 0;
    const amount = qty * price;
    row.querySelector('.amount').value = amount.toFixed(2);
    updateTotal();
  }

  function updateTotal() {
    let subtotal = 0;
    document.querySelectorAll('.amount').forEach(a => subtotal += parseFloat(a.value) || 0);
    const ppn = subtotal * 0.11;
    const total = subtotal + ppn;
    document.getElementById('subtotal').value = subtotal.toFixed(2);
    document.getElementById('ppn').value = ppn.toFixed(2);
    document.getElementById('total').value = total.toFixed(2);
  }

  // Add event listeners to existing inputs
  document.addEventListener('DOMContentLoaded', function() {
      document.querySelectorAll('input[name="qty[]"], input[name="price[]"]').forEach(input => {
          input.addEventListener('input', function() {
              updateAmount(this.closest('tr'));
          });
      });
  });
</script>
</body>
</html>