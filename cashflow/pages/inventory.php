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
<?php include __DIR__ . '/../includes/footer.php'; ?>