<?php
$pageTitle = 'POS';
$db = getDB();
$user = getCurrentUser();
$userRole = $user['role'];
$userOutletId = $user['outlet_id'] ?? null;

// Determine which outlet to use
$selectedOutlet = $_GET['outlet'] ?? $userOutletId;
if (in_array($userRole, ['kasir','staff']) && $userOutletId) {
    $selectedOutlet = $userOutletId; // kasir locked to their outlet
}

// Handle POS order submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'checkout') {
    $items = json_decode($_POST['cart_items'] ?? '[]', true);
    $outletId = (int)$_POST['outlet_id'];
    $orderType = $_POST['order_type'] ?? 'dine-in';
    $paymentMethodId = (int)$_POST['payment_method_id'];
    $paymentAmount = (float)$_POST['payment_amount'];
    $tableId = $_POST['table_id'] ?: null;
    $customerId = $_POST['customer_id'] ?: null;
    $notes = trim($_POST['notes'] ?? '');
    
    if (empty($items)) {
        flash('Keranjang kosong!', 'error');
        header('Location: ?p=pos'); exit;
    }
    
    // Calculate totals
    $subtotal = 0;
    foreach ($items as $item) {
        $subtotal += $item['price'] * $item['qty'];
    }
    
    // Get tax
    $taxRate = (float)($db->query("SELECT sval FROM settings WHERE skey='tax_rate'")->fetchColumn() ?: 0);
    $tax = $subtotal * $taxRate / 100;
    $total = $subtotal + $tax;
    $change = $paymentAmount - $total;
    
    // Generate order number
    $orderNum = 'POS-' . date('Ymd') . '-' . str_pad(rand(1,9999), 4, '0', STR_PAD_LEFT);
    
    $db->beginTransaction();
    try {
        // Create order
        $stmt = $db->prepare("INSERT INTO pos_orders (order_number, outlet_id, staff_id, customer_id, table_id, order_type, subtotal, tax, total, payment_method_id, payment_amount, change_amount, status, notes) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
        $stmt->execute([$orderNum, $outletId, $user['id'], $customerId, $tableId, $orderType, $subtotal, $tax, $total, $paymentMethodId, $paymentAmount, max(0,$change), 'completed', $notes]);
        $orderId = $db->lastInsertId();
        
        // Create order items & reduce stock
        foreach ($items as $item) {
            $itemSubtotal = $item['price'] * $item['qty'];
            $db->prepare("INSERT INTO pos_order_items (order_id, product_id, product_name, quantity, unit_price, subtotal) VALUES (?,?,?,?,?,?)")
               ->execute([$orderId, $item['id'], $item['name'], $item['qty'], $item['price'], $itemSubtotal]);
            
            // Reduce stock
            $db->prepare("UPDATE product_stock SET stock = GREATEST(0, stock - ?) WHERE product_id = ? AND outlet_id = ?")
               ->execute([$item['qty'], $item['id'], $outletId]);
        }
        
        // Update table status if dine-in
        if ($orderType === 'dine-in' && $tableId) {
            $db->prepare("UPDATE `tables` SET status='occupied' WHERE id=?")->execute([$tableId]);
        }
        
        // Auto-create cashflow transaction (income)
        $pmName = $db->prepare("SELECT name FROM payment_methods WHERE id=?");
        $pmName->execute([$paymentMethodId]);
        $pmNameVal = $pmName->fetchColumn() ?: 'POS';
        
        // Get fee info
        $pmInfo = $db->prepare("SELECT fee_type, fee_value FROM payment_methods WHERE id=?");
        $pmInfo->execute([$paymentMethodId]);
        $pmFee = $pmInfo->fetch();
        $feeAmount = 0;
        if ($pmFee) {
            if ($pmFee['fee_type'] === 'percentage') $feeAmount = $total * $pmFee['fee_value'] / 100;
            elseif ($pmFee['fee_type'] === 'flat') $feeAmount = $pmFee['fee_value'];
        }
        
        $db->prepare("INSERT INTO transactions (title, type, amount, fee_amount, category_id, payment_method_id, outlet_id, description, transaction_date, transaction_time, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)")
           ->execute(["POS: $orderNum", 'income', $total, $feeAmount, 1, $paymentMethodId, $outletId, "Order $orderNum via $pmNameVal", date('Y-m-d'), date('H:i:s'), $user['id']]);
        
        $db->commit();
        flash("Order $orderNum berhasil! Total: " . formatRupiah($total) . " | Kembalian: " . formatRupiah(max(0,$change)));
        header('Location: ?p=pos' . ($selectedOutlet ? '&outlet=' . $selectedOutlet : '')); exit;
    } catch (Exception $e) {
        $db->rollBack();
        flash('Gagal memproses order: ' . $e->getMessage(), 'error');
        header('Location: ?p=pos'); exit;
    }
}

