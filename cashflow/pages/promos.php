<?php
$pageTitle = 'Promos';
$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $db->prepare("INSERT INTO promos (name, promo_type, promo_value, min_purchase, description, start_date, end_date) VALUES (?,?,?,?,?,?,?)")
           ->execute([trim($_POST['name']), $_POST['promo_type'], (float)$_POST['promo_value'], (float)($_POST['min_purchase']??0), trim($_POST['description']??''), $_POST['start_date']?:null, $_POST['end_date']?:null]);
        flash('Promo ditambahkan!');
    } elseif ($action === 'edit') {
        $db->prepare("UPDATE promos SET name=?, promo_type=?, promo_value=?, min_purchase=?, description=?, start_date=?, end_date=? WHERE id=?")
           ->execute([trim($_POST['name']), $_POST['promo_type'], (float)$_POST['promo_value'], (float)($_POST['min_purchase']??0), trim($_POST['description']??''), $_POST['start_date']?:null, $_POST['end_date']?:null, (int)$_POST['id']]);
        flash('Promo diupdate!');
    } elseif ($action === 'delete') {
        $db->prepare("DELETE FROM promos WHERE id=?")->execute([(int)$_POST['id']]);
        flash('Promo dihapus!');
    } elseif ($action === 'toggle') {
        $db->prepare("UPDATE promos SET is_active = NOT is_active WHERE id=?")->execute([(int)$_POST['id']]);
        flash('Status promo diubah!');
    }
    header('Location: ?p=promos'); exit;
}

$promos = $db->query("SELECT * FROM promos ORDER BY is_active DESC, created_at DESC")->fetchAll();

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><i class="bi bi-megaphone me-2"></i>Promos</h4>
    <button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#promoModal" onclick="resetPromoForm()"><i class="bi bi-plus-lg me-1"></i>Tambah Promo</button>
</div>
<div class="row g-3">
<?php foreach ($promos as $pr): ?>
<div class="col-md-6 col-lg-4">
    <div class="card shadow-sm <?= !$pr['is_active'] ? 'opacity-50' : '' ?>">
    <div class="card-body">
        <div class="d-flex justify-content-between">
            <h6><?= sanitize($pr['name']) ?></h6>
            <form method="post" class="d-inline"><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $pr['id'] ?>">
                <button class="badge border-0 <?= $pr['is_active'] ? 'bg-success' : 'bg-secondary' ?>" style="cursor:pointer"><?= $pr['is_active'] ? 'Aktif' : 'Nonaktif' ?></button>
            </form>
        </div>
        <div class="display-6 fw-bold text-danger mb-2">
            <?php if ($pr['promo_type']==='percentage'): ?>
                <?= (float)$pr['promo_value'] ?>% OFF
            <?php else: ?>
                <?= formatRupiah($pr['promo_value']) ?> OFF
            <?php endif; ?>
        </div>
        <?php if ($pr['min_purchase'] > 0): ?><small class="text-muted">Min. belanja <?= formatRupiah($pr['min_purchase']) ?></small><br><?php endif; ?>
        <?php if ($pr['start_date']): ?><small class="text-muted"><?= formatDate($pr['start_date']) ?> - <?= formatDate($pr['end_date']) ?></small><?php endif; ?>
        <?php if ($pr['description']): ?><p class="text-muted small mt-1 mb-0"><?= sanitize($pr['description']) ?></p><?php endif; ?>
        <div class="mt-2">
            <button class="btn btn-sm btn-outline-primary" onclick='editPromo(<?= json_encode($pr) ?>)'><i class="bi bi-pencil"></i> Edit</button>
            <form method="post" class="d-inline" onsubmit="return confirm('Hapus promo?')"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $pr['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
        </div>
    </div></div>
</div>
<?php endforeach; ?>
</div>

<div class="modal fade" id="promoModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
<form method="post">
<div class="modal-header"><h5 class="modal-title" id="promoModalTitle">Tambah Promo</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
<div class="modal-body">
    <input type="hidden" name="action" id="prAction" value="add">
    <input type="hidden" name="id" id="prId">
    <div class="mb-3"><label class="form-label">Nama Promo *</label><input type="text" name="name" id="prName" class="form-control" required></div>
    <div class="row g-2 mb-3">
        <div class="col-6"><label class="form-label">Tipe</label><select name="promo_type" id="prType" class="form-select"><option value="percentage">Persentase (%)</option><option value="fixed">Nominal (Rp)</option></select></div>
        <div class="col-6"><label class="form-label">Nilai</label><input type="number" name="promo_value" id="prValue" class="form-control" step="0.01" required></div>
    </div>
    <div class="mb-3"><label class="form-label">Min. Pembelian</label><input type="number" name="min_purchase" id="prMin" class="form-control" value="0"></div>
    <div class="row g-2 mb-3">
        <div class="col-6"><label class="form-label">Mulai</label><input type="date" name="start_date" id="prStart" class="form-control"></div>
        <div class="col-6"><label class="form-label">Selesai</label><input type="date" name="end_date" id="prEnd" class="form-control"></div>
    </div>
    <div class="mb-3"><label class="form-label">Deskripsi</label><textarea name="description" id="prDesc" class="form-control" rows="2"></textarea></div>
</div>
<div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-danger">Simpan</button></div>
</form>
</div></div></div>
<script>
function resetPromoForm(){document.getElementById('prAction').value='add';document.getElementById('prId').value='';document.getElementById('prName').value='';document.getElementById('prType').value='percentage';document.getElementById('prValue').value='';document.getElementById('prMin').value='0';document.getElementById('prStart').value='';document.getElementById('prEnd').value='';document.getElementById('prDesc').value='';document.getElementById('promoModalTitle').textContent='Tambah Promo';}
function editPromo(p){document.getElementById('prAction').value='edit';document.getElementById('prId').value=p.id;document.getElementById('prName').value=p.name;document.getElementById('prType').value=p.promo_type;document.getElementById('prValue').value=p.promo_value;document.getElementById('prMin').value=p.min_purchase;document.getElementById('prStart').value=p.start_date||'';document.getElementById('prEnd').value=p.end_date||'';document.getElementById('prDesc').value=p.description||'';document.getElementById('promoModalTitle').textContent='Edit Promo';new bootstrap.Modal(document.getElementById('promoModal')).show();}
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>