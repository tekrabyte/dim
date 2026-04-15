<?php
$pageTitle = 'Inventory';
$db = getDB();

// Handle stock update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_stock') {
    $productId = (int)$_POST['product_id'];
    $outletId = (int)$_POST['outlet_id'];
    $adjustment = (int)$_POST['adjustment'];
    $db->prepare("INSERT INTO product_stock (product_id, outlet_id, stock) VALUES (?,?,?) ON DUPLICATE KEY UPDATE stock = stock + ?")
       ->execute([$productId, $outletId, max(0,$adjustment), $adjustment]);
    flash('Stok berhasil diupdate!');
    header('Location: ?p=inventory' . ($outletId ? '&outlet=' . $outletId : '')); exit;
}

// Handle stock transfer
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'transfer_stock') {
    $productId = (int)$_POST['product_id'];
    $fromOutlet = (int)$_POST['from_outlet'];
    $toOutlet = (int)$_POST['to_outlet'];
    $qty = (int)$_POST['quantity'];
    $notes = trim($_POST['notes'] ?? '');
    
    if ($fromOutlet === $toOutlet) {
        flash('Outlet asal dan tujuan tidak boleh sama!', 'error');
        header('Location: ?p=inventory'); exit;
    }
    
    if ($qty <= 0) {
        flash('Jumlah transfer harus lebih dari 0!', 'error');
        header('Location: ?p=inventory'); exit;
    }
    
    // Check stock availability
    $checkStock = $db->prepare("SELECT stock FROM product_stock WHERE product_id=? AND outlet_id=?");
    $checkStock->execute([$productId, $fromOutlet]);
    $currentStock = (int)($checkStock->fetchColumn() ?? 0);
    
    if ($currentStock < $qty) {
        flash('Stok tidak cukup untuk transfer!', 'error');
        header('Location: ?p=inventory'); exit;
    }
    
    $db->beginTransaction();
    try {
        // Deduct from source
        $db->prepare("UPDATE product_stock SET stock = stock - ? WHERE product_id=? AND outlet_id=?")
           ->execute([$qty, $productId, $fromOutlet]);
        
        // Add to destination
        $db->prepare("INSERT INTO product_stock (product_id, outlet_id, stock) VALUES (?,?,?) ON DUPLICATE KEY UPDATE stock = stock + ?")
           ->execute([$productId, $toOutlet, $qty, $qty]);
        
        // Log transfer
        $userId = $_SESSION['user_id'] ?? null;
        $db->prepare("INSERT INTO inventory_transfers (product_id, from_outlet_id, to_outlet_id, quantity, notes, transferred_by) VALUES (?,?,?,?,?,?)")
           ->execute([$productId, $fromOutlet, $toOutlet, $qty, $notes, $userId]);
        
        $db->commit();
        flash('Transfer stok berhasil!');
    } catch (Exception $e) {
        $db->rollBack();
        flash('Gagal transfer: ' . $e->getMessage(), 'error');
    }
    header('Location: ?p=inventory'); exit;
}

$outlets = $db->query("SELECT * FROM outlets WHERE is_active=1 ORDER BY name")->fetchAll();
$filterOutlet = $_GET['outlet'] ?? '';

$where = 'WHERE p.is_active=1';
$params = [];
if ($filterOutlet) {
    $outletCond = ' AND ps.outlet_id = ?';
    $params[] = $filterOutlet;
} else {
    $outletCond = '';
}

