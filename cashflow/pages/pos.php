<?php
$pageTitle = 'POS Kasir';
$db = getDB();
$user = getCurrentUser();
$userRole = $user['role'];
$userOutletId = $user['outlet_id'] ?? null;
$selectedOutlet = $_GET['outlet'] ?? $userOutletId;
if (in_array($userRole, ['kasir','staff']) && $userOutletId) $selectedOutlet = $userOutletId;

// Handle checkout
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'checkout') {
    $items = json_decode($_POST['cart_items'] ?? '[]', true);
    $outletId = (int)$_POST['outlet_id'];
    $orderType = $_POST['order_type'] ?? 'dine-in';
    $pmId = (int)$_POST['payment_method_id'];
    $payAmt = (float)$_POST['payment_amount'];
    $tableId = $_POST['table_id'] ?: null;
    $custId = $_POST['customer_id'] ?: null;
    $notes = trim($_POST['notes'] ?? '');
    if (empty($items)) { flash('Keranjang kosong!','error'); header('Location: ?p=pos&outlet='.$outletId); exit; }
    $subtotal = 0;
    foreach ($items as $it) $subtotal += $it['price'] * $it['qty'];
    $taxRate = (float)($db->query("SELECT sval FROM settings WHERE skey='tax_rate'")->fetchColumn() ?: 0);
    $tax = $subtotal * $taxRate / 100;
    $total = $subtotal + $tax;
    $change = max(0, $payAmt - $total);
    $orderNum = 'POS-' . date('Ymd') . '-' . str_pad(rand(1,9999), 4, '0', STR_PAD_LEFT);
    $db->beginTransaction();
    try {
        $db->prepare("INSERT INTO pos_orders (order_number,outlet_id,staff_id,customer_id,table_id,order_type,subtotal,tax,total,payment_method_id,payment_amount,change_amount,status,notes,source) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
           ->execute([$orderNum,$outletId,$user['id'],$custId,$tableId,$orderType,$subtotal,$tax,$total,$pmId,$payAmt,$change,'completed',$notes,'pos']);
        $orderId = $db->lastInsertId();
        foreach ($items as $it) {
            $db->prepare("INSERT INTO pos_order_items (order_id,product_id,product_name,quantity,unit_price,subtotal) VALUES (?,?,?,?,?,?)")
               ->execute([$orderId,$it['id'],$it['name'],$it['qty'],$it['price'],$it['price']*$it['qty']]);
            $db->prepare("UPDATE product_stock SET stock=GREATEST(0,stock-?) WHERE product_id=? AND outlet_id=?")->execute([$it['qty'],$it['id'],$outletId]);
        }
        if ($orderType==='dine-in' && $tableId) $db->prepare("UPDATE `tables` SET status='occupied' WHERE id=?")->execute([$tableId]);
        autoCreateCashflow($db, $orderId, $orderNum, $total, $outletId, $pmId, $user['id']);
        $db->commit();
        flash("Order $orderNum berhasil! Total: ".formatRupiah($total)." | Kembalian: ".formatRupiah($change));
    } catch (Exception $e) { $db->rollBack(); flash('Gagal: '.$e->getMessage(),'error'); }
    header('Location: ?p=pos&outlet='.$selectedOutlet); exit;
}

$outlets = getOutlets();
$paymentMethods = getPaymentMethods();
$categories = $db->query("SELECT * FROM product_categories WHERE is_active=1 ORDER BY name")->fetchAll();
$customers = $db->query("SELECT * FROM customers WHERE is_active=1 ORDER BY name")->fetchAll();
$products = []; $tables = []; $recentOrders = []; $currentOutlet = null;
if ($selectedOutlet) {
    $stmt = $db->prepare("SELECT p.*,pc.name as cat_name,pc.icon as cat_icon,COALESCE(ps.stock,0) as stock FROM products p LEFT JOIN product_categories pc ON p.category_id=pc.id LEFT JOIN product_stock ps ON p.id=ps.product_id AND ps.outlet_id=? WHERE p.is_active=1 ORDER BY pc.name,p.name");
    $stmt->execute([$selectedOutlet]); $products = $stmt->fetchAll();
    $tQ = $db->prepare("SELECT * FROM `tables` WHERE outlet_id=? AND is_active=1 ORDER BY table_number");
    $tQ->execute([$selectedOutlet]); $tables = $tQ->fetchAll();
    $rQ = $db->prepare("SELECT po.*,pm.name as pm_name FROM pos_orders po LEFT JOIN payment_methods pm ON po.payment_method_id=pm.id WHERE po.outlet_id=? ORDER BY po.created_at DESC LIMIT 8");
    $rQ->execute([$selectedOutlet]); $recentOrders = $rQ->fetchAll();
    $oQ = $db->prepare("SELECT * FROM outlets WHERE id=?"); $oQ->execute([$selectedOutlet]); $currentOutlet = $oQ->fetch();
}
$taxRate = (float)($db->query("SELECT sval FROM settings WHERE skey='tax_rate'")->fetchColumn() ?: 0);

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>
<style>
.wa-container{display:flex;height:calc(100vh - 120px);background:#e5ddd5;border-radius:12px;overflow:hidden;box-shadow:0 2px 20px rgba(0,0,0,.1)}
.wa-sidebar{width:360px;background:#fff;display:flex;flex-direction:column;border-right:1px solid #e0e0e0;flex-shrink:0}
.wa-main{flex:1;display:flex;flex-direction:column;min-width:0;background:#e5ddd5 url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 80 80'%3E%3Cpath d='M0 0h80v80H0z' fill='%23e5ddd5'/%3E%3Cpath d='M20 20h2v2h-2zm20 0h2v2h-2zm20 0h2v2h-2z' fill='%23d4ccbc' opacity='.3'/%3E%3C/svg%3E")}
.wa-header{background:#B91C1C;color:#fff;padding:.75rem 1rem;display:flex;align-items:center;gap:.75rem;flex-shrink:0}
.wa-header h6{margin:0;font-weight:700}
.wa-search{padding:.5rem .75rem;background:#f6f6f6;border-bottom:1px solid #eee}
.wa-search input{width:100%;border:0;background:#fff;border-radius:20px;padding:.5rem 1rem;font-size:.85rem;outline:none;box-shadow:inset 0 1px 3px rgba(0,0,0,.06)}
.wa-cats{display:flex;gap:.4rem;padding:.5rem .75rem;overflow-x:auto;background:#fff;border-bottom:1px solid #eee}
.wa-cats::-webkit-scrollbar{height:0}
.wa-cat{padding:.3rem .8rem;border-radius:16px;font-size:.75rem;font-weight:600;white-space:nowrap;cursor:pointer;border:1.5px solid #ddd;background:#fff;transition:all .15s}
.wa-cat.active{background:#B91C1C;color:#fff;border-color:#B91C1C}
.wa-products{flex:1;overflow-y:auto;padding:.5rem}
.wa-product{display:flex;align-items:center;gap:.75rem;padding:.6rem .75rem;background:#fff;border-radius:10px;margin-bottom:.4rem;cursor:pointer;transition:all .12s;border:1.5px solid transparent}
.wa-product:hover{border-color:#B91C1C;background:#fef2f2}
.wa-product.out{opacity:.35;pointer-events:none}
.wa-product .p-icon{width:44px;height:44px;background:#f8f8f8;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:1.2rem;color:#B91C1C;flex-shrink:0}
.wa-product .p-info{flex:1;min-width:0}
.wa-product .p-name{font-weight:600;font-size:.82rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.wa-product .p-meta{font-size:.7rem;color:#888}
.wa-product .p-price{font-weight:700;color:#B91C1C;font-size:.85rem;white-space:nowrap}
.cart-area{flex:1;overflow-y:auto;padding:1rem}
.cart-empty{text-align:center;padding:3rem 1rem;color:#999}
.cart-item{background:#fff;border-radius:10px;padding:.6rem .75rem;margin-bottom:.5rem;display:flex;align-items:center;gap:.5rem;box-shadow:0 1px 3px rgba(0,0,0,.06)}
.cart-item .ci-info{flex:1;min-width:0}
.cart-item .ci-name{font-weight:600;font-size:.8rem}
.cart-item .ci-price{font-size:.72rem;color:#666}
.qty-ctrl{display:flex;align-items:center;gap:.3rem}
.qty-ctrl button{width:28px;height:28px;border-radius:50%;border:1.5px solid #ddd;background:#fff;font-weight:700;cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:.9rem}
.qty-ctrl button:hover{border-color:#B91C1C;color:#B91C1C}
.qty-ctrl span{width:22px;text-align:center;font-weight:700;font-size:.85rem}
.cart-footer{background:#fff;padding:.75rem 1rem;border-top:1px solid #eee;flex-shrink:0}
.cart-total-row{display:flex;justify-content:space-between;margin-bottom:.5rem}
@media(max-width:768px){
.wa-container{flex-direction:column;height:auto;min-height:calc(100vh - 120px)}
.wa-sidebar{width:100%;max-height:50vh}
.wa-main{min-height:40vh}
}
</style>

<?php if (!$selectedOutlet): ?>
<div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-2"></i>Pilih outlet terlebih dahulu.</div>
<?php if (isOwnerOrAdmin()): ?>
<div class="row g-3">
<?php foreach ($outlets as $o): ?>
<div class="col-md-4"><a href="?p=pos&outlet=<?= $o['id'] ?>" class="card shadow-sm text-decoration-none"><div class="card-body text-center py-4"><i class="bi bi-shop text-danger" style="font-size:2rem"></i><h5 class="mt-2"><?= sanitize($o['name']) ?></h5></div></a></div>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php else: ?>

<div class="d-flex justify-content-between align-items-center mb-2">
    <div>
        <h5 class="mb-0"><i class="bi bi-cart3 me-2 text-danger"></i>POS — <?= sanitize($currentOutlet['name'] ?? '') ?></h5>
    </div>
    <?php if (isOwnerOrAdmin()): ?>
    <form class="d-inline"><input type="hidden" name="p" value="pos">
    <select name="outlet" class="form-select form-select-sm" style="width:180px" onchange="this.form.submit()">
    <?php foreach ($outlets as $o): ?><option value="<?= $o['id'] ?>" <?= $selectedOutlet==$o['id']?'selected':'' ?>><?= sanitize($o['name']) ?></option><?php endforeach; ?>
    </select></form>
    <?php endif; ?>
</div>

<div class="wa-container">
    <!-- Product Sidebar -->
    <div class="wa-sidebar">
        <div class="wa-header"><div style="width:36px;height:36px;background:rgba(255,255,255,.2);border-radius:50%;display:flex;align-items:center;justify-content:center"><i class="bi bi-box-seam"></i></div><h6>Menu (<?= count($products) ?>)</h6></div>
        <div class="wa-search"><input type="text" id="posSearch" placeholder="Cari produk..." oninput="posFilter()"></div>
        <div class="wa-cats">
            <div class="wa-cat active" onclick="posCat('all',this)">Semua</div>
            <?php foreach ($categories as $c): ?><div class="wa-cat" onclick="posCat('<?= $c['id'] ?>',this)"><?= sanitize($c['name']) ?></div><?php endforeach; ?>
        </div>
        <div class="wa-products" id="posGrid">
            <?php foreach ($products as $p): ?>
            <div class="wa-product <?= $p['stock']<=0?'out':'' ?>" data-id="<?= $p['id'] ?>" data-name="<?= sanitize($p['name']) ?>" data-price="<?= $p['price'] ?>" data-stock="<?= $p['stock'] ?>" data-cat="<?= $p['category_id'] ?>" onclick="posAdd(this)">
                <?php if(!empty($p['image_url'])): ?>
                <img src="<?= $p['image_url'] ?>" alt="<?= sanitize($p['name']) ?>" class="p-icon" style="width:44px;height:44px;object-fit:cover;border-radius:10px;">
                <?php else: ?>
                <div class="p-icon"><i class="bi <?= sanitize($p['cat_icon'] ?? 'bi-box-seam') ?>"></i></div>
                <?php endif; ?>
                <div class="p-info">
                    <div class="p-name"><?= sanitize($p['name']) ?></div>
                    <div class="p-meta">Stok: <?= $p['stock'] ?></div>
                </div>
                <div class="p-price"><?= formatRupiah($p['price']) ?></div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <!-- Cart Main Area -->
    <div class="wa-main">
        <div class="wa-header"><div style="width:36px;height:36px;background:rgba(255,255,255,.2);border-radius:50%;display:flex;align-items:center;justify-content:center"><i class="bi bi-cart3"></i></div><h6>Keranjang <span id="posCount" class="badge bg-light text-danger ms-1">0</span></h6></div>
        <div class="cart-area" id="posCart">
            <div class="cart-empty" id="posEmpty"><i class="bi bi-cart-x" style="font-size:3rem"></i><p class="mt-2">Ketuk produk untuk menambahkan</p></div>
        </div>
        <div class="cart-footer">
            <div class="cart-total-row"><span>Subtotal</span><span class="fw-bold" id="posSub">Rp 0</span></div>
            <?php if ($taxRate > 0): ?><div class="cart-total-row"><span>Pajak <?= $taxRate ?>%</span><span id="posTax">Rp 0</span></div><?php endif; ?>
            <div class="cart-total-row h5 mb-2"><span class="fw-bold">Total</span><span class="fw-bold text-danger" id="posTotal">Rp 0</span></div>
            <button class="btn btn-danger w-100" id="posCheckBtn" onclick="posCheckout()" disabled style="border-radius:10px;font-weight:700"><i class="bi bi-credit-card me-2"></i>Bayar</button>
        </div>
    </div>
</div>

<!-- Recent Orders -->
<div class="mt-3"><h6><i class="bi bi-clock-history me-2"></i>Riwayat</h6>
<div class="table-responsive"><table class="table table-sm table-hover"><thead class="table-light"><tr><th>Order</th><th>Tipe</th><th class="text-end">Total</th><th>Bayar</th><th>Status</th><th>Jam</th></tr></thead><tbody>
<?php foreach ($recentOrders as $ro): ?>
<tr><td><code class="small"><?= sanitize($ro['order_number']) ?></code></td><td><span class="badge bg-light text-dark"><?= $ro['order_type'] ?></span></td><td class="text-end fw-semibold"><?= formatRupiah($ro['total']) ?></td><td class="small"><?= sanitize($ro['pm_name'] ?? '-') ?></td><td><span class="badge <?= $ro['status']==='completed'?'bg-success':'bg-warning text-dark' ?>"><?= ucfirst($ro['status']) ?></span></td><td class="small"><?= date('H:i', strtotime($ro['created_at'])) ?></td></tr>
<?php endforeach; ?>
</tbody></table></div></div>

<!-- Checkout Modal -->
<div class="modal fade" id="posModal" tabindex="-1"><div class="modal-dialog modal-dialog-scrollable"><div class="modal-content" style="border-radius:16px;border:0">
<form method="post" id="posForm">
<input type="hidden" name="action" value="checkout"><input type="hidden" name="outlet_id" value="<?= $selectedOutlet ?>"><input type="hidden" name="cart_items" id="posCartInput">
<div class="modal-header" style="background:#B91C1C;color:#fff;border-radius:16px 16px 0 0"><h5 class="modal-title fw-bold"><i class="bi bi-credit-card me-2"></i>Pembayaran</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
<div class="modal-body">
    <div class="mb-3"><label class="form-label fw-semibold">Tipe Pesanan</label>
    <div class="btn-group w-100"><input type="radio" class="btn-check" name="order_type" id="pot1" value="dine-in" checked><label class="btn btn-outline-danger" for="pot1"><i class="bi bi-cup-hot me-1"></i>Dine In</label><input type="radio" class="btn-check" name="order_type" id="pot2" value="takeaway"><label class="btn btn-outline-danger" for="pot2"><i class="bi bi-bag me-1"></i>Take Away</label></div></div>
    <div class="row g-2 mb-3"><div class="col-6"><label class="form-label">Meja</label><select name="table_id" class="form-select form-select-sm"><option value="">--</option><?php foreach ($tables as $t): ?><option value="<?= $t['id'] ?>"><?= sanitize($t['table_number']) ?> (<?= $t['area'] ?>)</option><?php endforeach; ?></select></div>
    <div class="col-6"><label class="form-label">Customer</label><select name="customer_id" class="form-select form-select-sm"><option value="">Walk-in</option><?php foreach ($customers as $c): ?><option value="<?= $c['id'] ?>"><?= sanitize($c['name']) ?></option><?php endforeach; ?></select></div></div>
    <div class="mb-3"><label class="form-label fw-semibold">Metode Bayar</label><div class="row g-2"><?php foreach ($paymentMethods as $pm): ?><div class="col-6"><input type="radio" class="btn-check" name="payment_method_id" id="ppm<?= $pm['id'] ?>" value="<?= $pm['id'] ?>" <?= $pm['name']==='Tunai'?'checked':'' ?>><label class="btn btn-outline-secondary btn-sm w-100" for="ppm<?= $pm['id'] ?>"><?= sanitize($pm['name']) ?><?php if ($pm['fee_type']!=='none'): ?><small class="d-block text-muted"><?= $pm['fee_type']==='percentage'?$pm['fee_value'].'%':formatRupiah($pm['fee_value']) ?></small><?php endif; ?></label></div><?php endforeach; ?></div></div>
    <div class="mb-3"><label class="form-label fw-semibold">Total: <span id="posModalTotal" class="text-danger">Rp 0</span></label><input type="number" name="payment_amount" id="posPay" class="form-control" required min="0" oninput="posCalcChange()"><div class="mt-1" id="posChangeBox" style="display:none"><span class="badge" id="posChange"></span></div>
    <div class="d-flex gap-1 mt-2 flex-wrap" id="posQuick"></div></div>
    <div class="mb-3"><label class="form-label">Catatan</label><textarea name="notes" class="form-control form-control-sm" rows="2"></textarea></div>
</div>
<div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-danger fw-bold"><i class="bi bi-check-lg me-1"></i>Konfirmasi</button></div>
</form></div></div></div>

<script>
let cart=[];const TAX=<?= $taxRate ?>;
function fRp(n){return'Rp '+Math.round(n).toLocaleString('id-ID')}
function posAdd(el){const id=el.dataset.id,name=el.dataset.name,price=+el.dataset.price,stock=+el.dataset.stock;const ex=cart.find(i=>i.id===id);if(ex){if(ex.qty>=stock)return;ex.qty++}else cart.push({id,name,price,qty:1,stock});posRender()}
function posQty(id,d){const i=cart.find(x=>x.id===id);if(!i)return;i.qty+=d;if(i.qty<=0)cart=cart.filter(x=>x.id!==id);else if(i.qty>i.stock)i.qty=i.stock;posRender()}
function posRender(){const c=document.getElementById('posCart');if(!cart.length){c.innerHTML='<div class="cart-empty"><i class="bi bi-cart-x" style="font-size:3rem"></i><p class="mt-2">Ketuk produk untuk menambahkan</p></div>';document.getElementById('posCount').textContent='0';document.getElementById('posSub').textContent='Rp 0';document.getElementById('posTotal').textContent='Rp 0';document.getElementById('posCheckBtn').disabled=true;return}
let h='',sub=0;cart.forEach(i=>{const t=i.price*i.qty;sub+=t;h+=`<div class="cart-item"><div class="ci-info"><div class="ci-name">${i.name}</div><div class="ci-price">${fRp(i.price)} x ${i.qty} = ${fRp(t)}</div></div><div class="qty-ctrl"><button type="button" onclick="posQty('${i.id}',-1)">−</button><span>${i.qty}</span><button type="button" onclick="posQty('${i.id}',1)">+</button></div></div>`});
c.innerHTML=h;const tax=sub*TAX/100,total=sub+tax;
document.getElementById('posCount').textContent=cart.reduce((s,i)=>s+i.qty,0);
document.getElementById('posSub').textContent=fRp(sub);
document.getElementById('posTotal').textContent=fRp(total);
document.getElementById('posCheckBtn').disabled=false}
function posCat(id,el){document.querySelectorAll('.wa-cat').forEach(c=>c.classList.remove('active'));el.classList.add('active');document.querySelectorAll('.wa-product').forEach(c=>{c.style.display=(id==='all'||c.dataset.cat===id)?'':'none'})}
function posFilter(){const q=document.getElementById('posSearch').value.toLowerCase();document.querySelectorAll('.wa-product').forEach(c=>{c.style.display=c.dataset.name.toLowerCase().includes(q)?'':'none'})}
function posCheckout(){if(!cart.length)return;const sub=cart.reduce((s,i)=>s+i.price*i.qty,0),total=sub+sub*TAX/100;
document.getElementById('posCartInput').value=JSON.stringify(cart);document.getElementById('posModalTotal').textContent=fRp(total);document.getElementById('posPay').value=Math.round(total);
const q=document.getElementById('posQuick'),sug=[total,Math.ceil(total/10000)*10000,Math.ceil(total/50000)*50000,100000,200000,500000].filter((v,i,a)=>v>0&&a.indexOf(v)===i).sort((a,b)=>a-b).slice(0,5);
q.innerHTML=sug.map(a=>`<button type="button" class="btn btn-sm btn-outline-secondary" onclick="document.getElementById('posPay').value=${Math.round(a)};posCalcChange()">${fRp(a)}</button>`).join('');
posCalcChange();new bootstrap.Modal(document.getElementById('posModal')).show()}
function posCalcChange(){const sub=cart.reduce((s,i)=>s+i.price*i.qty,0),total=sub+sub*TAX/100,paid=+document.getElementById('posPay').value||0,ch=paid-total,box=document.getElementById('posChangeBox'),el=document.getElementById('posChange');
if(paid>0){box.style.display='block';if(ch>=0){el.className='badge bg-success';el.textContent='Kembalian: '+fRp(ch)}else{el.className='badge bg-danger';el.textContent='Kurang: '+fRp(Math.abs(ch))}}else box.style.display='none'}
</script>
<?php endif; ?>
<?php include __DIR__ . '/../includes/footer.php'; ?>
