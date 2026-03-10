<?php
$pageTitle = 'Kategori & Brand';
$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $type = $_POST['type'] ?? 'category'; // category or brand
    
    if ($type === 'category') {
        if ($action === 'add') {
            $db->prepare("INSERT INTO product_categories (name, description, icon) VALUES (?,?,?)")
               ->execute([trim($_POST['name']), trim($_POST['description'] ?? ''), trim($_POST['icon'] ?? 'bi-tag')]);
            flash('Kategori ditambahkan!');
        } elseif ($action === 'edit') {
            $db->prepare("UPDATE product_categories SET name=?, description=?, icon=? WHERE id=?")
               ->execute([trim($_POST['name']), trim($_POST['description'] ?? ''), trim($_POST['icon'] ?? 'bi-tag'), (int)$_POST['id']]);
            flash('Kategori diupdate!');
        } elseif ($action === 'delete') {
            $db->prepare("UPDATE product_categories SET is_active=0 WHERE id=?")->execute([(int)$_POST['id']]);
            flash('Kategori dihapus!');
        }
    } elseif ($type === 'brand') {
        if ($action === 'add') {
            $db->prepare("INSERT INTO brands (name, description) VALUES (?,?)")
               ->execute([trim($_POST['name']), trim($_POST['description'] ?? '')]);
            flash('Brand ditambahkan!');
        } elseif ($action === 'edit') {
            $db->prepare("UPDATE brands SET name=?, description=? WHERE id=?")
               ->execute([trim($_POST['name']), trim($_POST['description'] ?? ''), (int)$_POST['id']]);
            flash('Brand diupdate!');
        } elseif ($action === 'delete') {
            $db->prepare("UPDATE brands SET is_active=0 WHERE id=?")->execute([(int)$_POST['id']]);
            flash('Brand dihapus!');
        }
    }
    header('Location: ?p=category_brand'); exit;
}

$categories = $db->query("SELECT pc.*, COUNT(p.id) as product_count FROM product_categories pc LEFT JOIN products p ON pc.id = p.category_id AND p.is_active=1 WHERE pc.is_active=1 GROUP BY pc.id ORDER BY pc.name")->fetchAll();
$brands = $db->query("SELECT b.*, COUNT(p.id) as product_count FROM brands b LEFT JOIN products p ON b.id = p.brand_id AND p.is_active=1 WHERE b.is_active=1 GROUP BY b.id ORDER BY b.name")->fetchAll();

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>
<h4 class="mb-3"><i class="bi bi-tags me-2"></i>Kategori & Brand</h4>

<div class="row g-4">
<!-- Categories -->
<div class="col-md-6">
    <div class="card shadow-sm">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h6 class="mb-0">Kategori Produk</h6>
        <button class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#catModal" onclick="resetCatForm()"><i class="bi bi-plus"></i></button>
    </div>
    <div class="list-group list-group-flush">
        <?php foreach ($categories as $c): ?>
        <div class="list-group-item d-flex justify-content-between align-items-center">
            <div><i class="bi <?= sanitize($c['icon'] ?? 'bi-tag') ?> me-2"></i><strong><?= sanitize($c['name']) ?></strong> <span class="badge bg-light text-dark"><?= $c['product_count'] ?> produk</span></div>
            <div>
                <button class="btn btn-sm btn-outline-primary" onclick='editCat(<?= json_encode($c) ?>)'><i class="bi bi-pencil"></i></button>
                <form method="post" class="d-inline" onsubmit="return confirm('Hapus?')">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="type" value="category">
                    <input type="hidden" name="id" value="<?= $c['id'] ?>">
                    <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                </form>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    </div>
</div>
<!-- Brands -->
<div class="col-md-6">
    <div class="card shadow-sm">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h6 class="mb-0">Brand</h6>
        <button class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#brandModal" onclick="resetBrandForm()"><i class="bi bi-plus"></i></button>
    </div>
    <div class="list-group list-group-flush">
        <?php foreach ($brands as $b): ?>
        <div class="list-group-item d-flex justify-content-between align-items-center">
            <div><strong><?= sanitize($b['name']) ?></strong> <span class="badge bg-light text-dark"><?= $b['product_count'] ?> produk</span></div>
            <div>
                <button class="btn btn-sm btn-outline-primary" onclick='editBrand(<?= json_encode($b) ?>)'><i class="bi bi-pencil"></i></button>
                <form method="post" class="d-inline" onsubmit="return confirm('Hapus?')">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="type" value="brand">
                    <input type="hidden" name="id" value="<?= $b['id'] ?>">
                    <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                </form>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    </div>
</div>
</div>

<!-- Category Modal -->
<div class="modal fade" id="catModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
<form method="post">
<input type="hidden" name="type" value="category">
<div class="modal-header"><h5 class="modal-title" id="catModalTitle">Tambah Kategori</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
<div class="modal-body">
    <input type="hidden" name="action" id="catAction" value="add">
    <input type="hidden" name="id" id="catId">
    <div class="mb-3"><label class="form-label">Nama</label><input type="text" name="name" id="catName" class="form-control" required></div>
    <div class="mb-3"><label class="form-label">Icon (Bootstrap Icons class)</label><input type="text" name="icon" id="catIcon" class="form-control" placeholder="bi-tag"></div>
    <div class="mb-3"><label class="form-label">Deskripsi</label><textarea name="description" id="catDesc" class="form-control" rows="2"></textarea></div>
</div>
<div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-danger">Simpan</button></div>
</form>
</div></div></div>

<!-- Brand Modal -->
<div class="modal fade" id="brandModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
<form method="post">
<input type="hidden" name="type" value="brand">
<div class="modal-header"><h5 class="modal-title" id="brandModalTitle">Tambah Brand</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
<div class="modal-body">
    <input type="hidden" name="action" id="brandAction" value="add">
    <input type="hidden" name="id" id="brandId">
    <div class="mb-3"><label class="form-label">Nama</label><input type="text" name="name" id="brandName" class="form-control" required></div>
    <div class="mb-3"><label class="form-label">Deskripsi</label><textarea name="description" id="brandDesc" class="form-control" rows="2"></textarea></div>
</div>
<div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-danger">Simpan</button></div>
</form>
</div></div></div>

<script>
function resetCatForm(){document.getElementById('catAction').value='add';document.getElementById('catId').value='';document.getElementById('catName').value='';document.getElementById('catIcon').value='';document.getElementById('catDesc').value='';document.getElementById('catModalTitle').textContent='Tambah Kategori';}
function editCat(c){document.getElementById('catAction').value='edit';document.getElementById('catId').value=c.id;document.getElementById('catName').value=c.name;document.getElementById('catIcon').value=c.icon||'';document.getElementById('catDesc').value=c.description||'';document.getElementById('catModalTitle').textContent='Edit Kategori';new bootstrap.Modal(document.getElementById('catModal')).show();}
function resetBrandForm(){document.getElementById('brandAction').value='add';document.getElementById('brandId').value='';document.getElementById('brandName').value='';document.getElementById('brandDesc').value='';document.getElementById('brandModalTitle').textContent='Tambah Brand';}
function editBrand(b){document.getElementById('brandAction').value='edit';document.getElementById('brandId').value=b.id;document.getElementById('brandName').value=b.name;document.getElementById('brandDesc').value=b.description||'';document.getElementById('brandModalTitle').textContent='Edit Brand';new bootstrap.Modal(document.getElementById('brandModal')).show();}
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>