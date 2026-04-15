<?php
$pageTitle = 'Kiosk';
$db = getDB();

// Kiosk outlet selection
$kioskOutlet = $_GET['outlet'] ?? '';

// Handle kiosk order
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'kiosk_order') {
    $items = json_decode($_POST['cart_items'] ?? '[]', true);
    $outletId = (int)$_POST['outlet_id'];
    $orderType = $_POST['order_type'] ?? 'dine-in';
    $tableId = $_POST['table_id'] ?: null;
    $customerName = trim($_POST['customer_name'] ?? 'Guest');
    $customerPhone = trim($_POST['customer_phone'] ?? '');
    $customerEmail = trim($_POST['customer_email'] ?? '');
    $notes = trim($_POST['notes'] ?? '');

    if (empty($items) || !$outletId) {
        flash('Order gagal - keranjang kosong!', 'error');
        header('Location: ?p=kiosk&outlet=' . $outletId); exit;
    }

    $subtotal = 0;
    foreach ($items as $item) { $subtotal += $item['price'] * $item['qty']; }

    $orderNum = 'K-' . date('Ymd') . '-' . str_pad(rand(1,9999), 4, '0', STR_PAD_LEFT);

    $db->beginTransaction();
    try {
        // Auto-create or find customer
        $customerId = null;
        $tempPassword = null;
        if ($customerEmail) {
            $existQ = $db->prepare("SELECT id FROM customers WHERE email=? AND is_active=1");
            $existQ->execute([$customerEmail]);
            $existCust = $existQ->fetch();
            if ($existCust) {
                $customerId = $existCust['id'];
                // Update name/phone if changed
                $db->prepare("UPDATE customers SET name=?, phone=? WHERE id=?")->execute([$customerName, $customerPhone, $customerId]);
            } else {
                // Create new customer with temp password
                $tempPassword = substr(str_shuffle('abcdefghijkmnpqrstuvwxyz23456789'), 0, 8);
                $hashedPw = password_hash($tempPassword, PASSWORD_DEFAULT);
                $db->prepare("INSERT INTO customers (name, phone, email, password) VALUES (?,?,?,?)")
                   ->execute([$customerName, $customerPhone, $customerEmail, $hashedPw]);
                $customerId = $db->lastInsertId();
            }
        } elseif ($customerName !== 'Guest') {
            $db->prepare("INSERT INTO customers (name, phone) VALUES (?,?)")
               ->execute([$customerName, $customerPhone]);
            $customerId = $db->lastInsertId();
        }

        // Create order
        $stmt = $db->prepare("INSERT INTO pos_orders (order_number, outlet_id, customer_id, table_id, order_type, subtotal, total, status, notes, source) VALUES (?,?,?,?,?,?,?,?,?,?)");
        $stmt->execute([$orderNum, $outletId, $customerId, $tableId, $orderType, $subtotal, $subtotal, 'pending', $notes . ($customerName !== 'Guest' ? " | $customerName" : ''), 'kiosk']);
        $orderId = $db->lastInsertId();

        // Create order items & reduce stock
        foreach ($items as $item) {
            $db->prepare("INSERT INTO pos_order_items (order_id, product_id, product_name, quantity, unit_price, subtotal) VALUES (?,?,?,?,?,?)")
               ->execute([$orderId, $item['id'], $item['name'], $item['qty'], $item['price'], $item['price'] * $item['qty']]);
            $db->prepare("UPDATE product_stock SET stock = GREATEST(0, stock - ?) WHERE product_id = ? AND outlet_id = ?")
               ->execute([$item['qty'], $item['id'], $outletId]);
        }

        // Update table status
        if ($tableId) {
            $db->prepare("UPDATE `tables` SET status='occupied' WHERE id=?")->execute([$tableId]);
        }

        $db->commit();

        // Build success params
        $successParams = '&success=' . urlencode($orderNum) . '&total=' . $subtotal;
        if ($tempPassword && $customerEmail) {
            $successParams .= '&new_email=' . urlencode($customerEmail) . '&new_pass=' . urlencode($tempPassword);
        }
        header('Location: ?p=kiosk&outlet=' . $outletId . $successParams);
        exit;
    } catch (Exception $e) {
        $db->rollBack();
        flash('Gagal membuat pesanan: ' . $e->getMessage(), 'error');
        header('Location: ?p=kiosk&outlet=' . $outletId); exit;
    }
}

$outlets = getOutlets();
$categories = $db->query("SELECT * FROM product_categories WHERE is_active=1 ORDER BY name")->fetchAll();