$inventory = $db->prepare("
    SELECT p.id, p.name, p.sku, pc.name as category_name,
           ps.outlet_id, ps.stock, ps.min_stock, o.name as outlet_name
    FROM products p
    LEFT JOIN product_categories pc ON p.category_id = pc.id
    LEFT JOIN product_stock ps ON p.id = ps.product_id $outletCond
    LEFT JOIN outlets o ON ps.outlet_id = o.id
    $where
    ORDER BY p.name, o.name
");
$inventory->execute($params);
$rows = $inventory->fetchAll();

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><i class="bi bi-boxes me-2"></i>Inventory</h4>
    <div class="d-flex gap-2">
        <button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#transferModal"><i class="bi bi-arrow-left-right me-1"></i>Transfer Stok</button>
        <form class="d-flex gap-2">
            <input type="hidden" name="p" value="inventory">
            <select name="outlet" class="form-select form-select-sm" onchange="this.form.submit()" style="width:200px">
                <option value="">Semua Outlet</option>
                <?php foreach ($outlets as $o): ?>
                <option value="<?= $o['id'] ?>" <?= $filterOutlet == $o['id'] ? 'selected' : '' ?>><?= sanitize($o['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
</div>

<div class="card shadow-sm">
<div class="table-responsive">
<table class="table table-hover mb-0">
<thead class="table-light">
<tr><th>Produk</th><th>SKU</th><th>Kategori</th><th>Outlet</th><th class="text-center">Stok</th><th class="text-center">Min</th><th>Status</th><th class="text-center">Adjust</th></tr>
</thead>
<tbody>
<?php foreach ($rows as $r): ?>
<?php $lowStock = ($r['stock'] ?? 0) <= ($r['min_stock'] ?? 5); ?>
<tr class="<?= $lowStock ? 'table-warning' : '' ?>">
    <td class="fw-semibold"><?= sanitize($r['name']) ?></td>
    <td><code><?= sanitize($r['sku'] ?? '-') ?></code></td>
    <td><?= sanitize($r['category_name'] ?? '-') ?></td>
    <td><?= sanitize($r['outlet_name'] ?? '-') ?></td>
    <td class="text-center fw-bold"><?= $r['stock'] ?? 0 ?></td>
    <td class="text-center"><?= $r['min_stock'] ?? 5 ?></td>
    <td>
        <?php if ($lowStock): ?>
        <span class="badge bg-warning text-dark"><i class="bi bi-exclamation-triangle"></i> Low</span>
        <?php else: ?>
        <span class="badge bg-success">OK</span>
        <?php endif; ?>
    </td>
    <td class="text-center">
        <?php if ($r['outlet_id']): ?>
        <form method="post" class="d-inline-flex gap-1 align-items-center">
            <input type="hidden" name="action" value="update_stock">
            <input type="hidden" name="product_id" value="<?= $r['id'] ?>">
            <input type="hidden" name="outlet_id" value="<?= $r['outlet_id'] ?>">
            <input type="number" name="adjustment" class="form-control form-control-sm" style="width:80px" placeholder="+/-">
            <button class="btn btn-sm btn-outline-primary"><i class="bi bi-check"></i></button>
        </form>
        <?php endif; ?>
    </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</div>

<!-- Transfer Stock Modal -->
<div class="modal fade" id="transferModal" tabindex="-1">
<div class="modal-dialog modal-dialog-centered">
<div class="modal-content">
<form method="post">
<input type="hidden" name="action" value="transfer_stock">
<div class="modal-header bg-danger text-white">
    <h5 class="modal-title"><i class="bi bi-arrow-left-right me-2"></i>Transfer Stok Antar Outlet</h5>
    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
</div>
<div class="modal-body">
    <div class="mb-3">
        <label class="form-label">Produk <span class="text-danger">*</span></label>
        <select name="product_id" id="transferProduct" class="form-select" required onchange="loadProductStock()">
            <option value="">Pilih Produk</option>
            <?php
            $products = $db->query("SELECT id, name, sku FROM products WHERE is_active=1 ORDER BY name")->fetchAll();
            foreach ($products as $p): ?>
            <option value="<?= $p['id'] ?>"><?= sanitize($p['name']) ?> (<?= sanitize($p['sku']??'-') ?>)</option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="row">
        <div class="col-md-6 mb-3">
            <label class="form-label">Dari Outlet <span class="text-danger">*</span></label>
            <select name="from_outlet" id="fromOutlet" class="form-select" required onchange="loadProductStock()">
                <option value="">Pilih Outlet Asal</option>
                <?php foreach ($outlets as $o): ?>
                <option value="<?= $o['id'] ?>"><?= sanitize($o['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <small id="fromStock" class="text-muted"></small>
        </div>
        <div class="col-md-6 mb-3">
            <label class="form-label">Ke Outlet <span class="text-danger">*</span></label>
            <select name="to_outlet" id="toOutlet" class="form-select" required>
                <option value="">Pilih Outlet Tujuan</option>
                <?php foreach ($outlets as $o): ?>
                <option value="<?= $o['id'] ?>"><?= sanitize($o['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    <div class="mb-3">
        <label class="form-label">Jumlah Transfer <span class="text-danger">*</span></label>
        <input type="number" name="quantity" id="transferQty" class="form-control" min="1" required>
    </div>
    <div class="mb-3">
        <label class="form-label">Catatan</label>
        <textarea name="notes" class="form-control" rows="2" placeholder="Catatan transfer..."></textarea>
    </div>
</div>
<div class="modal-footer">
    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
    <button type="submit" class="btn btn-danger"><i class="bi bi-arrow-left-right me-1"></i>Transfer</button>
</div>
</form>
</div>
</div>
</div>

<script>
function loadProductStock() {
    const productId = document.getElementById('transferProduct').value;
    const fromOutlet = document.getElementById('fromOutlet').value;
    const fromStockEl = document.getElementById('fromStock');
    
    if (productId && fromOutlet) {
        fetch(`?api=get_stock&product_id=${productId}&outlet_id=${fromOutlet}`)
            .then(r => r.json())
            .then(data => {
                fromStockEl.textContent = `Stok tersedia: ${data.stock ?? 0}`;
                document.getElementById('transferQty').max = data.stock ?? 0;
            })
            .catch(() => fromStockEl.textContent = '');
    } else {
        fromStockEl.textContent = '';
    }
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>