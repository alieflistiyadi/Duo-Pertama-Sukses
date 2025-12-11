<?php
include('includes/config.php');
include_once('../includes/stock_function.php');

// Header API 
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

error_reporting(E_ALL);
ini_set('display_errors', 1);

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') exit(0);

//  Helper JSON 
function jsonResponse($success, $message, $data = [])
{
    if (ob_get_length()) ob_clean();
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

try {
    // Cek Koneksi Database
    if (!$conn || $conn->connect_error) {
        throw new Exception("Database connection failed: " . ($conn->connect_error ?? 'Unknown'));
    }

    //  Ambil daftar produk 
    if (isset($_GET['action']) && $_GET['action'] == 'get_products') {
        $res = $conn->query("
            SELECT product_id, name, description, price, stock
            FROM products 
            WHERE price > 0 
            ORDER BY name ASC
        ");
        $products = [];
        while ($row = $res->fetch_assoc()) {
            $products[] = [
                'id' => (int)$row['product_id'],
                'name' => $row['name'],
                'description' => $row['description'],
                'price' => (float)$row['price'],
                'stock' => (float)$row['stock']
            ];
        }
        jsonResponse(true, 'Products retrieved', $products);
    }

    //  Ambil nomor WhatsApp admin 
    if (isset($_GET['action']) && $_GET['action'] == 'get_admin_whatsapp') {
        $admin_whatsapp = '6282112914079';
        jsonResponse(true, 'Admin WhatsApp number', ['whatsapp' => $admin_whatsapp]);
    }

    // POST Create Order 
    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('Invalid JSON: ' . json_last_error_msg());
        }

        if (isset($input['action']) && $input['action'] == 'create_order') {
            if (empty($input['customer_name']) || empty($input['customer_phone']) || empty($input['items'])) {
                jsonResponse(false, 'Data pelanggan dan produk wajib diisi');
            }

            $conn->begin_transaction();
            try {
                $customer_name = $conn->real_escape_string(trim($input['customer_name']));
                $customer_email = $conn->real_escape_string(trim($input['customer_email'] ?? ''));
                $customer_phone = $conn->real_escape_string(trim($input['customer_phone']));
                $customer_address = $conn->real_escape_string(trim($input['customer_address'] ?? ''));
                $notes = $conn->real_escape_string(trim($input['notes'] ?? ''));
                
                // Ambil data PPN dari input
                $ppn_type = $conn->real_escape_string($input['ppn_type'] ?? 'no_ppn');
                $ppn_amount = (float)($input['ppn_amount'] ?? 0);
                $total_amount = (float)($input['total_amount'] ?? 0);

                $order_ids = [];
                $order_text = "*Order Baru dari Website:*\n";
                $order_text .= "👤 Nama: $customer_name\n";
                $order_text .= "📞 No. HP: $customer_phone\n";
                if ($customer_email) $order_text .= "📧 Email: $customer_email\n";
                if ($customer_address) $order_text .= "📍 Alamat: $customer_address\n";
                $order_text .= "\n🛒 *Daftar Pesanan:*\n";

                foreach ($input['items'] as $item) {
                    $product_id = (int)$item['product_id'];
                    $quantity = (float)$item['quantity'];

                    $check = $conn->query("SELECT * FROM products WHERE product_id=$product_id");
                    if ($check->num_rows == 0) throw new Exception("Produk tidak ditemukan (ID $product_id)");

                    $prod = $check->fetch_assoc();
                    
                    // Validasi stok lebih fleksibel
                    if ($prod['stock'] < $quantity) {
                        // Tidak langsung throw error, tapi beri warning
                        $stock_warning = "Stok {$prod['name']} tidak mencukupi (tersedia: {$prod['stock']} kg, dipesan: {$quantity} kg)";
                        $order_text .= "⚠️ $stock_warning\n";
                        // Tetap lanjutkan proses order
                    }

                    $unit_price = (float)$prod['price'];
                    $subtotal = $quantity * $unit_price;
                    
                    // Gunakan total_amount dari input jika ada, jika tidak hitung manual
                    if ($total_amount == 0) {
                        if ($ppn_type == 'ppn') {
                            $ppn_amount = $subtotal * 0.11;
                            $total_amount = $subtotal + $ppn_amount;
                        } else {
                            $ppn_amount = 0;
                            $total_amount = $subtotal;
                        }
                    }
                    
                    $product_name = $conn->real_escape_string($prod['name']);

                    $insert = $conn->query("
                        INSERT INTO frontend_orders 
                        (customer_name, customer_email, customer_phone, customer_address, 
                         product_id, product_name, quantity, unit_price, total_amount, 
                         ppn_type, ppn_amount, notes, status)
                        VALUES ('$customer_name', '$customer_email', '$customer_phone', '$customer_address', 
                                $product_id, '$product_name', $quantity, $unit_price, $total_amount,
                                '$ppn_type', $ppn_amount, '$notes', 'pending')
                    ");
                    if (!$insert) throw new Exception($conn->error);

                    $order_ids[] = $conn->insert_id;
                    $order_text .= "- {$prod['name']} × {$quantity} kg (Rp " . number_format($total_amount, 0, ',', '.') . ")\n";
                    if ($ppn_amount > 0) {
                        $order_text .= "  (Termasuk PPN 11%: Rp " . number_format($ppn_amount, 0, ',', '.') . ")\n";
                    }
                }
                
                if ($notes) $order_text .= "\n🗒 Catatan: $notes\n";
                $order_text .= "\nStatus: *Menunggu konfirmasi admin* ✅";

                $conn->commit();

                // Kirim juga format pesan untuk WA redirect
                $admin_whatsapp = '6282112914079';
                $wa_link = "https://wa.me/$admin_whatsapp?text=" . urlencode($order_text);

                jsonResponse(true, '✅ Order berhasil dibuat. Admin akan menghubungi untuk konfirmasi stok.', [
                    'order_ids' => $order_ids,
                    'wa_link' => $wa_link,
                    'stock_warning' => $stock_warning ?? null
                ]);
            } catch (Exception $e) {
                $conn->rollback();
                throw $e;
            }
        }
    }

    jsonResponse(false, 'Invalid action');
} catch (Exception $e) {
    if (isset($conn) && $conn && method_exists($conn, 'rollback')) $conn->rollback();
    jsonResponse(false, $e->getMessage());
}
?>