$products = [];
$tables = [];
if ($kioskOutlet) {
    $stmt = $db->prepare("SELECT p.*, pc.name as category_name, pc.icon as category_icon, COALESCE(ps.stock,0) as stock FROM products p LEFT JOIN product_categories pc ON p.category_id = pc.id LEFT JOIN product_stock ps ON p.id = ps.product_id AND ps.outlet_id = ? WHERE p.is_active=1 AND COALESCE(ps.stock,0) > 0 ORDER BY pc.name, p.name");
    $stmt->execute([$kioskOutlet]);
    $products = $stmt->fetchAll();

    $tblQ = $db->prepare("SELECT * FROM `tables` WHERE outlet_id=? AND is_active=1 AND status='available' ORDER BY area, table_number");
    $tblQ->execute([$kioskOutlet]);
    $tables = $tblQ->fetchAll();
}

$successOrder = $_GET['success'] ?? '';
$orderTotal = $_GET['total'] ?? '';
$newEmail = $_GET['new_email'] ?? '';
$newPass = $_GET['new_pass'] ?? '';
$currentOutletName = '';
foreach ($outlets as $o) { if ($o['id'] == $kioskOutlet) $currentOutletName = $o['name']; }
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kiosk - Qyudimsum</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { font-family: 'Plus Jakarta Sans', sans-serif; margin: 0; padding: 0; box-sizing: border-box; }
        body { background: #f8f8f8; min-height: 100vh; overflow-x: hidden; }
        .kiosk-header { background: linear-gradient(135deg, #B91C1C 0%, #991b1b 100%); color: #fff; padding: 1.2rem 1.5rem; position: sticky; top: 0; z-index: 100; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 4px 20px rgba(0,0,0,0.15); }
        .kiosk-header h1 { font-size: 1.3rem; font-weight: 800; }
        .kiosk-body { max-width: 1200px; margin: 0 auto; padding: 1rem; padding-bottom: 160px; }
        .cat-tabs { display: flex; gap: 0.5rem; overflow-x: auto; padding: 0.75rem 0; }
        .cat-tabs::-webkit-scrollbar { height: 0; }
        .cat-tab { padding: 0.6rem 1.5rem; border-radius: 30px; background: #fff; border: 2px solid #e5e7eb; cursor: pointer; font-weight: 700; font-size: 0.9rem; white-space: nowrap; transition: all 0.2s; box-shadow: 0 2px 6px rgba(0,0,0,0.04); }
        .cat-tab.active { background: #B91C1C; color: #fff; border-color: #B91C1C; box-shadow: 0 4px 12px rgba(185,28,28,0.3); }
        .kiosk-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 1rem; margin-top: 0.5rem; }
        .kiosk-card { background: #fff; border-radius: 16px; padding: 1.2rem 1rem; text-align: center; cursor: pointer; transition: all 0.2s; border: 2px solid transparent; box-shadow: 0 2px 10px rgba(0,0,0,0.05); position: relative; }
        .kiosk-card:hover { border-color: #B91C1C; transform: translateY(-4px); box-shadow: 0 8px 24px rgba(0,0,0,0.1); }
        .kiosk-card.in-cart { border-color: #B91C1C; background: #fef2f2; }
        .kiosk-card.in-cart::after { content: attr(data-qty); position: absolute; top: -8px; right: -8px; background: #B91C1C; color: #fff; border-radius: 50%; width: 28px; height: 28px; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 0.8rem; box-shadow: 0 2px 8px rgba(185,28,28,0.4); }
        .k-icon { width: 80px; height: 80px; background: linear-gradient(135deg, #fef2f2, #fff1f2); border-radius: 16px; margin: 0 auto 0.75rem; display: flex; align-items: center; justify-content: center; font-size: 2.2rem; color: #B91C1C; }
        .k-name { font-weight: 700; font-size: 0.95rem; margin-bottom: 0.3rem; color: #1a1a1a; }
        .k-price { color: #B91C1C; font-weight: 800; font-size: 1.1rem; }
        .k-stock { font-size: 0.7rem; color: #999; margin-top: 0.2rem; }

        /* Floating Cart Bar */
        .kiosk-cart { position: fixed; bottom: 0; left: 0; right: 0; background: #fff; box-shadow: 0 -4px 30px rgba(0,0,0,0.12); z-index: 200; transition: transform 0.3s ease; border-radius: 20px 20px 0 0; }
        .kiosk-cart.empty { transform: translateY(100%); }
        .cart-main { padding: 1rem 1.5rem; }
        .cart-summary { display: flex; justify-content: space-between; align-items: center; }
        .cart-detail { padding: 0 1.5rem 1rem; max-height: 40vh; overflow-y: auto; }
        .cart-item-row { display: flex; justify-content: space-between; align-items: center; padding: 0.5rem 0; border-bottom: 1px solid #f3f3f3; }
        .cart-qty { display: flex; align-items: center; gap: 0.4rem; }
        .cart-qty button { width: 32px; height: 32px; border-radius: 50%; border: 2px solid #ddd; background: #fff; font-weight: 700; font-size: 1rem; cursor: pointer; display: flex; align-items: center; justify-content: center; }
        .cart-qty button:hover { border-color: #B91C1C; color: #B91C1C; }

        /* Success Overlay */
        .success-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.6); z-index: 1000; display: flex; align-items: center; justify-content: center; backdrop-filter: blur(4px); }
        .success-card { background: #fff; border-radius: 24px; padding: 2.5rem 2rem; text-align: center; max-width: 420px; width: 90%; box-shadow: 0 20px 60px rgba(0,0,0,0.2); }
        .success-icon { width: 80px; height: 80px; background: linear-gradient(135deg, #10b981, #059669); border-radius: 50%; margin: 0 auto 1.5rem; display: flex; align-items: center; justify-content: center; box-shadow: 0 8px 24px rgba(16,185,129,0.3); }
        .login-info-box { background: #f0fdf4; border: 2px solid #86efac; border-radius: 12px; padding: 1rem; margin: 1rem 0; text-align: left; }

        /* Outlet Selection */
        .outlet-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 1.5rem; max-width: 800px; margin: 3rem auto; }
        .outlet-card { background: #fff; border-radius: 20px; padding: 2rem; text-align: center; cursor: pointer; transition: all 0.2s; border: 2px solid transparent; box-shadow: 0 4px 16px rgba(0,0,0,0.06); text-decoration: none; color: inherit; }
        .outlet-card:hover { border-color: #B91C1C; transform: translateY(-4px); box-shadow: 0 8px 30px rgba(0,0,0,0.1); }
        .outlet-icon { width: 80px; height: 80px; background: linear-gradient(135deg, #fef2f2, #fce7f3); border-radius: 20px; margin: 0 auto 1rem; display: flex; align-items: center; justify-content: center; }

        /* Checkout Form */
        .checkout-section { background: #fff; border-radius: 16px; padding: 1.5rem; margin-bottom: 1rem; box-shadow: 0 2px 10px rgba(0,0,0,0.04); }
        .checkout-section h6 { font-weight: 700; margin-bottom: 0.75rem; color: #333; }
        .table-card { border: 2px solid #e5e7eb; border-radius: 12px; padding: 0.75rem; text-align: center; cursor: pointer; transition: all 0.15s; }
        .table-card.selected { border-color: #B91C1C; background: #fef2f2; }
        .table-card:hover { border-color: #B91C1C; }

        .back-link { color: rgba(255,255,255,0.8); text-decoration: none; font-size: 0.9rem; }
        .back-link:hover { color: #fff; }

        @media (max-width: 600px) {
            .kiosk-grid { grid-template-columns: repeat(2, 1fr); gap: 0.75rem; }
            .kiosk-card { padding: 0.8rem; }
            .k-icon { width: 60px; height: 60px; font-size: 1.5rem; }
        }
    </style>
</head>
<body>

<?php if ($successOrder): ?>
<div class="success-overlay">
    <div class="success-card">
        <div class="success-icon"><i class="bi bi-check-lg text-white" style="font-size:2.5rem;"></i></div>
        <h3 class="fw-bold mb-1">Pesanan Berhasil!</h3>
        <p class="text-muted">Nomor pesanan:</p>
        <h2 class="text-danger fw-bold mb-2"><?= sanitize($successOrder) ?></h2>
        <div class="display-6 fw-bold text-dark mb-3"><?= formatRupiah($orderTotal) ?></div>
        <p class="text-muted">Silakan menunggu di tempat duduk Anda. Pesanan sedang diproses.</p>

        <?php if ($newEmail && $newPass): ?>
        <div class="login-info-box">
            <h6 class="fw-bold text-success mb-2"><i class="bi bi-envelope-check me-2"></i>Akun Anda Sudah Dibuat!</h6>
            <p class="small mb-1">Gunakan data berikut untuk login dan track pesanan:</p>
            <div class="mb-1"><strong>Email:</strong> <?= sanitize($newEmail) ?></div>
            <div class="mb-1"><strong>Password:</strong> <code style="background:#ddd;padding:2px 6px;border-radius:4px;"><?= sanitize($newPass) ?></code></div>
            <p class="small text-muted mt-2 mb-0">Simpan informasi ini. Anda bisa login untuk melihat riwayat pesanan.</p>
        </div>
        <?php endif; ?>

        <a href="?p=kiosk&outlet=<?= $kioskOutlet ?>" class="btn btn-danger btn-lg w-100 mt-3" style="border-radius:12px;font-weight:700;">
            <i class="bi bi-arrow-repeat me-2"></i>Pesan Lagi
        </a>
    </div>
</div>
<?php endif; ?>

<div class="kiosk-header">
    <div>
        <a href="?p=kiosk" class="back-link"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
        <h1 class="mt-1"><i class="bi bi-display me-2"></i>Self-Order<?php if ($currentOutletName): ?> — <?= sanitize($currentOutletName) ?><?php endif; ?></h1>
    </div>
    <div>
        <?php if ($kioskOutlet): ?>
        <a href="?p=kiosk" class="btn btn-outline-light btn-sm" style="border-radius:20px;margin-right:0.5rem;"><i class="bi bi-geo-alt me-1"></i>Ganti Outlet</a>
        <?php endif; ?>
        <a href="?p=customer_login" class="btn btn-light btn-sm" style="border-radius:20px;border:2px solid #fff;"><i class="bi bi-person-circle me-1"></i>Login</a>
    </div>
</div>

<div class="kiosk-body">
    <?php if (!$kioskOutlet): ?>
    <!-- Outlet Selection -->
    <div class="text-center mt-5">
        <h2 class="fw-bold mb-2">Selamat Datang!</h2>
        <p class="text-muted mb-4">Pilih outlet untuk mulai memesan</p>
        <div class="outlet-grid">
            <?php foreach ($outlets as $o): ?>
            <a href="?p=kiosk&outlet=<?= $o['id'] ?>" class="outlet-card">
                <div class="outlet-icon">
                    <i class="bi bi-shop text-danger" style="font-size:2.5rem;"></i>
                </div>
                <h4 class="fw-bold mb-1"><?= sanitize($o['name']) ?></h4>
                <p class="text-muted small mb-0"><?= sanitize($o['address'] ?? 'Pilih outlet ini') ?></p>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php else: ?>

    <!-- Category Tabs -->
    <div class="cat-tabs">
        <div class="cat-tab active" onclick="kFilter('all', this)">Semua</div>
        <?php foreach ($categories as $cat): ?>
        <div class="cat-tab" onclick="kFilter('<?= $cat['id'] ?>', this)"><?= sanitize($cat['name']) ?></div>
        <?php endforeach; ?>
    </div>

    <!-- Search -->
    <div class="mb-3">
        <input type="text" id="kSearch" class="form-control" placeholder="Cari menu..." style="border-radius:12px;border:2px solid #e5e7eb;" oninput="kSearchFn()">
    </div>

    <!-- Product Grid -->
    <div class="kiosk-grid" id="kGrid">
        <?php foreach ($products as $p): ?>
        <div class="kiosk-card" data-id="<?= $p['id'] ?>" data-name="<?= sanitize($p['name']) ?>" data-price="<?= $p['price'] ?>" data-stock="<?= $p['stock'] ?>" data-cat="<?= $p['category_id'] ?>" onclick="kAdd(this)">
            <?php if(!empty($p['image_url'])): ?>
            <img src="<?= $p['image_url'] ?>" alt="<?= sanitize($p['name']) ?>" class="prod-img" style="width:100%;height:70px;object-fit:cover;border-radius:8px;margin-bottom:0.5rem;">
            <?php else: ?>
            <div class="k-icon"><i class="bi <?= sanitize($p['category_icon'] ?? 'bi-box-seam') ?>"></i></div>
            <?php endif; ?>
            <div class="k-name"><?= sanitize($p['name']) ?></div>
            <div class="k-price"><?= formatRupiah($p['price']) ?></div>
            <div class="k-stock">Tersedia: <?= $p['stock'] ?></div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Floating Cart -->
    <div class="kiosk-cart empty" id="kCart">
        <div class="cart-main">
            <div class="cart-summary">
                <div>
                    <strong><i class="bi bi-cart3 me-1"></i><span id="kCount">0</span> item</strong>
                    <span class="ms-2 h5 mb-0 fw-bold text-danger" id="kTotal">Rp 0</span>
                </div>
                <div>
                    <button class="btn btn-sm btn-outline-secondary me-1" onclick="toggleDetail()" id="btnDetail" style="border-radius:20px;"><i class="bi bi-chevron-up"></i></button>
                    <button class="btn btn-danger" onclick="kCheckout()" style="border-radius:12px;font-weight:700;"><i class="bi bi-bag-check me-1"></i>Pesan Sekarang</button>
                </div>
            </div>
        </div>
        <div class="cart-detail" id="kDetail" style="display:none;"></div>
    </div>

    <!-- Checkout Modal -->
    <div class="modal fade" id="checkoutModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-scrollable modal-dialog-centered">
    <div class="modal-content" style="border-radius:20px;border:0;">
    <form method="post" id="kForm">
        <input type="hidden" name="action" value="kiosk_order">
        <input type="hidden" name="outlet_id" value="<?= $kioskOutlet ?>">
        <input type="hidden" name="cart_items" id="kCartInput">
        <div class="modal-header" style="background:linear-gradient(135deg,#B91C1C,#991b1b);color:#fff;border-radius:20px 20px 0 0;">
            <h5 class="modal-title fw-bold"><i class="bi bi-bag-check me-2"></i>Konfirmasi Pesanan</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
            <!-- Order Type -->
            <div class="checkout-section">
                <h6><i class="bi bi-receipt me-2"></i>Tipe Pesanan</h6>
                <div class="btn-group w-100">
                    <input type="radio" class="btn-check" name="order_type" id="kOt1" value="dine-in" checked>
                    <label class="btn btn-outline-danger" for="kOt1"><i class="bi bi-cup-hot me-1"></i>Makan di Tempat</label>
                    <input type="radio" class="btn-check" name="order_type" id="kOt2" value="takeaway">
                    <label class="btn btn-outline-danger" for="kOt2"><i class="bi bi-bag me-1"></i>Bawa Pulang</label>
                </div>
            </div>

            <!-- Table Selection -->
            <?php if (!empty($tables)): ?>
            <div class="checkout-section" id="tableSection">
                <h6><i class="bi bi-layout-wtf me-2"></i>Pilih Meja</h6>
                <div class="row g-2">
                    <div class="col-4">
                        <div class="table-card selected" onclick="selTable(null, this)">
                            <small class="text-muted">Tanpa Meja</small>
                        </div>
                    </div>
                    <?php foreach ($tables as $t): ?>
                    <div class="col-4">
                        <div class="table-card" onclick="selTable(<?= $t['id'] ?>, this)">
                            <div class="fw-bold"><?= sanitize($t['table_number']) ?></div>
                            <small class="text-muted"><?= $t['area'] ?> · <?= $t['capacity'] ?> orang</small>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <input type="hidden" name="table_id" id="kTableId" value="">
            </div>
            <?php endif; ?>

            <!-- Customer Info -->
            <div class="checkout-section">
                <h6><i class="bi bi-person me-2"></i>Informasi Anda</h6>
                <div class="mb-2"><input type="text" name="customer_name" class="form-control" placeholder="Nama Anda *" required style="border-radius:10px;"></div>
                <div class="mb-2"><input type="tel" name="customer_phone" class="form-control" placeholder="No. HP" style="border-radius:10px;"></div>
                <div class="mb-2">
                    <input type="email" name="customer_email" class="form-control" placeholder="Email (untuk akun & riwayat pesanan)" style="border-radius:10px;">
                    <small class="text-muted"><i class="bi bi-info-circle me-1"></i>Isi email untuk mendapat akun login dan tracking pesanan</small>
                </div>
            </div>

            <!-- Notes -->
            <div class="checkout-section">
                <h6><i class="bi bi-chat-dots me-2"></i>Catatan</h6>
                <textarea name="notes" class="form-control" rows="2" placeholder="Tidak pedas, extra sambal, dll..." style="border-radius:10px;"></textarea>
            </div>

            <!-- Order Summary -->
            <div class="checkout-section" style="background:#fef2f2;">
                <h6><i class="bi bi-receipt-cutoff me-2"></i>Ringkasan</h6>
                <div id="kSummary"></div>
                <hr>
                <div class="d-flex justify-content-between">
                    <span class="h5 fw-bold">Total</span>
                    <span class="h5 fw-bold text-danger" id="kModalTotal">Rp 0</span>
                </div>
            </div>
        </div>
        <div class="modal-footer" style="border-top:0;padding:1rem 1.5rem 1.5rem;">
            <button type="button" class="btn btn-light btn-lg" data-bs-dismiss="modal" style="border-radius:12px;flex:1;">Batal</button>
            <button type="submit" class="btn btn-danger btn-lg" style="border-radius:12px;flex:2;font-weight:700;">
                <i class="bi bi-check-circle me-2"></i>Konfirmasi Pesanan
            </button>
        </div>
    </form>
    </div>
    </div>
    </div>

    <script>
    let cart = [];
    let detailOpen = false;
    function fRp(n) { return 'Rp ' + Math.round(n).toLocaleString('id-ID'); }

    function kAdd(el) {
        const id = el.dataset.id, name = el.dataset.name, price = parseFloat(el.dataset.price), stock = parseInt(el.dataset.stock);
        const ex = cart.find(i => i.id === id);
        if (ex) { if (ex.qty >= stock) return; ex.qty++; } 
        else { cart.push({ id, name, price, qty: 1, stock }); }
        render();
    }

    function kQty(id, d) {
        const item = cart.find(i => i.id === id);
        if (!item) return;
        item.qty += d;
        if (item.qty <= 0) cart = cart.filter(i => i.id !== id);
        else if (item.qty > item.stock) item.qty = item.stock;
        render();
    }

    function render() {
        const total = cart.reduce((s,i) => s + i.price * i.qty, 0);
        const count = cart.reduce((s,i) => s + i.qty, 0);
        const el = document.getElementById('kCart');
        
        if (count === 0) { el.classList.add('empty'); return; }
        el.classList.remove('empty');
        
        document.getElementById('kCount').textContent = count;
        document.getElementById('kTotal').textContent = fRp(total);

        // Update detail
        let html = '';
        cart.forEach(i => {
            html += '<div class="cart-item-row"><div><strong class="small">' + i.name + '</strong><div class="text-muted" style="font-size:0.75rem">' + fRp(i.price) + ' x ' + i.qty + '</div></div><div class="cart-qty"><button type="button" onclick="kQty(\'' + i.id + '\',-1)">−</button><span class="fw-bold">' + i.qty + '</span><button type="button" onclick="kQty(\'' + i.id + '\',1)">+</button></div></div>';
        });
        document.getElementById('kDetail').innerHTML = html;

        // Update product cards
        document.querySelectorAll('.kiosk-card').forEach(c => {
            const inCart = cart.find(i => i.id === c.dataset.id);
            c.classList.toggle('in-cart', !!inCart);
            if (inCart) c.setAttribute('data-qty', inCart.qty);
        });
    }

    function toggleDetail() {
        detailOpen = !detailOpen;
        document.getElementById('kDetail').style.display = detailOpen ? 'block' : 'none';
        document.getElementById('btnDetail').innerHTML = detailOpen ? '<i class="bi bi-chevron-down"></i>' : '<i class="bi bi-chevron-up"></i>';
    }

    function kFilter(catId, el) {
        document.querySelectorAll('.cat-tab').forEach(t => t.classList.remove('active'));
        el.classList.add('active');
        document.querySelectorAll('.kiosk-card').forEach(c => {
            c.style.display = (catId === 'all' || c.dataset.cat === catId) ? '' : 'none';
        });
    }

    function kSearchFn() {
        const q = document.getElementById('kSearch').value.toLowerCase();
        document.querySelectorAll('.kiosk-card').forEach(c => {
            c.style.display = c.dataset.name.toLowerCase().includes(q) ? '' : 'none';
        });
    }

    function selTable(id, el) {
        document.querySelectorAll('.table-card').forEach(c => c.classList.remove('selected'));
        el.classList.add('selected');
        document.getElementById('kTableId').value = id || '';
    }

    function kCheckout() {
        if (cart.length === 0) return;
        const total = cart.reduce((s,i) => s + i.price * i.qty, 0);
        document.getElementById('kCartInput').value = JSON.stringify(cart);
        document.getElementById('kModalTotal').textContent = fRp(total);
        
        let summary = '';
        cart.forEach(i => {
            summary += '<div class="d-flex justify-content-between mb-1"><span class="small">' + i.name + ' x' + i.qty + '</span><span class="small fw-semibold">' + fRp(i.price * i.qty) + '</span></div>';
        });
        document.getElementById('kSummary').innerHTML = summary;
        
        new bootstrap.Modal(document.getElementById('checkoutModal')).show();
    }
    </script>

    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php exit; ?>
