<?php
$pageTitle = 'Takeaway';
$db = getDB();
$kioskOutlet = $_GET['outlet'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'takeaway_order') {
    $items = json_decode($_POST['cart_items'] ?? '[]', true);
    $outletId = (int)$_POST['outlet_id'];
    $name = trim($_POST['customer_name'] ?? 'Guest');
    $phone = trim($_POST['customer_phone'] ?? '');
    $email = trim($_POST['customer_email'] ?? '');
    if (empty($items)||!$outletId){flash('Gagal!','error');header('Location: ?p=takeaway&outlet='.$outletId);exit;}
    $subtotal=0; foreach($items as $it) $subtotal+=$it['price']*$it['qty'];
    $orderNum='TA-'.date('Ymd').'-'.str_pad(rand(1,9999),4,'0',STR_PAD_LEFT);
    $db->beginTransaction();
    try {
        $custId=null;$tempPw=null;
        if($email){
            $ex=$db->prepare("SELECT id FROM customers WHERE email=? AND is_active=1");$ex->execute([$email]);$c=$ex->fetch();
            if($c){$custId=$c['id'];$db->prepare("UPDATE customers SET name=?,phone=? WHERE id=?")->execute([$name,$phone,$custId]);}
            else{$tempPw=substr(str_shuffle('abcdefghijkmnpqrstuvwxyz23456789'),0,8);$db->prepare("INSERT INTO customers (name,phone,email,password) VALUES (?,?,?,?)")->execute([$name,$phone,$email,password_hash($tempPw,PASSWORD_DEFAULT)]);$custId=$db->lastInsertId();}
        } elseif($name!=='Guest'){$db->prepare("INSERT INTO customers (name,phone) VALUES (?,?)")->execute([$name,$phone]);$custId=$db->lastInsertId();}
        $db->prepare("INSERT INTO pos_orders (order_number,outlet_id,customer_id,order_type,subtotal,total,status,notes,source) VALUES (?,?,?,?,?,?,?,?,?)")
           ->execute([$orderNum,$outletId,$custId,'takeaway',$subtotal,$subtotal,'pending',"Takeaway | $name",'takeaway']);
        $orderId=$db->lastInsertId();
        foreach($items as $it){
            $db->prepare("INSERT INTO pos_order_items (order_id,product_id,product_name,quantity,unit_price,subtotal) VALUES (?,?,?,?,?,?)")->execute([$orderId,$it['id'],$it['name'],$it['qty'],$it['price'],$it['price']*$it['qty']]);
            $db->prepare("UPDATE product_stock SET stock=GREATEST(0,stock-?) WHERE product_id=? AND outlet_id=?")->execute([$it['qty'],$it['id'],$outletId]);
        }
        logCashflow($db,'takeaway_order',"Takeaway $orderNum by $name",$subtotal,$outletId,null,$orderId);
        $db->commit();
        $sp='&success='.urlencode($orderNum).'&total='.$subtotal;
        if($tempPw&&$email) $sp.='&new_email='.urlencode($email).'&new_pass='.urlencode($tempPw);
        header('Location: ?p=takeaway&outlet='.$outletId.$sp);exit;
    } catch(Exception $e){$db->rollBack();flash('Gagal!','error');header('Location: ?p=takeaway&outlet='.$outletId);exit;}
}

