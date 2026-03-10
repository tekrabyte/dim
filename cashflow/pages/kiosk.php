<?php
$pageTitle = 'Kiosk';
$db = getDB();
$user = getCurrentUser();

// Kiosk outlet selection
$kioskOutlet = $_GET['outlet'] ?? ($_SESSION['user_outlet_id'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'kiosk_order') {
    $items = json_decode($_POST['cart_items'] ?? '[]', true);
    $outletId = (int)$_POST['outlet_id'];
    $orderType = $_POST['order_type'] ?? 'takeaway';
    $customerName = trim($_POST['customer_name'] ?? 'Guest');
    
    if (empty($items) || !$outletId) {
        flash('Order gagal!', 'error');
        header('Location: ?p=kiosk&outlet=' . $outletId); exit;
    }
    
    $subtotal = 0;
    foreach ($items as $item) { $subtotal += $item['price'] * $item['qty']; }
    
    $orderNum = 'KIOSK-' . date('Ymd') . '-' . str_pad(rand(1,9999), 4, '0', STR_PAD_LEFT);
    
    $db->beginTransaction();
    try {
        $stmt = $db->prepare("INSERT INTO pos_orders (order_number, outlet_id, order_type, subtotal, total, status, notes) VALUES (?,?,?,?,?,?,?)");
        $stmt->execute([$orderNum, $outletId, $orderType, $subtotal, $subtotal, 'pending', "Kiosk order by $customerName"]);
        $orderId = $db->lastInsertId();
        
        foreach ($items as $item) {
            $db->prepare("INSERT INTO pos_order_items (order_id, product_id, product_name, quantity, unit_price, subtotal) VALUES (?,?,?,?,?,?)")
               ->execute([$orderId, $item['id'], $item['name'], $item['qty'], $item['price'], $item['price'] * $item['qty']]);
            $db->prepare("UPDATE product_stock SET stock = GREATEST(0, stock - ?) WHERE product_id = ? AND outlet_id = ?")
               ->execute([$item['qty'], $item['id'], $outletId]);
        }
        
        $db->commit();
        flash("Pesanan $orderNum berhasil dikirim! Silakan tunggu di counter.");
        header('Location: ?p=kiosk&outlet=' . $outletId . '&success=' . $orderNum); exit;
    } catch (Exception $e) {
        $db->rollBack();
        flash('Gagal membuat pesanan!', 'error');
        header('Location: ?p=kiosk&outlet=' . $outletId); exit;
    }
}

$outlets = getOutlets();
$categories = $db->query("SELECT * FROM product_categories WHERE is_active=1 ORDER BY name")->fetchAll();

$products = [];
if ($kioskOutlet) {
    $stmt = $db->prepare("SELECT p.*, pc.name as category_name, pc.icon as category_icon, COALESCE(ps.stock,0) as stock FROM products p LEFT JOIN product_categories pc ON p.category_id = pc.id LEFT JOIN product_stock ps ON p.id = ps.product_id AND ps.outlet_id = ? WHERE p.is_active=1 AND COALESCE(ps.stock,0) > 0 ORDER BY pc.name, p.name");
    $stmt->execute([$kioskOutlet]);
    $products = $stmt->fetchAll();
}

$successOrder = $_GET['success'] ?? '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kiosk - Qyudimsum</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { font-family: 'Plus Jakarta Sans', sans-serif; }
        body { background: linear-gradient(135deg, #fef3f2 0%, #fff1f2 100%); min-height: 100vh; }
        .kiosk-header { background: #B91C1C; color: #fff; padding: 1.5rem; text-align: center; position: sticky; top: 0; z-index: 100; }
        .kiosk-header h1 { font-size: 1.5rem; font-weight: 700; margin: 0; }
        .kiosk-body { max-width: 900px; margin: 0 auto; padding: 1rem; }
        .cat-tabs { display: flex; gap: 0.5rem; overflow-x: auto; padding: 0.5rem 0; margin-bottom: 1rem; }
        .cat-tab { padding: 0.5rem 1.2rem; border-radius: 25px; background: #fff; border: 2px solid #e5e7eb; cursor: pointer; font-weight: 600; font-size: 0.9rem; white-space: nowrap; transition: all 0.2s; }
        .cat-tab.active { background: #B91C1C; color: #fff; border-color: #B91C1C; }
        .kiosk-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); gap: 1rem; }
        .kiosk-card { background: #fff; border-radius: 16px; padding: 1rem; text-align: center; cursor: pointer; transition: all 0.2s; border: 2px solid transparent; box-shadow: 0 2px 8px rgba(0,0,0,0.06); }
        .kiosk-card:hover { border-color: #B91C1C; transform: scale(1.03); }
        .kiosk-card.in-cart { border-color: #B91C1C; background: #fef2f2; }
        .kiosk-card .k-icon { width: 70px; height: 70px; background: #f5f5f5; border-radius: 12px; margin: 0 auto 0.5rem; display: flex; align-items: center; justify-content: center; font-size: 2rem; }
        .kiosk-card .k-name { font-weight: 700; font-size: 0.9rem; margin-bottom: 0.25rem; }
        .kiosk-card .k-price { color: #B91C1C; font-weight: 800; font-size: 1rem; }
        .kiosk-cart { position: fixed; bottom: 0; left: 0; right: 0; background: #fff; box-shadow: 0 -4px 20px rgba(0,0,0,0.1); padding: 1rem; z-index: 200; transition: transform 0.3s; }
        .kiosk-cart.empty { transform: translateY(100%); }
        .success-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 1000; display: flex; align-items: center; justify-content: center; }
        .success-card { background: #fff; border-radius: 24px; padding: 3rem 2rem; text-align: center; max-width: 400px; }
        .success-card .check { width: 80px; height: 80px; background: #10b981; border-radius: 50%; margin: 0 auto 1rem; display: flex; align-items: center; justify-content: center; }
        .back-btn { position: fixed; top: 1rem; left: 1rem; z-index: 150; }
    </style>
</head>
<body>

<?php if ($successOrder): ?>
<div class="success-overlay">
    <div class="success-card">
        <div class="check"><i class="bi bi-check-lg text-white" style="font-size:3rem;"></i></div>
        <h3 class="fw-bold mb-2">Pesanan Dikirim!</h3>
        <p class="text-muted">Nomor pesanan Anda:</p>
        <h2 class="text-danger fw-bold"><?= sanitize($successOrder) ?></h2>
        <p class="text-muted mt-2">Silakan tunggu di counter. Pesanan Anda sedang diproses.</p>
        <a href="?p=kiosk&outlet=<?= $kioskOutlet ?>" class="btn btn-danger btn-lg mt-3">Pesan Lagi</a>
    </div>
</div>
<?php endif; ?>

<a href="?p=dashboard" class="back-btn btn btn-light btn-sm shadow"><i class="bi bi-arrow-left me-1"></i>Kembali</a>

<div class="kiosk-header">
    <h1><i class="bi bi-display me-2"></i>Self-Order Kiosk</h1>
    <?php if (!$kioskOutlet): ?>
    <p class="mb-0 mt-1">Pilih outlet untuk memulai</p>
    <?php else: ?>
    <?php
        $oName = '';
        foreach ($outlets as $o) { if ($o['id'] == $kioskOutlet) $oName = $o['name']; }
    ?>
    <p class="mb-0 mt-1 opacity-75"><?= sanitize($oName) ?></p>
    <?php endif; ?>
</div>

<div class="kiosk-body">
    <?php if (!$kioskOutlet): ?>
    <div class="text-center mt-5">
        <h4 class="mb-4">Pilih Outlet</h4>
        <div class="row g-3 justify-content-center">
            <?php foreach ($outlets as $o): ?>
            <div class="col-6 col-md-4">
                <a href="?p=kiosk&outlet=<?= $o['id'] ?>" class="card shadow-sm text-decoration-none h-100">
                    <div class="card-body text-center py-4">
                        <i class="bi bi-shop text-danger" style="font-size:2.5rem;"></i>
                        <h5 class="mt-2 mb-1"><?= sanitize($o['name']) ?></h5>
                        <small class="text-muted"><?= sanitize($o['address'] ?? '') ?></small>
                    </div>
                </a>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php else: ?>
    
    <div class="cat-tabs">
        <div class="cat-tab active" onclick="kioskFilter('all', this)">Semua</div>
        <?php foreach ($categories as $cat): ?>
        <div class="cat-tab" onclick="kioskFilter('<?= $cat['id'] ?>', this)"><?= sanitize($cat['name']) ?></div>
        <?php endforeach; ?>
    </div>

    <div class="kiosk-grid" id="kioskGrid">
        <?php foreach ($products as $p): ?>
        <div class="kiosk-card" data-id="<?= $p['id'] ?>" data-name="<?= sanitize($p['name']) ?>" data-price="<?= $p['price'] ?>" data-stock="<?= $p['stock'] ?>" data-cat="<?= $p['category_id'] ?>" onclick="kioskAdd(this)">
            <div class="k-icon"><i class="bi bi-box-seam"></i></div>
            <div class="k-name"><?= sanitize($p['name']) ?></div>
            <div class="k-price"><?= formatRupiah($p['price']) ?></div>
            <small class="text-muted">Stok: <?= $p['stock'] ?></small>
            <div class="k-qty-badge" style="display:none;"></div>
        </div>
        <?php endforeach; ?>
    </div>

    <div style="height:120px;"></div>

    <!-- Floating Cart -->
    <div class="kiosk-cart empty" id="kioskCart">
        <form method="post" id="kioskForm">
            <input type="hidden" name="action" value="kiosk_order">
            <input type="hidden" name="outlet_id" value="<?= $kioskOutlet ?>">
            <input type="hidden" name="cart_items" id="kioskCartItems">
            <input type="hidden" name="order_type" value="takeaway">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <div>
                    <strong id="kioskCartCount">0 item</strong>
                    <span class="ms-2 h5 mb-0 fw-bold text-danger" id="kioskCartTotal">Rp 0</span>
                </div>
                <div class="d-flex gap-2">
                    <input type="text" name="customer_name" class="form-control form-control-sm" placeholder="Nama Anda" style="width:130px;">
                    <button type="submit" class="btn btn-danger"><i class="bi bi-send me-1"></i>Pesan</button>
                </div>
            </div>
            <div id="kioskCartPreview" class="small text-muted"></div>
        </form>
    </div>

    <script>
    let kioskCart = [];
    function formatRpK(n) { return 'Rp ' + Math.round(n).toLocaleString('id-ID'); }
    
    function kioskAdd(el) {
        const id = el.dataset.id, name = el.dataset.name, price = parseFloat(el.dataset.price), stock = parseInt(el.dataset.stock);
        const existing = kioskCart.find(i => i.id === id);
        if (existing) {
            if (existing.qty >= stock) return;
            existing.qty++;
        } else {
            kioskCart.push({ id, name, price, qty: 1, stock });
        }
        renderKiosk();
    }
    
    function renderKiosk() {
        const total = kioskCart.reduce((s,i) => s + i.price * i.qty, 0);
        const count = kioskCart.reduce((s,i) => s + i.qty, 0);
        const cartEl = document.getElementById('kioskCart');
        
        if (count === 0) { cartEl.classList.add('empty'); return; }
        cartEl.classList.remove('empty');
        
        document.getElementById('kioskCartCount').textContent = count + ' item';
        document.getElementById('kioskCartTotal').textContent = formatRpK(total);
        document.getElementById('kioskCartItems').value = JSON.stringify(kioskCart);
        
        document.getElementById('kioskCartPreview').innerHTML = kioskCart.map(i => 
            `${i.name} ×${i.qty} <button type="button" class="btn btn-sm p-0 text-danger" onclick="kioskRemove('${i.id}')"><i class="bi bi-x-circle"></i></button>`
        ).join(' | ');
        
        document.querySelectorAll('.kiosk-card').forEach(c => {
            const inCart = kioskCart.find(i => i.id === c.dataset.id);
            c.classList.toggle('in-cart', !!inCart);
        });
    }
    
    function kioskRemove(id) {
        const item = kioskCart.find(i => i.id === id);
        if (item) { item.qty--; if (item.qty <= 0) kioskCart = kioskCart.filter(i => i.id !== id); }
        renderKiosk();
    }
    
    function kioskFilter(catId, el) {
        document.querySelectorAll('.cat-tab').forEach(t => t.classList.remove('active'));
        el.classList.add('active');
        document.querySelectorAll('.kiosk-card').forEach(c => {
            c.style.display = (catId === 'all' || c.dataset.cat === catId) ? '' : 'none';
        });
    }
    </script>
    
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php exit; // Kiosk has its own layout, skip footer ?>