// Load data
$outlets = getOutlets();
$paymentMethods = getPaymentMethods();
$categories = $db->query("SELECT * FROM product_categories WHERE is_active=1 ORDER BY name")->fetchAll();
$customers = $db->query("SELECT * FROM customers WHERE is_active=1 ORDER BY name")->fetchAll();

// Products for selected outlet with stock
$productsQuery = "SELECT p.*, pc.name as category_name, pc.icon as category_icon,
    COALESCE(ps.stock, 0) as stock
    FROM products p
    LEFT JOIN product_categories pc ON p.category_id = pc.id
    LEFT JOIN product_stock ps ON p.id = ps.product_id AND ps.outlet_id = ?
    WHERE p.is_active = 1
    ORDER BY pc.name, p.name";
$stmt = $db->prepare($productsQuery);
$stmt->execute([$selectedOutlet ?: 0]);
$products = $stmt->fetchAll();

// Tables for selected outlet
$tables = [];
if ($selectedOutlet) {
    $tblQ = $db->prepare("SELECT * FROM `tables` WHERE outlet_id = ? AND is_active = 1 ORDER BY table_number");
    $tblQ->execute([$selectedOutlet]);
    $tables = $tblQ->fetchAll();
}

// Recent orders
$recentQ = $db->prepare("SELECT po.*, o.name as outlet_name, pm.name as pm_name 
    FROM pos_orders po 
    LEFT JOIN outlets o ON po.outlet_id = o.id 
    LEFT JOIN payment_methods pm ON po.payment_method_id = pm.id
    WHERE po.outlet_id = ? 
    ORDER BY po.created_at DESC LIMIT 10");
$recentQ->execute([$selectedOutlet ?: 0]);
$recentOrders = $recentQ->fetchAll();

// Current outlet info
$currentOutlet = null;
if ($selectedOutlet) {
    $oq = $db->prepare("SELECT * FROM outlets WHERE id=?");
    $oq->execute([$selectedOutlet]);
    $currentOutlet = $oq->fetch();
}

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>

<style>
.pos-container { display: flex; gap: 1rem; min-height: calc(100vh - 140px); }
.pos-products { flex: 1; min-width: 0; }
.pos-cart { width: 380px; flex-shrink: 0; display: flex; flex-direction: column; }
.product-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 0.75rem; }
.product-card { cursor: pointer; transition: all 0.15s; border: 2px solid transparent; border-radius: 12px; padding: 0.75rem; background: #fff; text-align: center; }
.product-card:hover { border-color: #B91C1C; transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
.product-card.out-of-stock { opacity: 0.4; pointer-events: none; }
.product-card .product-name { font-weight: 600; font-size: 0.85rem; margin-bottom: 0.25rem; }
.product-card .product-price { color: #B91C1C; font-weight: 700; font-size: 0.9rem; }
.product-card .product-stock { font-size: 0.7rem; color: #666; }
.cart-panel { background: #fff; border-radius: 12px; box-shadow: 0 2px 12px rgba(0,0,0,0.08); display: flex; flex-direction: column; height: 100%; }
.cart-header { padding: 1rem; border-bottom: 1px solid #eee; }
.cart-items { flex: 1; overflow-y: auto; padding: 0.5rem 1rem; }
.cart-item { display: flex; align-items: center; gap: 0.5rem; padding: 0.5rem 0; border-bottom: 1px solid #f3f3f3; }
.cart-item .item-info { flex: 1; min-width: 0; }
.cart-item .item-name { font-weight: 600; font-size: 0.8rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cart-item .item-price { font-size: 0.75rem; color: #666; }
.qty-control { display: flex; align-items: center; gap: 0.25rem; }
.qty-control button { width: 28px; height: 28px; border-radius: 50%; border: 1px solid #ddd; background: #fff; cursor: pointer; font-size: 0.9rem; display: flex; align-items: center; justify-content: center; }
.qty-control button:hover { background: #f5f5f5; }
.qty-control span { width: 24px; text-align: center; font-weight: 600; font-size: 0.85rem; }
.cart-footer { padding: 1rem; border-top: 1px solid #eee; background: #fafafa; border-radius: 0 0 12px 12px; }
.category-chips { display: flex; gap: 0.5rem; overflow-x: auto; padding-bottom: 0.5rem; margin-bottom: 1rem; }
.category-chip { padding: 0.4rem 1rem; border-radius: 20px; border: 1px solid #ddd; background: #fff; cursor: pointer; font-size: 0.8rem; white-space: nowrap; transition: all 0.15s; }
.category-chip.active { background: #B91C1C; color: #fff; border-color: #B91C1C; }
.category-chip:hover:not(.active) { border-color: #B91C1C; color: #B91C1C; }
@media (max-width: 768px) {
    .pos-container { flex-direction: column; }
    .pos-cart { width: 100%; }
    .product-grid { grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); }
}
</style>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h4 class="mb-0"><i class="bi bi-cart3 me-2"></i>Kasir (POS)</h4>
        <?php if ($currentOutlet): ?>
        <small class="text-muted"><?= sanitize($currentOutlet['name']) ?></small>
        <?php endif; ?>
    </div>
    <?php if (isOwnerOrAdmin()): ?>
    <form class="d-flex gap-2">
        <input type="hidden" name="p" value="pos">
        <select name="outlet" class="form-select form-select-sm" style="width:200px" onchange="this.form.submit()">
            <option value="">Pilih Outlet</option>
            <?php foreach ($outlets as $o): ?>
            <option value="<?= $o['id'] ?>" <?= $selectedOutlet == $o['id'] ? 'selected' : '' ?>><?= sanitize($o['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </form>
    <?php endif; ?>
</div>

<?php if (!$selectedOutlet): ?>
<div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-2"></i>Pilih outlet terlebih dahulu untuk memulai POS.</div>
<?php else: ?>

<div class="pos-container">
    <!-- Products Panel -->
    <div class="pos-products">
        <div class="mb-2">
            <input type="text" id="posSearch" class="form-control form-control-sm" placeholder="Cari produk..." oninput="filterProducts()">
        </div>
        <div class="category-chips" id="categoryChips">
            <button class="category-chip active" onclick="selectCategory('all', this)">Semua</button>
            <?php foreach ($categories as $cat): ?>
            <button class="category-chip" onclick="selectCategory('<?= $cat['id'] ?>', this)"><?= sanitize($cat['name']) ?></button>
            <?php endforeach; ?>
        </div>
        <div class="product-grid" id="productGrid">
            <?php foreach ($products as $p): ?>
            <div class="product-card <?= $p['stock'] <= 0 ? 'out-of-stock' : '' ?>" 
                 data-id="<?= $p['id'] ?>" 
                 data-name="<?= sanitize($p['name']) ?>" 
                 data-price="<?= $p['price'] ?>" 
                 data-stock="<?= $p['stock'] ?>"
                 data-category="<?= $p['category_id'] ?>"
                 onclick="addToCart(this)">
                <?php if ($p['image_url']): ?>
                <img src="<?= sanitize($p['image_url']) ?>" alt="" style="width:60px;height:60px;object-fit:cover;border-radius:8px;margin-bottom:0.5rem;">
                <?php else: ?>
                <div style="width:60px;height:60px;background:#f5f5f5;border-radius:8px;margin:0 auto 0.5rem;display:flex;align-items:center;justify-content:center;">
                    <i class="bi bi-box-seam text-muted" style="font-size:1.5rem;"></i>
                </div>
                <?php endif; ?>
                <div class="product-name"><?= sanitize($p['name']) ?></div>
                <div class="product-price"><?= formatRupiah($p['price']) ?></div>
                <div class="product-stock">Stok: <?= $p['stock'] ?></div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Cart Panel -->
    <div class="pos-cart">
        <div class="cart-panel">
            <div class="cart-header">
                <h6 class="mb-0"><i class="bi bi-cart3 me-2"></i>Keranjang <span id="cartCount" class="badge bg-danger">0</span></h6>
            </div>
            <div class="cart-items" id="cartItems">
                <div class="text-center text-muted py-4" id="cartEmpty">
                    <i class="bi bi-cart-x" style="font-size:2rem;"></i>
                    <p class="mt-2 mb-0">Keranjang kosong</p>
                </div>
            </div>
            <div class="cart-footer">
                <div class="d-flex justify-content-between mb-2">
                    <span>Subtotal</span>
                    <span class="fw-bold" id="cartSubtotal">Rp 0</span>
                </div>
                <div class="d-flex justify-content-between mb-2" id="cartTaxRow" style="display:none!important;">
                    <span>Pajak (<?= $taxRate ?? 0 ?>%)</span>
                    <span id="cartTax">Rp 0</span>
                </div>
                <div class="d-flex justify-content-between mb-3 h5">
                    <span>Total</span>
                    <span class="fw-bold text-danger" id="cartTotal">Rp 0</span>
                </div>
                <button class="btn btn-danger w-100" id="btnCheckout" onclick="openCheckout()" disabled>
                    <i class="bi bi-credit-card me-2"></i>Proses Pembayaran
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Recent Orders -->
<div class="mt-4">
    <h6><i class="bi bi-clock-history me-2"></i>Pesanan Terakhir</h6>
    <div class="table-responsive"><table class="table table-sm table-hover">
    <thead class="table-light"><tr><th>Order#</th><th>Tipe</th><th>Total</th><th>Bayar</th><th>Status</th><th>Waktu</th></tr></thead>
    <tbody>
    <?php foreach ($recentOrders as $ro): ?>
    <tr>
        <td><code><?= sanitize($ro['order_number']) ?></code></td>
        <td><span class="badge bg-light text-dark"><?= $ro['order_type'] ?></span></td>
        <td class="fw-semibold"><?= formatRupiah($ro['total']) ?></td>
        <td><?= sanitize($ro['pm_name'] ?? '-') ?></td>
        <td><span class="badge <?= $ro['status']==='completed'?'bg-success':($ro['status']==='canceled'?'bg-danger':'bg-warning') ?>"><?= ucfirst($ro['status']) ?></span></td>
        <td><?= date('H:i', strtotime($ro['created_at'])) ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody></table></div>
</div>

<!-- Checkout Modal -->
<div class="modal fade" id="checkoutModal" tabindex="-1">
<div class="modal-dialog modal-dialog-scrollable">
<div class="modal-content">
<form method="post" id="checkoutForm">
<input type="hidden" name="action" value="checkout">
<input type="hidden" name="outlet_id" value="<?= $selectedOutlet ?>">
<input type="hidden" name="cart_items" id="checkoutCartItems">
<div class="modal-header">
    <h5 class="modal-title"><i class="bi bi-credit-card me-2"></i>Checkout</h5>
    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
</div>
<div class="modal-body">
    <div class="mb-3">
        <label class="form-label fw-semibold">Tipe Pesanan *</label>
        <div class="btn-group w-100">
            <input type="radio" class="btn-check" name="order_type" id="ot_dinein" value="dine-in" checked>
            <label class="btn btn-outline-danger" for="ot_dinein"><i class="bi bi-cup-hot me-1"></i>Dine In</label>
            <input type="radio" class="btn-check" name="order_type" id="ot_takeaway" value="takeaway">
            <label class="btn btn-outline-danger" for="ot_takeaway"><i class="bi bi-bag me-1"></i>Takeaway</label>
            <input type="radio" class="btn-check" name="order_type" id="ot_delivery" value="delivery">
            <label class="btn btn-outline-danger" for="ot_delivery"><i class="bi bi-truck me-1"></i>Delivery</label>
        </div>
    </div>
    <div class="row g-2 mb-3">
        <div class="col-6">
            <label class="form-label">Meja</label>
            <select name="table_id" class="form-select form-select-sm">
                <option value="">-- Tanpa meja --</option>
                <?php foreach ($tables as $t): ?>
                <option value="<?= $t['id'] ?>"><?= sanitize($t['table_number']) ?> (<?= $t['area'] ?>) <?= $t['status']!=='available'?'['.$t['status'].']':'' ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6">
            <label class="form-label">Customer</label>
            <select name="customer_id" class="form-select form-select-sm">
                <option value="">-- Walk-in --</option>
                <?php foreach ($customers as $c): ?>
                <option value="<?= $c['id'] ?>"><?= sanitize($c['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    <div class="mb-3">
        <label class="form-label fw-semibold">Metode Pembayaran *</label>
        <div class="row g-2">
            <?php foreach ($paymentMethods as $pm): ?>
            <div class="col-6">
                <input type="radio" class="btn-check" name="payment_method_id" id="pm_<?= $pm['id'] ?>" value="<?= $pm['id'] ?>" <?= $pm['name']==='Tunai'?'checked':'' ?>>
                <label class="btn btn-outline-secondary btn-sm w-100" for="pm_<?= $pm['id'] ?>">
                    <?= sanitize($pm['name']) ?>
                    <?php if ($pm['fee_type'] !== 'none'): ?>
                    <small class="d-block text-muted"><?= $pm['fee_type']==='percentage' ? $pm['fee_value'].'%' : formatRupiah($pm['fee_value']) ?></small>
                    <?php endif; ?>
                </label>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="mb-3">
        <label class="form-label fw-semibold">Total: <span id="checkoutTotal" class="text-danger">Rp 0</span></label>
        <input type="number" name="payment_amount" id="paymentAmount" class="form-control" placeholder="Jumlah bayar" required min="0" oninput="calcChange()">
        <div class="mt-1" id="changeDisplay" style="display:none;">
            <span class="badge bg-success" id="changeAmount">Kembalian: Rp 0</span>
        </div>
        <div class="d-flex gap-1 mt-2 flex-wrap" id="quickPayButtons"></div>
    </div>
    <div class="mb-3">
        <label class="form-label">Catatan</label>
        <textarea name="notes" class="form-control form-control-sm" rows="2" placeholder="Catatan pesanan..."></textarea>
    </div>
</div>
<div class="modal-footer">
    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
    <button type="submit" class="btn btn-danger" id="btnConfirmCheckout"><i class="bi bi-check-lg me-1"></i>Konfirmasi</button>
</div>
</form>
</div>
</div>
</div>

<script>
let cart = [];
const TAX_RATE = <?= $taxRate ?? 0 ?>;

function formatRp(n) { return 'Rp ' + Math.round(n).toLocaleString('id-ID'); }

function addToCart(el) {
    const id = el.dataset.id;
    const name = el.dataset.name;
    const price = parseFloat(el.dataset.price);
    const stock = parseInt(el.dataset.stock);
    
    const existing = cart.find(i => i.id === id);
    if (existing) {
        if (existing.qty >= stock) { alert('Stok tidak cukup!'); return; }
        existing.qty++;
    } else {
        cart.push({ id, name, price, qty: 1, stock });
    }
    renderCart();
}

function updateQty(id, delta) {
    const item = cart.find(i => i.id === id);
    if (!item) return;
    item.qty += delta;
    if (item.qty <= 0) { cart = cart.filter(i => i.id !== id); }
    else if (item.qty > item.stock) { item.qty = item.stock; alert('Stok tidak cukup!'); }
    renderCart();
}

function removeItem(id) { cart = cart.filter(i => i.id !== id); renderCart(); }

function renderCart() {
    const container = document.getElementById('cartItems');
    const emptyEl = document.getElementById('cartEmpty');
    
    if (cart.length === 0) {
        container.innerHTML = '<div class="text-center text-muted py-4" id="cartEmpty"><i class="bi bi-cart-x" style="font-size:2rem;"></i><p class="mt-2 mb-0">Keranjang kosong</p></div>';
        document.getElementById('cartCount').textContent = '0';
        document.getElementById('cartSubtotal').textContent = 'Rp 0';
        document.getElementById('cartTotal').textContent = 'Rp 0';
        document.getElementById('btnCheckout').disabled = true;
        return;
    }
    
    let html = '';
    let subtotal = 0;
    cart.forEach(item => {
        const itemTotal = item.price * item.qty;
        subtotal += itemTotal;
        html += `<div class="cart-item">
            <div class="item-info">
                <div class="item-name">${item.name}</div>
                <div class="item-price">${formatRp(item.price)} × ${item.qty} = ${formatRp(itemTotal)}</div>
            </div>
            <div class="qty-control">
                <button type="button" onclick="updateQty('${item.id}', -1)">−</button>
                <span>${item.qty}</span>
                <button type="button" onclick="updateQty('${item.id}', 1)">+</button>
                <button type="button" onclick="removeItem('${item.id}')" style="color:#dc2626;border-color:#fecaca;"><i class="bi bi-trash"></i></button>
            </div>
        </div>`;
    });
    
    container.innerHTML = html;
    const tax = subtotal * TAX_RATE / 100;
    const total = subtotal + tax;
    
    document.getElementById('cartCount').textContent = cart.reduce((s,i) => s + i.qty, 0);
    document.getElementById('cartSubtotal').textContent = formatRp(subtotal);
    document.getElementById('cartTotal').textContent = formatRp(total);
    document.getElementById('btnCheckout').disabled = false;
    
    if (TAX_RATE > 0) {
        document.getElementById('cartTaxRow').style.display = 'flex';
        document.getElementById('cartTax').textContent = formatRp(tax);
    }
}

function selectCategory(catId, el) {
    document.querySelectorAll('.category-chip').forEach(c => c.classList.remove('active'));
    el.classList.add('active');
    document.querySelectorAll('.product-card').forEach(card => {
        if (catId === 'all' || card.dataset.category === catId) {
            card.style.display = '';
        } else {
            card.style.display = 'none';
        }
    });
}

function filterProducts() {
    const q = document.getElementById('posSearch').value.toLowerCase();
    document.querySelectorAll('.product-card').forEach(card => {
        card.style.display = card.dataset.name.toLowerCase().includes(q) ? '' : 'none';
    });
}

function openCheckout() {
    if (cart.length === 0) return;
    const subtotal = cart.reduce((s,i) => s + i.price * i.qty, 0);
    const total = subtotal + (subtotal * TAX_RATE / 100);
    
    document.getElementById('checkoutCartItems').value = JSON.stringify(cart);
    document.getElementById('checkoutTotal').textContent = formatRp(total);
    document.getElementById('paymentAmount').value = Math.round(total);
    
    // Quick pay buttons
    const qp = document.getElementById('quickPayButtons');
    const suggestions = [total, Math.ceil(total/10000)*10000, Math.ceil(total/50000)*50000, 100000, 200000, 500000]
        .filter((v,i,a) => v > 0 && a.indexOf(v) === i).sort((a,b) => a - b).slice(0,6);
    qp.innerHTML = suggestions.map(a => 
        `<button type="button" class="btn btn-sm btn-outline-secondary" onclick="document.getElementById('paymentAmount').value=${Math.round(a)};calcChange()">${formatRp(a)}</button>`
    ).join('');
    
    calcChange();
    new bootstrap.Modal(document.getElementById('checkoutModal')).show();
}

function calcChange() {
    const subtotal = cart.reduce((s,i) => s + i.price * i.qty, 0);
    const total = subtotal + (subtotal * TAX_RATE / 100);
    const paid = parseFloat(document.getElementById('paymentAmount').value) || 0;
    const change = paid - total;
    const display = document.getElementById('changeDisplay');
    const amount = document.getElementById('changeAmount');
    
    if (paid > 0) {
        display.style.display = 'block';
        if (change >= 0) {
            amount.className = 'badge bg-success';
            amount.textContent = 'Kembalian: ' + formatRp(change);
        } else {
            amount.className = 'badge bg-danger';
            amount.textContent = 'Kurang: ' + formatRp(Math.abs(change));
        }
    } else {
        display.style.display = 'none';
    }
}
</script>

<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
