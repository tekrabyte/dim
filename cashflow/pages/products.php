<?php
$pageTitle = 'Products';
$db = getDB();

// Handle form actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add') {
        $name = trim($_POST['name'] ?? '');
        $desc = trim($_POST['description'] ?? '');
        $price = (float)($_POST['price'] ?? 0);
        $catId = $_POST['category_id'] ?: null;
        $brandId = $_POST['brand_id'] ?: null;
        $sku = trim($_POST['sku'] ?? '');
        $imgUrl = uploadImage($_FILES['image'] ?? null);
        
        $stmt = $db->prepare("INSERT INTO products (name, description, price, category_id, brand_id, sku, image_url) VALUES (?,?,?,?,?,?,?)");
        $stmt->execute([$name, $desc, $price, $catId, $brandId, $sku, $imgUrl]);
        $productId = $db->lastInsertId();
        
        // Initialize stock for all outlets
        $outlets = $db->query("SELECT id FROM outlets WHERE is_active=1")->fetchAll();
        foreach ($outlets as $o) {
            $initStock = (int)($_POST['stock_' . $o['id']] ?? 0);
            $db->prepare("INSERT INTO product_stock (product_id, outlet_id, stock) VALUES (?,?,?)")->execute([$productId, $o['id'], $initStock]);
        }
        flash('Produk berhasil ditambahkan!');
        header('Location: ?p=products'); exit;
    }
    
    if ($action === 'edit') {
        $id = (int)$_POST['id'];
        $name = trim($_POST['name'] ?? '');
        $desc = trim($_POST['description'] ?? '');
        $price = (float)($_POST['price'] ?? 0);
        $catId = $_POST['category_id'] ?: null;
        $brandId = $_POST['brand_id'] ?: null;
        $sku = trim($_POST['sku'] ?? '');
        $imgUrl = uploadImage($_FILES['image'] ?? null);
        
        $sql = "UPDATE products SET name=?, description=?, price=?, category_id=?, brand_id=?, sku=?";
        $params = [$name, $desc, $price, $catId, $brandId, $sku];
        if ($imgUrl) { $sql .= ", image_url=?"; $params[] = $imgUrl; }
        $sql .= " WHERE id=?";
        $params[] = $id;
        $db->prepare($sql)->execute($params);
        
        // Update stock per outlet
        $outlets = $db->query("SELECT id FROM outlets WHERE is_active=1")->fetchAll();
        foreach ($outlets as $o) {
            $stock = (int)($_POST['stock_' . $o['id']] ?? 0);
            $db->prepare("INSERT INTO product_stock (product_id, outlet_id, stock) VALUES (?,?,?) ON DUPLICATE KEY UPDATE stock=?")
               ->execute([$id, $o['id'], $stock, $stock]);
        }
        flash('Produk berhasil diupdate!');
        header('Location: ?p=products'); exit;
    }
    
    if ($action === 'delete') {
        $id = (int)$_POST['id'];
        $db->prepare("UPDATE products SET is_active=0 WHERE id=?")->execute([$id]);
        flash('Produk berhasil dihapus!');
        header('Location: ?p=products'); exit;
    }
    
    if ($action === 'toggle') {
        $id = (int)$_POST['id'];
        $db->prepare("UPDATE products SET is_active = NOT is_active WHERE id=?")->execute([$id]);
        flash('Status produk diubah!');
        header('Location: ?p=products'); exit;
    }
}

