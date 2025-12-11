<?php
include('includes/config.php');
include_once('../includes/stock_function.php');

header('Content-Type: application/json');

$order_id = (int)$_GET['order_id'];

try {
    $conn->begin_transaction();
    
    // Get order details
    $order = $conn->query("SELECT * FROM frontend_orders WHERE order_id = $order_id")->fetch_assoc();
    
    if (!$order) {
        throw new Exception("Order tidak ditemukan");
    }
    
    if ($order['status'] != 'pending') {
        throw new Exception("Order sudah dikonfirmasi sebelumnya");
    }
    
    // Cek stok lagi sebelum konfirmasi
    $product_check = $conn->query("
        SELECT stock FROM products WHERE product_id = {$order['product_id']}
    ")->fetch_assoc();
    
    if ($product_check['stock'] < $order['quantity']) {
        throw new Exception(
            "Stok tidak mencukupi untuk konfirmasi. " .
            "Dibutuhkan: {$order['quantity']} kg, Tersedia: {$product_check['stock']} kg"
        );
    }
    
    // Update order status to confirmed
    $conn->query("UPDATE frontend_orders SET status = 'confirmed' WHERE order_id = $order_id");
    $conn->commit();
    
    echo json_encode([
        'success' => true, 
        'message' => 'Order confirmed successfully',
        'stock_info' => [
            'product_id' => $order['product_id'],
            'quantity_sold' => $order['quantity'],
            'remaining_stock' => $product_check['stock'] - $order['quantity']
        ]
    ]);
    
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    
}
?>  