$outlets=getOutlets();$categories=$db->query("SELECT * FROM product_categories WHERE is_active=1 ORDER BY name")->fetchAll();
$products=[];if($kioskOutlet){$s=$db->prepare("SELECT p.*,pc.name as cat_name,pc.icon as cat_icon,COALESCE(ps.stock,0) as stock FROM products p LEFT JOIN product_categories pc ON p.category_id=pc.id LEFT JOIN product_stock ps ON p.id=ps.product_id AND ps.outlet_id=? WHERE p.is_active=1 AND COALESCE(ps.stock,0)>0 ORDER BY pc.name,p.name");$s->execute([$kioskOutlet]);$products=$s->fetchAll();}
$successOrder=$_GET['success']??'';$orderTotal=$_GET['total']??'';$newEmail=$_GET['new_email']??'';$newPass=$_GET['new_pass']??'';
$outletName='';foreach($outlets as $o)if($o['id']==$kioskOutlet)$outletName=$o['name'];
?>
<!DOCTYPE html><html lang="id"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Take Away - Qyudimsum</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*{font-family:'Plus Jakarta Sans',sans-serif;box-sizing:border-box}
body{background:#f0f0f0;margin:0;min-height:100vh}
.app-shell{max-width:480px;margin:0 auto;background:#fff;min-height:100vh;position:relative;box-shadow:0 0 40px rgba(0,0,0,.08)}
@media(min-width:769px){body{display:flex;align-items:center;justify-content:center;background:#e5ddd5;padding:2rem}
.app-shell{border-radius:16px;min-height:90vh;max-height:95vh;overflow:hidden;display:flex;flex-direction:column}}
.app-header{background:linear-gradient(135deg,#B91C1C,#991b1b);color:#fff;padding:1rem 1.2rem;display:flex;align-items:center;gap:.75rem;flex-shrink:0}
.app-header h1{font-size:1.1rem;font-weight:800;margin:0}
.app-body{flex:1;overflow-y:auto;padding-bottom:100px}
.cat-scroll{display:flex;gap:.4rem;padding:.75rem 1rem;overflow-x:auto;background:#fff;position:sticky;top:0;z-index:10;border-bottom:1px solid #f0f0f0}
.cat-scroll::-webkit-scrollbar{height:0}
.ct{padding:.35rem 1rem;border-radius:20px;font-size:.78rem;font-weight:700;white-space:nowrap;cursor:pointer;border:1.5px solid #e0e0e0;background:#fff;transition:all .15s}
.ct.active{background:#B91C1C;color:#fff;border-color:#B91C1C}
.prod-list{padding:.5rem 1rem}
.prod-item{display:flex;align-items:center;gap:.7rem;padding:.65rem 0;border-bottom:1px solid #f5f5f5;cursor:pointer}
.prod-item:active{background:#fef2f2}
.prod-item .pi-icon{width:48px;height:48px;background:#fef2f2;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:1.3rem;color:#B91C1C;flex-shrink:0}
.prod-item .pi-info{flex:1;min-width:0}
.prod-item .pi-name{font-weight:700;font-size:.88rem}
.prod-item .pi-sub{font-size:.72rem;color:#888}
.prod-item .pi-price{font-weight:800;color:#B91C1C;font-size:.92rem;white-space:nowrap}
.prod-item .pi-badge{background:#B91C1C;color:#fff;border-radius:50%;width:24px;height:24px;display:flex;align-items:center;justify-content:center;font-size:.7rem;font-weight:800;flex-shrink:0}
.float-cart{position:fixed;bottom:0;left:50%;transform:translateX(-50%);width:100%;max-width:480px;background:#fff;box-shadow:0 -4px 20px rgba(0,0,0,.1);padding:.75rem 1rem;z-index:100;transition:transform .3s;border-radius:16px 16px 0 0}
.float-cart.hidden{transform:translateX(-50%) translateY(100%)}
.fc-main{display:flex;justify-content:space-between;align-items:center}
.fc-btn{background:#B91C1C;color:#fff;border:0;border-radius:12px;padding:.6rem 1.5rem;font-weight:700;font-size:.9rem;cursor:pointer}
.overlay{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:200;display:flex;align-items:center;justify-content:center;backdrop-filter:blur(3px)}
.overlay-card{background:#fff;border-radius:20px;padding:2rem 1.5rem;text-align:center;max-width:380px;width:90%;box-shadow:0 20px 60px rgba(0,0,0,.2)}
.suc-icon{width:70px;height:70px;background:linear-gradient(135deg,#10b981,#059669);border-radius:50%;margin:0 auto 1rem;display:flex;align-items:center;justify-content:center}
.login-box{background:#f0fdf4;border:2px solid #86efac;border-radius:12px;padding:.75rem;text-align:left;margin:1rem 0}
.outlet-pick{padding:2rem 1rem;text-align:center}
.o-card{display:block;background:#fff;border-radius:16px;padding:1.5rem;text-align:center;border:2px solid #eee;margin:.5rem 0;text-decoration:none;color:inherit;transition:all .15s}
.o-card:hover,.o-card:active{border-color:#B91C1C;background:#fef2f2}
</style>
</head><body>

<?php if($successOrder): ?>
<div class="overlay">
<div class="overlay-card">
<div class="suc-icon"><i class="bi bi-check-lg text-white" style="font-size:2rem"></i></div>
<h4 class="fw-bold">Pesanan Dikirim!</h4>
<p class="text-muted small">Nomor pesanan:</p>
<h3 class="text-danger fw-bold"><?= sanitize($successOrder) ?></h3>
<div class="h5 fw-bold"><?= formatRupiah($orderTotal) ?></div>
<p class="text-muted small">Ambil pesanan di counter saat dipanggil.</p>
<?php if($newEmail&&$newPass): ?>
<div class="login-box">
<h6 class="fw-bold text-success mb-1"><i class="bi bi-envelope-check me-1"></i>Akun Dibuat!</h6>
<small>Email: <strong><?= sanitize($newEmail) ?></strong></small><br>
<small>Password: <code><?= sanitize($newPass) ?></code></small><br>
<small class="text-muted">Simpan untuk tracking pesanan.</small>
</div>
<?php endif; ?>
<a href="?p=takeaway&outlet=<?= $kioskOutlet ?>" class="btn btn-danger w-100 mt-2" style="border-radius:10px;font-weight:700">Pesan Lagi</a>
</div></div>
<?php endif; ?>

<div class="app-shell">
<div class="app-header">
<a href="?p=takeaway" style="color:rgba(255,255,255,.7);font-size:1.2rem"><i class="bi bi-arrow-left"></i></a>
<h1><i class="bi bi-bag me-2"></i>Take Away<?php if($outletName): ?> — <?= sanitize($outletName) ?><?php endif; ?></h1>
<a href="?p=customer_login" style="color:rgba(255,255,255,.9);font-size:.9rem" title="Track Pesanan"><i class="bi bi-receipt"></i></a>
</div>
<div class="app-body">

<?php if(!$kioskOutlet): ?>
<div class="outlet-pick">
<h4 class="fw-bold mb-1">Pesan Take Away</h4>
<p class="text-muted">Pilih outlet</p>
<?php foreach($outlets as $o): ?>
<a href="?p=takeaway&outlet=<?= $o['id'] ?>" class="o-card">
<i class="bi bi-shop text-danger" style="font-size:1.5rem"></i>
<div class="fw-bold mt-1"><?= sanitize($o['name']) ?></div>
</a>
<?php endforeach; ?>
</div>
<?php else: ?>

<div class="cat-scroll">
<div class="ct active" onclick="tf('all',this)">Semua</div>
<?php foreach($categories as $c): ?><div class="ct" onclick="tf('<?= $c['id'] ?>',this)"><?= sanitize($c['name']) ?></div><?php endforeach; ?>
</div>

<div class="prod-list" id="tGrid">
<?php foreach($products as $p): ?>
<div class="prod-item" data-id="<?= $p['id'] ?>" data-name="<?= sanitize($p['name']) ?>" data-price="<?= $p['price'] ?>" data-stock="<?= $p['stock'] ?>" data-cat="<?= $p['category_id'] ?>" onclick="tAdd(this)">
<div class="pi-icon"><i class="bi <?= sanitize($p['cat_icon']??'bi-box-seam') ?>"></i></div>
<div class="pi-info"><div class="pi-name"><?= sanitize($p['name']) ?></div><div class="pi-sub">Stok: <?= $p['stock'] ?></div></div>
<div class="pi-price"><?= formatRupiah($p['price']) ?></div>
</div>
<?php endforeach; ?>
</div>

<!-- Float Cart -->
<div class="float-cart hidden" id="tCart">
<form method="post" id="tForm">
<input type="hidden" name="action" value="takeaway_order">
<input type="hidden" name="outlet_id" value="<?= $kioskOutlet ?>">
<input type="hidden" name="cart_items" id="tInput">
<div class="fc-main">
<div><strong><span id="tCnt">0</span> item</strong><span class="ms-2 fw-bold text-danger" id="tTotal">Rp 0</span></div>
<button type="button" class="fc-btn" onclick="tOpen()"><i class="bi bi-bag-check me-1"></i>Checkout</button>
</div>
</form>
</div>

<!-- Checkout Bottom Sheet -->
<div class="modal fade" id="tModal" tabindex="-1"><div class="modal-dialog modal-dialog-scrollable modal-dialog-centered" style="max-width:440px"><div class="modal-content" style="border-radius:20px;border:0">
<form method="post">
<input type="hidden" name="action" value="takeaway_order">
<input type="hidden" name="outlet_id" value="<?= $kioskOutlet ?>">
<input type="hidden" name="cart_items" id="tInput2">
<div class="modal-header" style="background:#B91C1C;color:#fff;border-radius:20px 20px 0 0">
<h6 class="modal-title fw-bold"><i class="bi bi-bag-check me-2"></i>Checkout Take Away</h6>
<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
</div>
<div class="modal-body">
<div id="tSummary" class="mb-3"></div>
<hr>
<div class="d-flex justify-content-between h5 mb-3"><span class="fw-bold">Total</span><span class="fw-bold text-danger" id="tMTotal">Rp 0</span></div>
<div class="mb-2"><input type="text" name="customer_name" class="form-control" placeholder="Nama Anda *" required style="border-radius:10px"></div>
<div class="mb-2"><input type="tel" name="customer_phone" class="form-control" placeholder="No. HP" style="border-radius:10px"></div>
<div class="mb-2"><input type="email" name="customer_email" class="form-control" placeholder="Email (opsional)" style="border-radius:10px"><small class="text-muted">Isi untuk akun tracking pesanan</small></div>
</div>
<div class="modal-footer border-0 pb-3 px-3"><button type="button" class="btn btn-light flex-fill" data-bs-dismiss="modal" style="border-radius:10px">Batal</button><button type="submit" class="btn btn-danger flex-fill" style="border-radius:10px;font-weight:700"><i class="bi bi-send me-1"></i>Pesan</button></div>
</form></div></div></div>

<script>
let cart=[];
function fRp(n){return'Rp '+Math.round(n).toLocaleString('id-ID')}
function tAdd(el){const id=el.dataset.id,nm=el.dataset.name,pr=+el.dataset.price,st=+el.dataset.stock;const x=cart.find(i=>i.id===id);if(x){if(x.qty>=st)return;x.qty++}else cart.push({id,name:nm,price:pr,qty:1,stock:st});tRender()}
function tRender(){const tot=cart.reduce((s,i)=>s+i.price*i.qty,0),cnt=cart.reduce((s,i)=>s+i.qty,0);const el=document.getElementById('tCart');
if(!cnt){el.classList.add('hidden');return}el.classList.remove('hidden');
document.getElementById('tCnt').textContent=cnt;document.getElementById('tTotal').textContent=fRp(tot);document.getElementById('tInput').value=JSON.stringify(cart);
document.querySelectorAll('.prod-item').forEach(c=>{const b=c.querySelector('.pi-badge');if(b)b.remove();const ic=cart.find(i=>i.id===c.dataset.id);if(ic){const d=document.createElement('div');d.className='pi-badge';d.textContent=ic.qty;c.appendChild(d)}})}
function tf(id,el){document.querySelectorAll('.ct').forEach(c=>c.classList.remove('active'));el.classList.add('active');document.querySelectorAll('.prod-item').forEach(c=>{c.style.display=(id==='all'||c.dataset.cat===id)?'':'none'})}
function tOpen(){if(!cart.length)return;const tot=cart.reduce((s,i)=>s+i.price*i.qty,0);document.getElementById('tInput2').value=JSON.stringify(cart);document.getElementById('tMTotal').textContent=fRp(tot);
let h='';cart.forEach(i=>{h+=`<div class="d-flex justify-content-between mb-1"><span class="small">${i.name} x${i.qty}</span><span class="small fw-semibold">${fRp(i.price*i.qty)}</span></div>`});
document.getElementById('tSummary').innerHTML=h;new bootstrap.Modal(document.getElementById('tModal')).show()}
</script>
<?php endif; ?>
</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body></html>
<?php exit; ?>