$products = $db->query("
    SELECT p.*, pc.name as category_name, b.name as brand_name
    FROM products p
    LEFT JOIN product_categories pc ON p.category_id = pc.id
    LEFT JOIN brands b ON p.brand_id = b.id
    ORDER BY p.is_active DESC, p.name
")->fetchAll();

$pCats = $db->query("SELECT * FROM product_categories WHERE is_active=1 ORDER BY name")->fetchAll();
$brands = $db->query("SELECT * FROM brands WHERE is_active=1 ORDER BY name")->fetchAll();
$outlets = $db->query("SELECT * FROM outlets WHERE is_active=1 ORDER BY name")->fetchAll();

// Get stock data for all products/outlets
$stockData = [];
$stockRows = $db->query("SELECT * FROM product_stock")->fetchAll();
foreach ($stockRows as $s) {
    $stockData[$s['product_id']][$s['outlet_id']] = $s['stock'];
}

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><i class="bi bi-box-seam me-2"></i>Products</h4>
    <button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#productModal" onclick="resetProductForm()">
        <i class="bi bi-plus-lg me-1"></i>Tambah Produk
    </button>
</div>

<div class="card shadow-sm">
<div class="table-responsive">
<table class="table table-hover mb-0">
<thead class="table-light">
<tr>
    <th>Produk</th>
    <th>Kategori</th>
    <th>Brand</th>
    <th class="text-end">Harga</th>
    <th>SKU</th>
    <th>Status</th>
    <th class="text-center">Stok/Outlet</th>
    <th class="text-center">Aksi</th>
</tr>
</thead>
<tbody>
<?php foreach ($products as $p): ?>
<tr class="<?= !$p['is_active'] ? 'text-muted' : '' ?>">
    <td>
        <div class="fw-semibold"><?= sanitize($p['name']) ?></div>
        <?php if ($p['description']): ?><small class="text-muted"><?= sanitize(mb_strimwidth($p['description'],0,50,'...')) ?></small><?php endif; ?>
    </td>
    <td><span class="badge bg-light text-dark"><?= sanitize($p['category_name'] ?? '-') ?></span></td>
    <td><?= sanitize($p['brand_name'] ?? '-') ?></td>
    <td class="text-end fw-semibold"><?= formatRupiah($p['price']) ?></td>
    <td><code><?= sanitize($p['sku'] ?? '-') ?></code></td>
    <td>
        <form method="post" class="d-inline">
            <input type="hidden" name="action" value="toggle">
            <input type="hidden" name="id" value="<?= $p['id'] ?>">
            <button type="submit" class="badge <?= $p['is_active'] ? 'bg-success' : 'bg-secondary' ?> border-0" style="cursor:pointer">
                <?= $p['is_active'] ? 'Aktif' : 'Nonaktif' ?>
            </button>
        </form>
    </td>
    <td class="text-center">
        <?php foreach ($outlets as $o): ?>
            <small class="d-block"><?= sanitize($o['name']) ?>: <strong><?= $stockData[$p['id']][$o['id']] ?? 0 ?></strong></small>
        <?php endforeach; ?>
    </td>
    <td class="text-center">
        <button class="btn btn-sm btn-outline-primary" onclick='editProduct(<?= json_encode($p) ?>, <?= json_encode($stockData[$p["id"]] ?? []) ?>)'>
            <i class="bi bi-pencil"></i>
        </button>
        <form method="post" class="d-inline" onsubmit="return confirm('Hapus produk ini?')">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= $p['id'] ?>">
            <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
        </form>
    </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</div>

<!-- Product Modal -->
<div class="modal fade" id="productModal" tabindex="-1">
<div class="modal-dialog modal-dialog-scrollable modal-lg">
<div class="modal-content">
<form method="post" enctype="multipart/form-data">
<div class="modal-header">
    <h5 class="modal-title" id="productModalTitle"><i class="bi bi-plus-circle me-2"></i>Tambah Produk</h5>
    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
</div>
<div class="modal-body">
    <input type="hidden" name="action" id="prodAction" value="add">
    <input type="hidden" name="id" id="prodId" value="">
    <div class="row g-3">
        <div class="col-md-8">
            <label class="form-label">Nama Produk *</label>
            <input type="text" name="name" id="prodName" class="form-control" required>
        </div>
        <div class="col-md-4">
            <label class="form-label">SKU</label>
            <input type="text" name="sku" id="prodSku" class="form-control">
        </div>
        <div class="col-md-4">
            <label class="form-label">Harga *</label>
            <input type="number" name="price" id="prodPrice" class="form-control" required min="0">
        </div>
        <div class="col-md-4">
            <label class="form-label">Kategori</label>
            <select name="category_id" id="prodCat" class="form-select">
                <option value="">-- Pilih --</option>
                <?php foreach ($pCats as $c): ?>
                <option value="<?= $c['id'] ?>"><?= sanitize($c['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label">Brand</label>
            <select name="brand_id" id="prodBrand" class="form-select">
                <option value="">-- Pilih --</option>
                <?php foreach ($brands as $b): ?>
                <option value="<?= $b['id'] ?>"><?= sanitize($b['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12">
            <label class="form-label">Deskripsi</label>
            <textarea name="description" id="prodDesc" class="form-control" rows="2"></textarea>
        </div>
        <div class="col-12">
            <label class="form-label">Gambar</label>
            <input type="file" name="image" class="form-control" accept="image/*">
        </div>
        <div class="col-12">
            <label class="form-label fw-semibold">Stok per Outlet</label>
            <div class="row g-2">
                <?php foreach ($outlets as $o): ?>
                <div class="col-md-4">
                    <label class="form-label small"><?= sanitize($o['name']) ?></label>
                    <input type="number" name="stock_<?= $o['id'] ?>" id="prodStock_<?= $o['id'] ?>" class="form-control form-control-sm" min="0" value="0">
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
<div class="modal-footer">
    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
    <button type="submit" class="btn btn-danger">Simpan</button>
</div>
</form>
</div>
</div>
</div>

<script>
function resetProductForm() {
    document.getElementById('productModalTitle').innerHTML = '<i class="bi bi-plus-circle me-2"></i>Tambah Produk';
    document.getElementById('prodAction').value = 'add';
    document.getElementById('prodId').value = '';
    document.getElementById('prodName').value = '';
    document.getElementById('prodSku').value = '';
    document.getElementById('prodPrice').value = '';
    document.getElementById('prodCat').value = '';
    document.getElementById('prodBrand').value = '';
    document.getElementById('prodDesc').value = '';
    <?php foreach ($outlets as $o): ?>
    document.getElementById('prodStock_<?= $o['id'] ?>').value = '0';
    <?php endforeach; ?>
}
function editProduct(p, stocks) {
    document.getElementById('productModalTitle').innerHTML = '<i class="bi bi-pencil me-2"></i>Edit Produk';
    document.getElementById('prodAction').value = 'edit';
    document.getElementById('prodId').value = p.id;
    document.getElementById('prodName').value = p.name;
    document.getElementById('prodSku').value = p.sku || '';
    document.getElementById('prodPrice').value = p.price;
    document.getElementById('prodCat').value = p.category_id || '';
    document.getElementById('prodBrand').value = p.brand_id || '';
    document.getElementById('prodDesc').value = p.description || '';
    <?php foreach ($outlets as $o): ?>
    document.getElementById('prodStock_<?= $o['id'] ?>').value = stocks['<?= $o['id'] ?>'] || 0;
    <?php endforeach; ?>
    new bootstrap.Modal(document.getElementById('productModal')).show();
}
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>