<?php
session_start();
include('../includes/config.php');
include('../includes/auth.php');
include('../includes/functions.php');


checkAuth();
// Hanya staff dan super_admin yang bisa hapus
checkLevel(['super_admin', 'staff']); 

if (isset($_GET['po_id'])) {
    $po_id = intval($_GET['po_id']);
    
    $conn->begin_transaction(); 
    try {
        // Get Item Data First Untuk ( Data Restock )   
        $items = $conn->query("SELECT * FROM purchase_order_items WHERE po_id='$po_id'");
        
        // Restock Untuk Setiap Icon
        while ($item = $items->fetch_assoc()) {
            updateStock(
                $item['product_id'], 
                'OUT', 
                $item['qty'], 
                'purchase_orders', 
                $po_id, 
                'Stok dikembalikan - Hapus PO'
            );
        }
     
        // Hapus Item
        $conn->query("DELETE FROM purchase_order_items WHERE po_id='$po_id'");
        
        // hAPUS PO Header
        $conn->query("DELETE FROM purchase_orders WHERE po_id='$po_id'");
        
        $conn->commit();
        
        $_SESSION['success_message'] = "✅ Purchase Order berhasil dihapus dan stok dikembalikan!";
        
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['error_message'] = "❌ Gagal menghapus PO: " . $e->getMessage();
    }
}

header("Location: purchase_order.php");
exit;
?>