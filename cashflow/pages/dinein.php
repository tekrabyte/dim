<?php
$pageTitle = 'Dine In';
$db = getDB();

$qrToken = $_GET['table'] ?? '';
$kioskOutlet = $_GET['outlet'] ?? '';
$tableData = null;
$outletData = null;

// Auto-detect table from QR token
if ($qrToken) {
    $tQ = $db->prepare("SELECT t.*, o.name as outlet_name, o.id as oid FROM `tables` t JOIN outlets o ON t.outlet_id = o.id WHERE t.qr_token = ? AND t.is_active = 1");
    $tQ->execute([$qrToken]);
    $tableData = $tQ->fetch();
    if ($tableData) { $kioskOutlet = $tableData['oid']; }
}

if ($kioskOutlet && !$outletData) {
    $oQ = $db->prepare("SELECT * FROM outlets WHERE id=?"); $oQ->execute([$kioskOutlet]); $outletData = $oQ->fetch();
}

// Handle order
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'dinein_order') {
    $items = json_decode($_POST['cart_items'] ?? '[]', true);
    $outletId = (int)$_POST['outlet_id'];
    $tableId = $_POST['table_id'] ?: null;
    $pmId = (int)($_POST['payment_method_id'] ?? 0);
    $name = trim($_POST['customer_name'] ?? 'Guest');
    $phone = trim($_POST['customer_phone'] ?? '');
    $email = trim($_POST['customer_email'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $proofUrl = uploadPaymentProof($_FILES['payment_proof'] ?? null);
    
    if (empty($items) || !$outletId) { flash('Gagal!', 'error'); header('Location: ?p=dinein&outlet=' . $outletId . ($qrToken ? '&table=' . $qrToken : '')); exit; }
    $subtotal = 0; foreach ($items as $it) $subtotal += $it['price'] * $it['qty'];
    $orderNum = 'DI-' . date('Ymd') . '-' . str_pad(rand(1,9999), 4, '0', STR_PAD_LEFT);
    
    $db->beginTransaction();
    try {
        $custId = null; $tempPw = null;
        if ($email) {
            $ex = $db->prepare("SELECT id FROM customers WHERE email=? AND is_active=1"); $ex->execute([$email]); $c = $ex->fetch();
            if ($c) { $custId = $c['id']; $db->prepare("UPDATE customers SET name=?,phone=? WHERE id=?")->execute([$name,$phone,$custId]); }
            else { $tempPw = substr(str_shuffle('abcdefghijkmnpqrstuvwxyz23456789'),0,8); $db->prepare("INSERT INTO customers (name,phone,email,password) VALUES (?,?,?,?)")->execute([$name,$phone,$email,password_hash($tempPw,PASSWORD_DEFAULT)]); $custId = $db->lastInsertId(); }
        } elseif ($name !== 'Guest') { $db->prepare("INSERT INTO customers (name,phone) VALUES (?,?)")->execute([$name,$phone]); $custId = $db->lastInsertId(); }
        
        $needVerify = ($pmId > 0 && $proofUrl) ? 0 : 0; // payment proof uploaded
        $status = ($proofUrl) ? 'pending' : 'pending';
        
        $db->prepare("INSERT INTO pos_orders (order_number,outlet_id,customer_id,table_id,order_type,subtotal,total,payment_method_id,status,notes,source,payment_proof,payment_verified) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)")
           ->execute([$orderNum,$outletId,$custId,$tableId,'dine-in',$subtotal,$subtotal,$pmId,$status,$notes."|$name",'dinein',$proofUrl,$proofUrl?0:0]);
        $orderId = $db->lastInsertId();
        
        foreach ($items as $it) {
            $db->prepare("INSERT INTO pos_order_items (order_id,product_id,product_name,quantity,unit_price,subtotal) VALUES (?,?,?,?,?,?)")->execute([$orderId,$it['id'],$it['name'],$it['qty'],$it['price'],$it['price']*$it['qty']]);
            $db->prepare("UPDATE product_stock SET stock=GREATEST(0,stock-?) WHERE product_id=? AND outlet_id=?")->execute([$it['qty'],$it['id'],$outletId]);
        }
        if ($tableId) $db->prepare("UPDATE `tables` SET status='occupied' WHERE id=?")->execute([$tableId]);
        logCashflow($db, 'dinein_order', "Dine-in $orderNum table $tableId", $subtotal, $outletId, null, $orderId);
        $db->commit();
        
        $sp = '&success=' . urlencode($orderNum) . '&total=' . $subtotal;
        if ($tempPw && $email) $sp .= '&new_email=' . urlencode($email) . '&new_pass=' . urlencode($tempPw);
        header('Location: ?p=dinein&outlet=' . $outletId . ($qrToken ? '&table=' . $qrToken : '') . $sp); exit;
    } catch (Exception $e) { $db->rollBack(); flash('Gagal: '.$e->getMessage(), 'error'); header('Location: ?p=dinein&outlet=' . $outletId); exit; }
}

$outlets = getOutlets();
$categories = $db->query("SELECT * FROM product_categories WHERE is_active=1 ORDER BY name")->fetchAll();
$paymentMethods = getPaymentMethods();
$products = [];
if ($kioskOutlet) {
    $s = $db->prepare("SELECT p.*,pc.name as cat_name,pc.icon as cat_icon,COALESCE(ps.stock,0) as stock FROM products p LEFT JOIN product_categories pc ON p.category_id=pc.id LEFT JOIN product_stock ps ON p.id=ps.product_id AND ps.outlet_id=? WHERE p.is_active=1 AND COALESCE(ps.stock,0)>0 ORDER BY pc.name,p.name");
    $s->execute([$kioskOutlet]); $products = $s->fetchAll();
}
$successOrder = $_GET['success'] ?? ''; $orderTotal = $_GET['total'] ?? '';
$newEmail = $_GET['new_email'] ?? ''; $newPass = $_GET['new_pass'] ?? '';
?>
<!DOCTYPE html><html lang="id"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Dine In - Qyudimsum</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*{font-family:'Plus Jakarta Sans',sans-serif;box-sizing:border-box}body{background:#f0f0f0;margin:0;min-height:100vh}
.app-shell{max-width:480px;margin:0 auto;background:#fff;min-height:100vh;position:relative;display:flex;flex-direction:column}
@media(min-width:769px){body{display:flex;align-items:center;justify-content:center;background:#e5ddd5;padding:2rem}.app-shell{border-radius:16px;min-height:90vh;max-height:95vh;overflow:hidden}}
.ah{background:linear-gradient(135deg,#059669,#047857);color:#fff;padding:1rem 1.2rem;display:flex;align-items:center;gap:.75rem;flex-shrink:0}
.ah h1{font-size:1.1rem;font-weight:800;margin:0}
.ab{flex:1;overflow-y:auto;padding-bottom:100px}
.tbl-info{background:linear-gradient(135deg,#ecfdf5,#d1fae5);padding:1rem;margin:.75rem 1rem;border-radius:12px;border:2px solid #86efac;text-align:center}
.tbl-info h4{color:#047857;font-weight:800;margin:0}
.cat-s{display:flex;gap:.4rem;padding:.75rem 1rem;overflow-x:auto;background:#fff;position:sticky;top:0;z-index:10;border-bottom:1px solid #f0f0f0}.cat-s::-webkit-scrollbar{height:0}
.ct{padding:.35rem 1rem;border-radius:20px;font-size:.78rem;font-weight:700;white-space:nowrap;cursor:pointer;border:1.5px solid #e0e0e0;background:#fff;transition:all .15s}.ct.active{background:#059669;color:#fff;border-color:#059669}
.pl{padding:.5rem 1rem}
.pi{display:flex;align-items:center;gap:.7rem;padding:.65rem 0;border-bottom:1px solid #f5f5f5;cursor:pointer}
.pi:active{background:#ecfdf5}
.pi .ic{width:48px;height:48px;background:#ecfdf5;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:1.3rem;color:#059669;flex-shrink:0}
.pi .inf{flex:1;min-width:0}.pi .nm{font-weight:700;font-size:.88rem}.pi .sm{font-size:.72rem;color:#888}
.pi .pr{font-weight:800;color:#059669;font-size:.92rem;white-space:nowrap}
.pi .bd{background:#059669;color:#fff;border-radius:50%;width:24px;height:24px;display:flex;align-items:center;justify-content:center;font-size:.7rem;font-weight:800;flex-shrink:0}
.fc{position:fixed;bottom:0;left:50%;transform:translateX(-50%);width:100%;max-width:480px;background:#fff;box-shadow:0 -4px 20px rgba(0,0,0,.1);padding:.75rem 1rem;z-index:100;transition:transform .3s;border-radius:16px 16px 0 0}.fc.hd{transform:translateX(-50%) translateY(100%)}
.fc-m{display:flex;justify-content:space-between;align-items:center}
.fc-b{background:#059669;color:#fff;border:0;border-radius:12px;padding:.6rem 1.5rem;font-weight:700;font-size:.9rem;cursor:pointer}
.ov{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:200;display:flex;align-items:center;justify-content:center;backdrop-filter:blur(3px)}
.ovc{background:#fff;border-radius:20px;padding:2rem 1.5rem;text-align:center;max-width:380px;width:90%}
.si{width:70px;height:70px;background:linear-gradient(135deg,#10b981,#059669);border-radius:50%;margin:0 auto 1rem;display:flex;align-items:center;justify-content:center}
.lb{background:#f0fdf4;border:2px solid #86efac;border-radius:12px;padding:.75rem;text-align:left;margin:1rem 0}
</style></head><body>

<?php if($successOrder): ?>
<div class="ov"><div class="ovc">
<div class="si"><i class="bi bi-check-lg text-white" style="font-size:2rem"></i></div>
<h4 class="fw-bold">Pesanan Dikirim!</h4>
<p class="text-muted small">Nomor:</p><h3 class="fw-bold" style="color:#059669"><?= sanitize($successOrder) ?></h3>
<div class="h5 fw-bold"><?= formatRupiah($orderTotal) ?></div>
<?php if($tableData): ?><p class="text-muted small">Meja <strong><?= sanitize($tableData['table_number']) ?></strong> — Pesanan segera disiapkan.</p><?php endif; ?>
<?php if($newEmail&&$newPass): ?>
<div class="lb"><h6 class="fw-bold text-success mb-1"><i class="bi bi-envelope-check me-1"></i>Akun Dibuat!</h6>
<small>Email: <strong><?= sanitize($newEmail) ?></strong> | Password: <code><?= sanitize($newPass) ?></code></small></div>
<?php endif; ?>
<a href="?p=dinein&outlet=<?= $kioskOutlet ?><?= $qrToken?'&table='.$qrToken:'' ?>" class="btn btn-success w-100 mt-2" style="border-radius:10px;font-weight:700">Pesan Lagi</a>
</div></div>
<?php endif; ?>

<div class="app-shell">
<div class="ah">
<a href="?p=dinein" style="color:rgba(255,255,255,.7);font-size:1.2rem"><i class="bi bi-arrow-left"></i></a>
<h1><i class="bi bi-cup-hot me-2"></i>Dine In<?php if($outletData): ?> — <?= sanitize($outletData['name']) ?><?php endif; ?></h1>
<a href="?p=customer_login" style="color:rgba(255,255,255,.9);font-size:.9rem" title="Track Pesanan"><i class="bi bi-receipt"></i></a>
</div>
<div class="ab">

<?php if (!$kioskOutlet): ?>
<div style="padding:2rem 1.5rem;text-align:center">
<i class="bi bi-qr-code-scan text-success" style="font-size:3.5rem"></i>
<h4 class="fw-bold mt-3">Scan QR di Meja Anda</h4>
<p class="text-muted small">Scan QR code yang ada di meja untuk mulai pesan</p>

<!-- QR Scanner -->
<div id="qr-reader" style="width:100%;max-width:400px;margin:1.5rem auto;border-radius:12px;overflow:hidden"></div>
<button id="startScan" class="btn btn-success mb-3" style="border-radius:10px;font-weight:700"><i class="bi bi-camera me-2"></i>Mulai Scan QR</button>
<div id="scanResult" class="alert alert-info d-none mt-2"></div>

<p class="text-muted mt-3 mb-2">Atau pilih outlet manual:</p>
<?php foreach($outlets as $o): ?>
<a href="?p=dinein&outlet=<?= $o['id'] ?>" class="d-block p-3 border rounded-3 mb-2 text-decoration-none text-dark"><i class="bi bi-shop text-success me-2"></i><?= sanitize($o['name']) ?></a>
<?php endforeach; ?>
</div>

<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script>
let html5QrCode;
document.getElementById('startScan').addEventListener('click', function() {
    this.style.display = 'none';
    document.getElementById('scanResult').classList.add('d-none');
    
    html5QrCode = new Html5Qrcode("qr-reader");
    html5QrCode.start(
        { facingMode: "environment" },
        { fps: 10, qrbox: { width: 250, height: 250 } },
        (decodedText) => {
            html5QrCode.stop().then(() => {
                if (decodedText.includes('?p=dinein&table=')) {
                    window.location.href = decodedText;
                } else {
                    document.getElementById('scanResult').textContent = 'QR tidak valid. Scan QR meja yang benar.';
                    document.getElementById('scanResult').classList.remove('d-none');
                    document.getElementById('scanResult').classList.add('alert-warning');
                    document.getElementById('startScan').style.display = 'block';
                }
            });
        }
    ).catch(err => {
        console.error('Scan error:', err);
        document.getElementById('scanResult').textContent = 'Gagal akses kamera. Gunakan pilihan manual di bawah.';
        document.getElementById('scanResult').classList.remove('d-none');
        document.getElementById('scanResult').classList.add('alert-danger');
        document.getElementById('startScan').style.display = 'block';
    });
});
</script>

<?php else: ?>

<?php if ($tableData): ?>
<div class="tbl-info">
    <small class="text-muted">Meja Anda</small>
    <h4>Meja <?= sanitize($tableData['table_number']) ?></h4>
    <small><?= sanitize($tableData['area']) ?> · <?= $tableData['capacity'] ?> kursi · <?= sanitize($tableData['outlet_name']) ?></small>
</div>
<?php endif; ?>

<div class="cat-s">
<div class="ct active" onclick="df('all',this)">Semua</div>
<?php foreach($categories as $c): ?><div class="ct" onclick="df('<?= $c['id'] ?>',this)"><?= sanitize($c['name']) ?></div><?php endforeach; ?>
</div>
<div class="pl" id="dGrid">
<?php foreach($products as $p): ?>
<div class="pi" data-id="<?= $p['id'] ?>" data-name="<?= sanitize($p['name']) ?>" data-price="<?= $p['price'] ?>" data-stock="<?= $p['stock'] ?>" data-cat="<?= $p['category_id'] ?>" onclick="dAdd(this)">
<div class="ic"><i class="bi <?= sanitize($p['cat_icon']??'bi-box-seam') ?>"></i></div>
<div class="inf"><div class="nm"><?= sanitize($p['name']) ?></div><div class="sm">Stok: <?= $p['stock'] ?></div></div>
<div class="pr"><?= formatRupiah($p['price']) ?></div>
</div>
<?php endforeach; ?>
</div>

<div class="fc hd" id="dCart">
<div class="fc-m">
<div><strong><span id="dCnt">0</span> item</strong><span class="ms-2 fw-bold" style="color:#059669" id="dTot">Rp 0</span></div>
<button type="button" class="fc-b" onclick="dOpen()"><i class="bi bi-receipt me-1"></i>Checkout</button>
</div></div>

<!-- Checkout -->
<div class="modal fade" id="dModal" tabindex="-1"><div class="modal-dialog modal-dialog-scrollable modal-dialog-centered" style="max-width:440px"><div class="modal-content" style="border-radius:20px;border:0">
<form method="post" enctype="multipart/form-data">
<input type="hidden" name="action" value="dinein_order">
<input type="hidden" name="outlet_id" value="<?= $kioskOutlet ?>">
<input type="hidden" name="table_id" value="<?= $tableData['id'] ?? '' ?>">
<input type="hidden" name="cart_items" id="dInp">
<div class="modal-header" style="background:#059669;color:#fff;border-radius:20px 20px 0 0">
<h6 class="modal-title fw-bold"><i class="bi bi-cup-hot me-2"></i>Checkout Dine-In</h6>
<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
</div>
<div class="modal-body">
<div id="dSum" class="mb-3"></div>
<hr>
<div class="d-flex justify-content-between h5 mb-3"><span class="fw-bold">Total</span><span class="fw-bold" style="color:#059669" id="dMT">Rp 0</span></div>
<div class="mb-2"><input type="text" name="customer_name" class="form-control" placeholder="Nama *" required style="border-radius:10px"></div>
<div class="mb-2"><input type="tel" name="customer_phone" class="form-control" placeholder="No. HP" style="border-radius:10px"></div>
<div class="mb-2"><input type="email" name="customer_email" class="form-control" placeholder="Email (akun tracking)" style="border-radius:10px"></div>
<div class="mb-3">
<label class="form-label fw-semibold small">Metode Pembayaran</label>
<div class="row g-2">
<?php foreach($paymentMethods as $pm): ?>
<div class="col-6"><input type="radio" class="btn-check" name="payment_method_id" id="dpm<?= $pm['id'] ?>" value="<?= $pm['id'] ?>" <?= $pm['name']==='Tunai'?'checked':'' ?>><label class="btn btn-outline-success btn-sm w-100" for="dpm<?= $pm['id'] ?>"><?= sanitize($pm['name']) ?></label></div>
<?php endforeach; ?>
</div>
</div>
<div class="mb-3">
<label class="form-label fw-semibold small">Bukti Pembayaran (Transfer/QRIS) - Max 5MB</label>
<input type="file" name="payment_proof" class="form-control form-control-sm" accept="image/*,.pdf">
<small class="text-muted">Upload jika bayar via transfer/QRIS (JPG, PNG, PDF)</small>
</div>
<div class="mb-2"><textarea name="notes" class="form-control form-control-sm" rows="2" placeholder="Catatan..." style="border-radius:10px"></textarea></div>
</div>
<div class="modal-footer border-0 pb-3 px-3"><button type="button" class="btn btn-light flex-fill" data-bs-dismiss="modal" style="border-radius:10px">Batal</button><button type="submit" class="btn btn-success flex-fill" style="border-radius:10px;font-weight:700"><i class="bi bi-send me-1"></i>Pesan</button></div>
</form></div></div></div>

<script>
let cart=[];
function fRp(n){return'Rp '+Math.round(n).toLocaleString('id-ID')}
function dAdd(el){const id=el.dataset.id,nm=el.dataset.name,pr=+el.dataset.price,st=+el.dataset.stock;const x=cart.find(i=>i.id===id);if(x){if(x.qty>=st)return;x.qty++}else cart.push({id,name:nm,price:pr,qty:1,stock:st});dRender()}
function dRender(){const tot=cart.reduce((s,i)=>s+i.price*i.qty,0),cnt=cart.reduce((s,i)=>s+i.qty,0);const el=document.getElementById('dCart');
if(!cnt){el.classList.add('hd');return}el.classList.remove('hd');
document.getElementById('dCnt').textContent=cnt;document.getElementById('dTot').textContent=fRp(tot);
document.querySelectorAll('.pi').forEach(c=>{const b=c.querySelector('.bd');if(b)b.remove();const ic=cart.find(i=>i.id===c.dataset.id);if(ic){const d=document.createElement('div');d.className='bd';d.textContent=ic.qty;c.appendChild(d)}})}
function df(id,el){document.querySelectorAll('.ct').forEach(c=>c.classList.remove('active'));el.classList.add('active');document.querySelectorAll('.pi').forEach(c=>{c.style.display=(id==='all'||c.dataset.cat===id)?'':'none'})}
function dOpen(){if(!cart.length)return;const tot=cart.reduce((s,i)=>s+i.price*i.qty,0);document.getElementById('dInp').value=JSON.stringify(cart);document.getElementById('dMT').textContent=fRp(tot);
let h='';cart.forEach(i=>{h+=`<div class="d-flex justify-content-between mb-1"><span class="small">${i.name} x${i.qty}</span><span class="small fw-semibold">${fRp(i.price*i.qty)}</span></div>`});
document.getElementById('dSum').innerHTML=h;new bootstrap.Modal(document.getElementById('dModal')).show()}
</script>
<?php endif; ?>
</div></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body></html>
<?php exit; ?>
