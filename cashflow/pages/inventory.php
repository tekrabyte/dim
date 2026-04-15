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

// Handle stock transfer (bulk)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'transfer_stock_bulk') {
    $fromOutlet = (int)$_POST['from_outlet'];
    $toOutlet = (int)$_POST['to_outlet'];
    $productIds = $_POST['product_ids'] ?? [];
    $notes = trim($_POST['notes'] ?? 'Bulk transfer');
    
    if ($fromOutlet === $toOutlet) {
        flash('Outlet asal dan tujuan tidak boleh sama!', 'error');
        header('Location: ?p=inventory'); exit;
    }
    
    if (empty($productIds)) {
        flash('Pilih minimal 1 produk untuk ditransfer!', 'error');
        header('Location: ?p=inventory'); exit;
    }
    
    $db->beginTransaction();
    $transferredCount = 0;
    $errors = [];
    
    try {
        foreach ($productIds as $productId) {
            $productId = (int)$productId;
            $qty = (int)($_POST["qty_$productId"] ?? 0);
            
            if ($qty <= 0) continue;
            
            // Check stock availability
            $checkStock = $db->prepare("SELECT stock FROM product_stock WHERE product_id=? AND outlet_id=?");
            $checkStock->execute([$productId, $fromOutlet]);
            $currentStock = (int)($checkStock->fetchColumn() ?? 0);
            
            if ($currentStock < $qty) {
                $errors[] = "Produk ID $productId: Stok tidak cukup ($currentStock < $qty)";
                continue;
            }
            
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
            
            $transferredCount++;
        }
        
        $db->commit();
        
        if ($transferredCount > 0) {
            flash("Berhasil transfer $transferredCount produk!" . (!empty($errors) ? " (Beberapa gagal: " . implode(', ', $errors) . ")" : ''));
        } else {
            flash('Tidak ada produk yang ditransfer!', 'error');
        }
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
<div class="modal-dialog modal-dialog-centered modal-xl">
<div class="modal-content">
<form method="post">
<input type="hidden" name="action" value="transfer_stock_bulk">
<div class="modal-header bg-danger text-white">
    <h5 class="modal-title"><i class="bi bi-arrow-left-right me-2"></i>Transfer Stok Antar Outlet (Bulk)</h5>
    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
</div>
<div class="modal-body">
    <div class="row">
        <!-- Step 1: Select Outlets -->
        <div class="col-md-6 mb-3">
            <label class="form-label fw-semibold">1. Dari Outlet <span class="text-danger">*</span></label>
            <select name="from_outlet" id="fromOutlet" class="form-select form-select-lg" required onchange="loadOutletProducts()">
                <option value="">Pilih Outlet Asal</option>
                <?php foreach ($outlets as $o): ?>
                <option value="<?= $o['id'] ?>"><?= sanitize($o['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-6 mb-3">
            <label class="form-label fw-semibold">2. Ke Outlet <span class="text-danger">*</span></label>
            <select name="to_outlet" id="toOutlet" class="form-select form-select-lg" required>
                <option value="">Pilih Outlet Tujuan</option>
                <?php foreach ($outlets as $o): ?>
                <option value="<?= $o['id'] ?>"><?= sanitize($o['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    
    <!-- Step 2: Product List with Stock -->
    <div id="productListSection" style="display:none;">
        <label class="form-label fw-semibold mb-2">3. Pilih Produk & Masukkan Jumlah Transfer <span class="text-danger">*</span></label>
        <div class="alert alert-info">
            <i class="bi bi-info-circle me-2"></i>
            <strong>Bulk Transfer:</strong> Centang produk yang ingin ditransfer, masukkan jumlah, lalu klik Transfer Stok.
        </div>
        <div id="productList" class="border rounded" style="max-height:400px;overflow-y:auto;background:#fff;">
            <p class="text-muted text-center p-3">Pilih outlet terlebih dahulu...</p>
        </div>
    </div>
</div>
<div class="modal-footer">
    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
    <button type="submit" class="btn btn-danger btn-lg" id="submitTransferBtn" disabled>
        <i class="bi bi-arrow-left-right me-2"></i>Transfer Stok <span id="selectedCount"></span>
    </button>
</div>
</form>
</div>
</div>
</div>

<script>
let productsData = [];

function loadOutletProducts() {
    const outletId = document.getElementById('fromOutlet').value;
    const productListSection = document.getElementById('productListSection');
    const productList = document.getElementById('productList');
    
    document.getElementById('submitTransferBtn').disabled = true;
    document.getElementById('selectedCount').textContent = '';
    
    if (!outletId) {
        productListSection.style.display = 'none';
        return;
    }
    
    productListSection.style.display = 'block';
    productList.innerHTML = '<p class="text-center text-muted p-3"><span class="spinner-border spinner-border-sm me-2"></span>Loading produk...</p>';
    
    fetch(`?api=get_outlet_products&outlet_id=${outletId}`)
        .then(r => r.json())
        .then(data => {
            productsData = data.products || [];
            
            if (productsData.length === 0) {
                productList.innerHTML = '<p class="text-center text-muted p-3">Tidak ada produk dengan stok di outlet ini</p>';
                return;
            }
            
            let html = '<table class="table table-hover mb-0">';
            html += '<thead class="table-light sticky-top"><tr>';
            html += '<th width="40"><input type="checkbox" id="selectAll" onchange="toggleSelectAll(this)"></th>';
            html += '<th>Produk</th><th width="100" class="text-center">Stok</th><th width="150">Jumlah Transfer</th></tr></thead>';
            html += '<tbody>';
            
            productsData.forEach(p => {
                const stockBadge = p.stock > 10 ? 'bg-success' : (p.stock > 0 ? 'bg-warning text-dark' : 'bg-secondary');
                const disabled = p.stock === 0;
                
                html += `<tr class="${disabled ? 'table-secondary' : ''}">`;
                html += `<td><input type="checkbox" class="product-check" data-product-id="${p.id}" data-stock="${p.stock}" onchange="updateSelectedCount()" ${disabled ? 'disabled' : ''}></td>`;
                html += `<td>
                    <strong>${p.name}</strong>
                    <br><small class="text-muted">SKU: ${p.sku || '-'} | ${p.category || '-'}</small>
                </td>`;
                html += `<td class="text-center"><span class="badge ${stockBadge} rounded-pill">${p.stock}</span></td>`;
                html += `<td>
                    <input type="number" 
                           name="qty_${p.id}" 
                           class="form-control form-control-sm qty-input" 
                           min="1" 
                           max="${p.stock}" 
                           placeholder="0"
                           ${disabled ? 'disabled' : ''}
                           onchange="autoCheckProduct(${p.id})">
                    <input type="hidden" name="product_ids[]" value="${p.id}" disabled class="product-id-${p.id}">
                </td>`;
                html += '</tr>';
            });
            
            html += '</tbody></table>';
            productList.innerHTML = html;
        })
        .catch(err => {
            productList.innerHTML = '<p class="text-center text-danger p-3">Error loading products</p>';
            console.error(err);
        });
}

function toggleSelectAll(checkbox) {
    const checkboxes = document.querySelectorAll('.product-check:not(:disabled)');
    checkboxes.forEach(cb => {
        cb.checked = checkbox.checked;
    });
    updateSelectedCount();
}

function autoCheckProduct(productId) {
    const qtyInput = document.querySelector(`input[name="qty_${productId}"]`);
    const checkbox = document.querySelector(`.product-check[data-product-id="${productId}"]`);
    
    if (qtyInput && checkbox && parseInt(qtyInput.value) > 0) {
        checkbox.checked = true;
        updateSelectedCount();
    }
}

function updateSelectedCount() {
    const checkedBoxes = document.querySelectorAll('.product-check:checked');
    const count = checkedBoxes.length;
    const submitBtn = document.getElementById('submitTransferBtn');
    const countSpan = document.getElementById('selectedCount');
    
    if (count > 0) {
        submitBtn.disabled = false;
        countSpan.textContent = `(${count} produk)`;
        
        // Enable/disable hidden inputs based on checkbox
        checkedBoxes.forEach(cb => {
            const productId = cb.dataset.productId;
            const hiddenInput = document.querySelector(`.product-id-${productId}`);
            if (hiddenInput) hiddenInput.disabled = false;
        });
        
        // Disable unchecked products
        const uncheckedBoxes = document.querySelectorAll('.product-check:not(:checked)');
        uncheckedBoxes.forEach(cb => {
            const productId = cb.dataset.productId;
            const hiddenInput = document.querySelector(`.product-id-${productId}`);
            if (hiddenInput) hiddenInput.disabled = true;
        });
    } else {
        submitBtn.disabled = true;
        countSpan.textContent = '';
    }
}

// Validate before submit
document.querySelector('#transferModal form').addEventListener('submit', function(e) {
    const fromOutlet = document.getElementById('fromOutlet').value;
    const toOutlet = document.getElementById('toOutlet').value;
    
    if (fromOutlet === toOutlet) {
        e.preventDefault();
        alert('Outlet asal dan tujuan tidak boleh sama!');
        return false;
    }
    
    const checkedBoxes = document.querySelectorAll('.product-check:checked');
    let hasError = false;
    
    checkedBoxes.forEach(cb => {
        const productId = cb.dataset.productId;
        const qtyInput = document.querySelector(`input[name="qty_${productId}"]`);
        const stock = parseInt(cb.dataset.stock);
        const qty = parseInt(qtyInput.value || 0);
        
        if (qty <= 0) {
            hasError = true;
            qtyInput.classList.add('is-invalid');
        } else if (qty > stock) {
            hasError = true;
            qtyInput.classList.add('is-invalid');
            alert(`Stok ${productId} tidak cukup! Tersedia: ${stock}`);
        } else {
            qtyInput.classList.remove('is-invalid');
        }
    });
    
    if (hasError) {
        e.preventDefault();
        return false;
    }
});

// Reset modal on close
document.getElementById('transferModal').addEventListener('hidden.bs.modal', function () {
    document.getElementById('fromOutlet').value = '';
    document.getElementById('toOutlet').value = '';
    document.getElementById('productListSection').style.display = 'none';
    document.getElementById('submitTransferBtn').disabled = true;
    document.getElementById('selectedCount').textContent = '';
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>