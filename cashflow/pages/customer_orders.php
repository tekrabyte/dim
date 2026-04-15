<?php
$pageTitle = 'Pesanan Saya';
$db = getDB();

// Check if customer is logged in
if (!isset($_SESSION['customer_id'])) {
    header('Location: ?p=customer_login');
    exit;
}

$customerId = $_SESSION['customer_id'];
$customerName = $_SESSION['customer_name'] ?? 'Customer';

// Fetch customer orders
$orders = $db->prepare("
    SELECT po.*, o.name as outlet_name, pm.name as payment_method
    FROM pos_orders po
    LEFT JOIN outlets o ON po.outlet_id = o.id
    LEFT JOIN payment_methods pm ON po.payment_method_id = pm.id
    WHERE po.customer_id = ?
    ORDER BY po.created_at DESC
");
$orders->execute([$customerId]);
$ordersList = $orders->fetchAll();

// Handle password reset request (admin manual reset would be in customers.php)
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pesanan Saya - Qyudimsum</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { font-family: 'Plus Jakarta Sans', sans-serif; box-sizing: border-box; }
        body { background: #f0f0f0; margin: 0; min-height: 100vh; }
        .app-shell { max-width: 600px; margin: 0 auto; background: #fff; min-height: 100vh; }
        @media(min-width:769px) { body { background: #e5ddd5; padding: 2rem; } .app-shell { border-radius: 16px; min-height: 90vh; box-shadow: 0 10px 40px rgba(0,0,0,.15); } }
        .app-header { background: linear-gradient(135deg, #B91C1C, #991b1b); color: #fff; padding: 1rem 1.2rem; display: flex; align-items: center; justify-content: space-between; }
        .app-header h1 { font-size: 1.1rem; font-weight: 800; margin: 0; }
        .app-body { padding: 1rem; }
        .order-card { background: #fff; border: 1.5px solid #e0e0e0; border-radius: 12px; padding: 1rem; margin-bottom: 1rem; transition: all .15s; }
        .order-card:hover { border-color: #B91C1C; box-shadow: 0 4px 12px rgba(185,28,28,.1); }
        .order-number { font-weight: 800; color: #B91C1C; font-size: 1rem; }
        .order-meta { font-size: .8rem; color: #888; margin-top: .25rem; }
        .status-badge { display: inline-block; padding: .35rem .75rem; border-radius: 20px; font-size: .75rem; font-weight: 700; text-transform: uppercase; }
        .status-pending { background: #FEF3C7; color: #92400E; }
        .status-processing { background: #DBEAFE; color: #1E40AF; }
        .status-ready { background: #D1FAE5; color: #065F46; }
        .status-completed { background: #D1FAE5; color: #065F46; }
        .status-canceled { background: #FEE2E2; color: #991B1B; }
        .order-items { margin-top: .75rem; padding-top: .75rem; border-top: 1px solid #f0f0f0; }
        .order-items .item { display: flex; justify-content: space-between; font-size: .85rem; margin-bottom: .3rem; }
        .order-total { font-weight: 800; color: #B91C1C; font-size: 1.1rem; margin-top: .5rem; }
        .empty-state { text-align: center; padding: 4rem 2rem; color: #999; }
        .empty-state i { font-size: 4rem; margin-bottom: 1rem; }
    </style>
</head>
<body>
<div class="app-shell">
    <div class="app-header">
        <div>
            <h1><i class="bi bi-receipt me-2"></i>Pesanan Saya</h1>
            <small style="opacity: .9;"><?= sanitize($customerName) ?></small>
        </div>
        <a href="?p=customer_login&logout=1" class="btn btn-sm btn-outline-light" style="border-radius: 8px;"><i class="bi bi-box-arrow-right"></i></a>
    </div>
    
    <div class="app-body">
        <?php if (empty($ordersList)): ?>
        <div class="empty-state">
            <i class="bi bi-inbox text-muted"></i>
            <h5>Belum Ada Pesanan</h5>
            <p class="text-muted small">Pesanan Anda akan muncul di sini</p>
            <a href="?p=takeaway" class="btn btn-danger mt-2" style="border-radius: 10px;"><i class="bi bi-bag me-2"></i>Mulai Pesan</a>
        </div>
        <?php else: ?>
        <?php foreach ($ordersList as $order): 
            $statusClass = 'status-' . str_replace(' ', '-', strtolower($order['status']));
            
            // Get order items
            $items = $db->prepare("SELECT * FROM pos_order_items WHERE order_id=?");
            $items->execute([$order['id']]);
            $orderItems = $items->fetchAll();
        ?>
        <div class="order-card">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="order-number"><?= sanitize($order['order_number']) ?></div>
                    <div class="order-meta">
                        <i class="bi bi-shop"></i> <?= sanitize($order['outlet_name']) ?> &bull; 
                        <i class="bi bi-calendar3"></i> <?= formatDateTime($order['created_at']) ?>
                    </div>
                </div>
                <span class="<?= $statusClass ?> status-badge"><?= ucfirst($order['status']) ?></span>
            </div>
            
            <div class="order-items">
                <?php foreach ($orderItems as $item): ?>
                <div class="item">
                    <span><?= sanitize($item['product_name']) ?> <strong>×<?= $item['quantity'] ?></strong></span>
                    <span><?= formatRupiah($item['subtotal']) ?></span>
                </div>
                <?php endforeach; ?>
                
                <div class="d-flex justify-content-between align-items-center mt-3 pt-2 border-top">
                    <span class="fw-semibold">Total</span>
                    <span class="order-total"><?= formatRupiah($order['total']) ?></span>
                </div>
                
                <?php if ($order['payment_method']): ?>
                <div class="mt-2 text-muted small">
                    <i class="bi bi-credit-card"></i> <?= sanitize($order['payment_method']) ?>
                    <?php if ($order['payment_proof']): ?>
                    <span class="badge bg-success ms-2">Bukti Upload</span>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                
                <?php if ($order['notes']): ?>
                <div class="mt-2 small text-muted">
                    <i class="bi bi-chat-left-text"></i> <?= sanitize($order['notes']) ?>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- Status Timeline -->
            <div class="mt-3 pt-3 border-top">
                <small class="fw-semibold text-muted">Status Tracking:</small>
                <div class="d-flex justify-content-between mt-2" style="font-size: .7rem;">
                    <div class="text-center" style="flex: 1;">
                        <div class="mb-1"><i class="bi bi-check-circle-fill <?= in_array($order['status'], ['pending','processing','ready','completed']) ? 'text-success' : 'text-muted' ?>"></i></div>
                        <small>Diterima</small>
                    </div>
                    <div class="text-center" style="flex: 1;">
                        <div class="mb-1"><i class="bi bi-hourglass-split <?= in_array($order['status'], ['processing','ready','completed']) ? 'text-primary' : 'text-muted' ?>"></i></div>
                        <small>Diproses</small>
                    </div>
                    <div class="text-center" style="flex: 1;">
                        <div class="mb-1"><i class="bi bi-box-seam <?= in_array($order['status'], ['ready','completed']) ? 'text-info' : 'text-muted' ?>"></i></div>
                        <small>Siap</small>
                    </div>
                    <div class="text-center" style="flex: 1;">
                        <div class="mb-1"><i class="bi bi-check2-all <?= $order['status'] === 'completed' ? 'text-success' : 'text-muted' ?>"></i></div>
                        <small>Selesai</small>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php exit; ?>
