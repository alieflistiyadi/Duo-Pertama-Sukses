<?php
session_start();
include('../includes/config.php');
include('../includes/auth.php');
include('../includes/navigation.php');
include_once('../includes/stock_function.php'); 

checkAuth();
checkLevel(['super_admin', 'admin', 'staff']);

renderNavigation('add_po');

// Generate nomor PO dengan format yang benar DPS/PO-HTP/001/2025
$year = date('Y');

// Query untuk mendapatkan nomor terakhir dengan format yang benar
$result = $conn->query("
    SELECT order_no 
    FROM purchase_orders 
    WHERE order_no LIKE 'DPS/PO-HTP/%/$year'
    ORDER BY CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(order_no, '/', 3), '/', -1) AS UNSIGNED) DESC
    LIMIT 1
");

$last_number = 0;
if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();
    $order_no_parts = explode('/', $row['order_no']);
    // Ambil bagian ke-3 (001, 002, dst)
    if (count($order_no_parts) >= 4) {
        $last_number = intval($order_no_parts[2]);
    }
}

$new_number = str_pad($last_number + 1, 3, '0', STR_PAD_LEFT);
$new_order_no = "DPS/PO-HTP/{$new_number}/{$year}";

$errors = [];
$success = null;

if (isset($_POST['submit'])) {
    error_log("Form submitted - POST data received");

    $order_no = $conn->real_escape_string(trim($_POST['order_no'] ?? $new_order_no));
    $order_date = $conn->real_escape_string(trim($_POST['order_date'] ?? date('Y-m-d')));
    $to_name = $conn->real_escape_string(trim($_POST['to_name'] ?? ''));
    $address = $conn->real_escape_string(trim($_POST['address'] ?? ''));
    

    error_log("to_name: $to_name, address: $address, order_date: $order_date");

    // array items
    $descriptions = $_POST['description'] ?? [];
    $satuans = $_POST['satuan'] ?? [];
    $qtys = $_POST['qty'] ?? [];
    $prices = $_POST['price'] ?? [];

    // header validation
    if (trim($to_name) === '')
        $errors[] = "Nama penerima wajib diisi.";
    if (trim($address) === '')
        $errors[] = "Alamat wajib diisi.";
    if (trim($order_date) === '')
        $errors[] = "Tanggal PO wajib diisi.";

    // detail items validation
    $valid_items = 0;
    $item_errors = [];

    foreach ($descriptions as $k => $d) {
        $d_trim = trim($d);
        $satuan_trim = trim($satuans[$k] ?? '');
        $qty_val = floatval($qtys[$k] ?? 0);
        $price_val = floatval($prices[$k] ?? 0);

        // Validasi Data Masuk 
        $has_data = $d_trim || $satuan_trim || $qty_val > 0 || $price_val > 0;

        if ($has_data) {
            if ($d_trim === '') {
                $item_errors[] = "Baris " . ($k + 1) . ": Deskripsi harus diisi";
            }
            if ($satuan_trim === '') {
                $item_errors[] = "Baris " . ($k + 1) . ": Satuan harus diisi";
            }
            if ($qty_val <= 0) {
                $item_errors[] = "Baris " . ($k + 1) . ": Quantity harus lebih dari 0";
            }
            if ($price_val <= 0) {
                $item_errors[] = "Baris " . ($k + 1) . ": Harga harus lebih dari 0";
            }
            if ($d_trim && $satuan_trim && $qty_val > 0 && $price_val > 0) {
                $valid_items++;
            }
        }
    }
    

    // Array Error
    $errors = array_merge($errors, $item_errors);

    if ($valid_items === 0) {
        $errors[] = "Minimal 1 barang harus diisi dengan lengkap (Deskripsi, Satuan, Qty, Harga)";
    }

    // Debug errors
    if (!empty($errors)) {
        error_log("Validation errors: " . implode(", ", $errors));
    }

    if (empty($errors)) {
        // Hitung subtotal + ppn + total 
        $subtotal = 0.0;
        foreach ($descriptions as $k => $d) {
            $d_trim = trim($d);
            if ($d_trim === '')
                continue;
            $q = floatval($qtys[$k] ?? 0);
            $p = floatval($prices[$k] ?? 0);
            $subtotal += ($q * $p);
        }
        $ppn = round($subtotal * 0.11, 2);
        $total = round($subtotal + $ppn, 2);

        error_log("Calculated - Subtotal: $subtotal, PPN: $ppn, Total: $total");

        $conn->begin_transaction();
        try {
            // Insert header PO dengan created_at yang sesuai dengan order_date
            $created_at = $order_date . ' ' . date('H:i:s');
            
            $ins = $conn->prepare("INSERT INTO purchase_orders (order_no, order_date, to_name, address, subtotal, ppn, total, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            if (!$ins)
                throw new Exception("Prepare failed: " . $conn->error);
            
            $ins->bind_param('ssssddds', $order_no, $order_date, $to_name, $address, $subtotal, $ppn, $total, $created_at);

            if (!$ins->execute())
                throw new Exception("Failed insert PO: " . $ins->error);
            $po_id = $ins->insert_id;
            $ins->close();

            error_log("PO Header created with ID: $po_id, created_at: $created_at");

            // Insert items & update stok (IN)
            $stmt_item = $conn->prepare("INSERT INTO purchase_order_items (po_id, product_id, description, satuan, qty, price, amount) VALUES (?, ?, ?, ?, ?, ?, ?)");
            if (!$stmt_item)
                throw new Exception("Prepare item failed: " . $conn->error);

            foreach ($descriptions as $k => $d) {
                $d_trim = trim($d);
                if ($d_trim === '')
                    continue;

                $satuan = $conn->real_escape_string($satuans[$k] ?? '');
                $q = floatval($qtys[$k] ?? 0);
                $p = floatval($prices[$k] ?? 0);
                $amount = $q * $p;

                error_log("Processing item: $d_trim, Qty: $q, Price: $p");

                // Cari atau buat produk dengan product_id yang benar
                $check = $conn->query("SELECT product_id FROM products WHERE LOWER(name) = LOWER('" . $conn->real_escape_string($d_trim) . "') LIMIT 1");
                if ($check && $check->num_rows > 0) {
                    $prod = $check->fetch_assoc();
                    $product_id = intval($prod['product_id']);
                    
                    // Update harga produk jika berubah
                    $conn->query("UPDATE products SET price = $p WHERE product_id = $product_id");
                    error_log("Product found and updated: $product_id");
                } else {
                    $insProd = $conn->prepare("INSERT INTO products (name, description, price, stock) VALUES (?, ?, ?, ?)");
                    $desc_for_prod = $d_trim;
                    $price_for_prod = $p;
                    $initial_stock = 0; // Stok akan diupdate setelah ini
                    $insProd->bind_param('ssdi', $desc_for_prod, $desc_for_prod, $price_for_prod, $initial_stock);
                    if (!$insProd->execute()) {
                        $insProd->close();
                        throw new Exception("Gagal membuat produk: " . $insProd->error);
                    }
                    $product_id = $insProd->insert_id;
                    $insProd->close();
                    error_log("New product created: $product_id");
                }

                // Insert item dengan product_id
                $desc_safe = $d_trim;
                $stmt_item->bind_param('iissddd', $po_id, $product_id, $desc_safe, $satuan, $q, $p, $amount);
                if (!$stmt_item->execute())
                    throw new Exception("Gagal insert item: " . $stmt_item->error);

                // Update stok menggunakan fungsi updateStock
                if (function_exists('updateStock')) {
                    $note = 'Barang masuk dari Purchase Order ' . $order_no;
                    
                    // Pastikan created_at di stock_log juga sesuai dengan order_date
                    $stock_success = updateStock($product_id, 'IN', $q, 'purchase_orders', $po_id, $note, $created_at);
                    if ($stock_success) {
                        error_log("Stock updated for product: $product_id, Qty: $q");
                    } else {
                        error_log("Failed to update stock for product: $product_id");
                    }
                } else {
                    error_log("WARNING: updateStock function not found!");
                    throw new Exception("Fungsi updateStock tidak tersedia");
                }
            }

            $stmt_item->close();
            $conn->commit();

            $success = "✅ Purchase Order berhasil disimpan dan stok diperbarui!";
            error_log("SUCCESS: PO created successfully");

            // redirect ke daftar PO
            echo "<script>
                    alert('{$success}'); 
                    window.location.href = 'purchase_order.php';
                </script>";
            exit;

        } catch (Exception $e) {
            $conn->rollback();
            $errors[] = "Gagal menyimpan PO: " . $e->getMessage();
            error_log("ERROR: " . $e->getMessage());
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Purchase Order - Admin DPS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>

<body>
    <div class="admin-container">
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-4 flex-mobile-column page-header">
            <h2 class="page-title mb-3 mb-md-0">
                <i class="bi bi-plus-square"></i> Tambah Purchase Order
            </h2>
            <div class="header-actions">
                <a href="purchase_order.php" class="btn btn-secondary">
                    <i class="bi bi-arrow-left me-2"></i> Kembali
                </a>
            </div>
        </div>

        <div class="alert alert-info">
            <i class="bi bi-info-circle"></i> 
            Mengisi PO akan otomatis menambah stok produk saat disimpan.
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

        <?php if ($success): ?>
            <div class="alert alert-success">
                <i class="bi bi-check-circle"></i> <?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>

        <form method="POST" id="poForm">
            <!-- Informasi PO -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="card-title mb-0"><i class="bi bi-file-earmark-text me-2"></i>Informasi PO</h5>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <label class="form-label"><strong>No Order</strong></label>
                            <input type="text" name="order_no" class="form-control" value="<?= htmlspecialchars($new_order_no) ?>" readonly>
                            
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label required"><strong>Tanggal PO</strong></label>
                            <input type="date" name="order_date" class="form-control" value="<?= htmlspecialchars($_POST['order_date'] ?? date('Y-m-d')) ?>" required>
                        </div>
                    </div>

                    <div class="row mt-3 g-3">
                        <div class="col-12 col-md-6">
                            <label class="form-label required"><strong>Nama Penerima</strong></label>
                            <input type="text" name="to_name" class="form-control" value="<?= htmlspecialchars($_POST['to_name'] ?? '') ?>" placeholder="PT. Contoh Perusahaan" required>
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label required"><strong>Alamat</strong></label>
                            <input type="text" name="address" class="form-control" value="<?= htmlspecialchars($_POST['address'] ?? '') ?>" placeholder="Alamat lengkap penerima" required>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Daftar Barang -->
            <div class="card mb-4">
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
                            <table class="table table-bordered" id="itemTable">
                                <thead class="table-light text-center">
                                    <tr>
                                        <th style="width:5%">No</th>
                                        <th style="width:35%">Deskripsi *</th>
                                        <th style="width:10%">Satuan *</th>
                                        <th style="width:10%">Qty *</th>
                                        <th style="width:15%">Harga *</th>
                                        <th style="width:15%">Amount</th>
                                        <th style="width:5%">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $old_desc = $_POST['description'] ?? [''];
                                    $old_satuan = $_POST['satuan'] ?? ['KG'];
                                    $old_qty = $_POST['qty'] ?? [''];
                                    $old_price = $_POST['price'] ?? [''];
                                    $rows = max(count($old_desc), 1);
                                    for ($i = 0; $i < $rows; $i++):
                                        $descVal = htmlspecialchars($old_desc[$i] ?? '');
                                        $satVal = htmlspecialchars($old_satuan[$i] ?? 'KG');
                                        $qtyVal = htmlspecialchars($old_qty[$i] ?? ''); 
                                        $priceVal = htmlspecialchars($old_price[$i] ?? ''); 
                                        $amountVal = ($qtyVal !== '' && $priceVal !== '') ? number_format(floatval($qtyVal) * floatval($priceVal), 2, '.', '') : '';
                                        ?>
                                        <tr>
                                            <td class="text-center"><?= $i + 1 ?></td>
                                            <td>
                                                <select name="description[]" class="form-select">
                                                    <option value="">-- Pilih Produk --</option>
                                                    <option value="Biji Plastik PP" <?= ($descVal === 'Biji Plastik PP' ? 'selected' : '') ?>>Biji Plastik PP</option>
                                                    <option value="Biji Plastik ABS" <?= ($descVal === 'Biji Plastik ABS' ? 'selected' : '') ?>>Biji Plastik ABS</option>
                                                    <option value="Biji Plastik LDPE" <?= ($descVal === 'Biji Plastik LDPE' ? 'selected' : '') ?>>Biji Plastik LDPE</option>
                                                </select>
                                            </td>
                                            <td><input type="text" name="satuan[]" class="form-control" value="<?= $satVal ?>" placeholder="KG"></td>
                                            <td><input type="number" name="qty[]" class="form-control qty" step="0.01" min="0.01" value="<?= $qtyVal ?>" placeholder="0.00"></td>
                                            <td><input type="number" name="price[]" class="form-control price" step="0.01" min="0" value="<?= $priceVal ?>" placeholder="0.00"></td>
                                            <td><input type="number" class="form-control amount" readonly value="<?= $amountVal ?>"></td>
                                            <td class="text-center"><button type="button" class="btn btn-danger btn-sm remove-row">✖</button></td>
                                        </tr>
                                    <?php endfor; ?>
                                </tbody>
                                <tfoot>
                                    <tr>
                                        <td colspan="5" class="text-end"><strong>Subtotal</strong></td>
                                        <td><input type="number" id="subtotal" class="form-control" readonly value="0.00"></td>
                                        <td></td>
                                    </tr>
                                    <tr>
                                        <td colspan="5" class="text-end"><strong>PPN (11%)</strong></td>
                                        <td><input type="number" id="ppn" class="form-control" readonly value="0.00"></td>
                                        <td></td>
                                    </tr>
                                    <tr>
                                        <td colspan="5" class="text-end"><strong>Total</strong></td>
                                        <td><input type="number" id="total" class="form-control" readonly value="0.00"></td>
                                        <td></td>
                                    </tr>
                                </tfoot>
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

                    <button type="button" id="addRow" class="btn btn-success">
                        <i class="bi bi-plus-circle me-2"></i> Tambah Barang
                    </button>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="d-flex justify-content-end gap-2 flex-mobile-column">
                <a href="purchase_order.php" class="btn btn-secondary mb-2 mb-md-0">Batal</a>
                <button type="submit" name="submit" class="btn btn-primary">
                    <i class="bi bi-check-circle me-2"></i> Simpan PO
                </button>
            </div>
        </form>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById("poForm").addEventListener("submit", function(e) {
            const errors = [];

            const toName = document.querySelector('input[name="to_name"]').value.trim();
            const address = document.querySelector('input[name="address"]').value.trim();
            const orderDate = document.querySelector('input[name="order_date"]').value.trim();

            if (!toName) errors.push("Nama penerima harus diisi");
            if (!address) errors.push("Alamat harus diisi");
            if (!orderDate) errors.push("Tanggal harus diisi");

            let hasValidItem = false;

            document.querySelectorAll('#itemTable tbody tr').forEach((row, index) => {
                const description = row.querySelector('select[name="description[]"]').value.trim();
                const satuan = row.querySelector('input[name="satuan[]"]').value.trim();
                const qty = parseFloat(row.querySelector('input[name="qty[]"]').value) || 0;
                const price = parseFloat(row.querySelector('input[name="price[]"]').value) || 0;

                const hasData = description || satuan || qty > 0 || price > 0;

                if (hasData) {
                    if (!description) errors.push(`Baris ${index+1}: Deskripsi harus diisi`);
                    if (!satuan) errors.push(`Baris ${index+1}: Satuan harus diisi`);
                    if (qty <= 0) errors.push(`Baris ${index+1}: Quantity harus lebih dari 0`);
                    if (price <= 0) errors.push(`Baris ${index+1}: Harga harus lebih dari 0`);

                    if (description && satuan && qty > 0 && price > 0) {
                        hasValidItem = true;
                    }
                }
            });

            if (!hasValidItem) {
                errors.push("Minimal 1 barang harus diisi dengan lengkap");
            }

            if (errors.length > 0) {
                e.preventDefault();
                showValidationErrors(errors);
                return false;
            }
        });

        // Fungsi error alert
        function showValidationErrors(errors) {
            const old = document.querySelector('.validation-alert');
            if (old) old.remove();

            const html = `
                <div class="alert alert-danger validation-alert">
                    <h6><i class="bi bi-exclamation-triangle"></i> Validasi Gagal</h6>
                    <ul>${errors.map(e => `<li>${e}</li>`).join('')}</ul>
                </div>
            `;
            const form = document.getElementById("poForm");
            form.insertAdjacentHTML("beforebegin", html);
            window.scrollTo({ top: 0, behavior: "smooth" });
        }

        // Perhitungan Amount & Total
        document.addEventListener("input", function (e) {
            if (e.target.classList.contains("qty") || e.target.classList.contains("price")) {
                const row = e.target.closest("tr");
                updateAmount(row);
            }
        });

        function updateAmount(row) {
            const qty = parseFloat(row.querySelector(".qty").value) || 0;
            const price = parseFloat(row.querySelector(".price").value) || 0;
            const amount = qty * price;
            row.querySelector(".amount").value = amount.toFixed(2);
            updateTotals();
        }

        function updateTotals() {
            let subtotal = 0;

            document.querySelectorAll("#itemTable tbody tr").forEach(row => {
                const amount = parseFloat(row.querySelector(".amount").value) || 0;
                subtotal += amount;
            });

            const ppn = subtotal * 0.11;
            const total = subtotal + ppn;

            document.getElementById("subtotal").value = subtotal.toFixed(2);
            document.getElementById("ppn").value = ppn.toFixed(2);
            document.getElementById("total").value = total.toFixed(2);
        }

        // Tambah baris baru
        document.getElementById("addRow").addEventListener("click", function() {
            const tbody = document.querySelector("#itemTable tbody");
            const rows = tbody.querySelectorAll("tr");
            const newRow = rows[0].cloneNode(true);
            
            // Reset values
            newRow.querySelector('select[name="description[]"]').value = '';
            newRow.querySelector('input[name="satuan[]"]').value = 'KG';
            newRow.querySelector('input[name="qty[]"]').value = '';
            newRow.querySelector('input[name="price[]"]').value = '';
            newRow.querySelector('.amount').value = '';
            
            tbody.appendChild(newRow);
            updateRowNumbers();
        });

        // Hapus baris
        document.addEventListener("click", function(e) {
            if (e.target.classList.contains("remove-row")) {
                const row = e.target.closest("tr");
                if (document.querySelectorAll("#itemTable tbody tr").length > 1) {
                    row.remove();
                    updateRowNumbers();
                    updateTotals();
                } else {
                    alert("Minimal harus ada 1 baris barang");
                }
            }
        });

        function updateRowNumbers() {
            document.querySelectorAll("#itemTable tbody tr").forEach((row, index) => {
                row.querySelector("td:first-child").textContent = index + 1;
            });
        }

        // Inisialisasi total saat pertama kali load
        document.addEventListener('DOMContentLoaded', function() {
            updateTotals();
        });
    </script>
</body>
</html>