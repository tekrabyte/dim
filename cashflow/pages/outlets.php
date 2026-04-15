<?php
$pageTitle = 'Manajemen Outlet';
$db = getDB();
requireAdmin();

$action = $_POST['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'add' || $action === 'edit') {
        $name    = trim($_POST['name'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $phone   = trim($_POST['phone'] ?? '');
        $active  = isset($_POST['is_active']) ? 1 : 0;
        
        // Handle QRIS image upload
        $qrisUrl = null;
        if (isset($_FILES['qris_image']) && $_FILES['qris_image']['error'] === UPLOAD_ERR_OK) {
            $allowedTypes = ['image/jpeg', 'image/png', 'image/jpg'];
            $maxSize = 5 * 1024 * 1024; // 5MB
            
            if (in_array($_FILES['qris_image']['type'], $allowedTypes) && $_FILES['qris_image']['size'] <= $maxSize) {
                $ext = pathinfo($_FILES['qris_image']['name'], PATHINFO_EXTENSION);
                $filename = 'qris_' . uniqid() . '.' . $ext;
                $uploadDir = __DIR__ . '/../uploads/qris/';
                if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                $dest = $uploadDir . $filename;
                
                if (move_uploaded_file($_FILES['qris_image']['tmp_name'], $dest)) {
                    $qrisUrl = '/uploads/qris/' . $filename;
                }
            }
        }

        if ($name) {
            if ($action === 'add') {
                if ($qrisUrl) {
                    $db->prepare("INSERT INTO outlets (name, address, phone, qris_image, is_active) VALUES (?,?,?,?,?)")
                       ->execute([$name, $address, $phone, $qrisUrl, $active]);
                } else {
                    $db->prepare("INSERT INTO outlets (name, address, phone, is_active) VALUES (?,?,?,?)")
                       ->execute([$name, $address, $phone, $active]);
                }
                flash('Outlet berhasil ditambahkan!');
            } else {
                $id = (int)($_POST['id'] ?? 0);
                if ($qrisUrl) {
                    $db->prepare("UPDATE outlets SET name=?, address=?, phone=?, qris_image=?, is_active=? WHERE id=?")
                       ->execute([$name, $address, $phone, $qrisUrl, $active, $id]);
                } else {
                    $db->prepare("UPDATE outlets SET name=?, address=?, phone=?, is_active=? WHERE id=?")
                       ->execute([$name, $address, $phone, $active, $id]);
                }
                flash('Outlet berhasil diperbarui!');
            }
        } else {
            flash('Nama outlet tidak boleh kosong!', 'danger');
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        // Check if outlet has transactions
        $txCount = $db->prepare("SELECT COUNT(*) FROM transactions WHERE outlet_id=?");
        $txCount->execute([$id]);
        if ((int)$txCount->fetchColumn() > 0) {
            flash('Outlet tidak dapat dihapus karena memiliki transaksi!', 'danger');
        } else {
            $db->prepare("DELETE FROM outlets WHERE id=?")->execute([$id]);
            flash('Outlet berhasil dihapus!');
        }
    }
    header('Location: ?p=outlets');
    exit;
}

$outlets = $db->query("SELECT o.*, (SELECT COUNT(*) FROM transactions WHERE outlet_id=o.id) AS tx_count FROM outlets o ORDER BY name")->fetchAll();

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <p class="text-muted small mb-0">Kelola semua outlet / cabang bisnis Anda</p>
    <button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#outletModal" data-testid="btn-add-outlet">
        <i class="bi bi-plus-lg me-1"></i>Tambah Outlet
    </button>
</div>

<div class="card">
    <div class="card-header"><i class="bi bi-shop me-2 text-danger"></i>Daftar Outlet (<?= count($outlets) ?>)</div>
    <div class="card-body p-0">
        <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead><tr><th>#</th><th>Nama Outlet</th><th>Alamat</th><th>Telepon</th><th>Status</th><th>Transaksi</th><th class="text-center">Aksi</th></tr></thead>
            <tbody>
            <?php if (empty($outlets)): ?>
            <tr><td colspan="7"><div class="empty-state"><i class="bi bi-shop"></i><p>Belum ada outlet</p></div></td></tr>
            <?php else: ?>
            <?php foreach ($outlets as $i => $o): ?>
            <tr data-testid="outlet-row-<?= $o['id'] ?>">
                <td class="text-muted"><?= $i+1 ?></td>
                <td class="fw-medium"><?= sanitize($o['name']) ?></td>
                <td class="text-muted small"><?= sanitize($o['address'] ?: '-') ?></td>
                <td class="text-muted small"><?= sanitize($o['phone'] ?: '-') ?></td>
                <td><span class="<?= $o['is_active'] ? 'status-active' : 'status-inactive' ?>"><?= $o['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></td>
                <td class="text-center"><span class="badge bg-light text-secondary"><?= $o['tx_count'] ?></span></td>
                <td class="text-center">
                    <button class="btn btn-sm btn-outline-secondary me-1" data-bs-toggle="modal" data-bs-target="#outletModal"
                        onclick="fillEdit(<?= htmlspecialchars(json_encode($o)) ?>)"
                        data-testid="btn-edit-outlet-<?= $o['id'] ?>"><i class="bi bi-pencil"></i></button>
                    <?php if ($o['tx_count'] == 0): ?>
                    <form method="POST" style="display:inline" onsubmit="return confirmDelete('Hapus outlet ini?')">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= $o['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger" data-testid="btn-delete-outlet-<?= $o['id'] ?>"><i class="bi bi-trash"></i></button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>

<!-- Add/Edit Modal -->
<div class="modal fade" id="outletModal" tabindex="-1" data-testid="outlet-modal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="outletModalTitle"><i class="bi bi-shop me-2 text-danger"></i>Tambah Outlet</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="action" id="outletAction" value="add">
                <input type="hidden" name="id" id="outletId" value="">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Nama Outlet <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="outletName" class="form-control" required placeholder="e.g. Outlet Utama" data-testid="outlet-name-input">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Alamat</label>
                        <textarea name="address" id="outletAddress" class="form-control" rows="2" placeholder="Alamat lengkap..." data-testid="outlet-address-input"></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Telepon</label>
                        <input type="text" name="phone" id="outletPhone" class="form-control" placeholder="e.g. 021-1234567" data-testid="outlet-phone-input">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">QRIS Statis Outlet (Max 5MB)</label>
                        <input type="file" name="qris_image" id="outletQris" class="form-control" accept="image/*">
                        <small class="text-muted">Upload QR code statis untuk pembayaran outlet ini</small>
                        <div id="qrisPreview" class="mt-2"></div>
                    </div>
                    <div class="form-check">
                        <input type="checkbox" name="is_active" id="outletActive" class="form-check-input" value="1" checked data-testid="outlet-active-check">
                        <label class="form-check-label" for="outletActive">Aktif</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger" data-testid="btn-save-outlet"><i class="bi bi-save me-1"></i>Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
function fillEdit(d) {
    document.getElementById('outletModalTitle').innerHTML = '<i class="bi bi-pencil me-2 text-warning"></i>Edit Outlet';
    document.getElementById('outletAction').value  = 'edit';
    document.getElementById('outletId').value      = d.id;
    document.getElementById('outletName').value    = d.name;
    document.getElementById('outletAddress').value = d.address || '';
    document.getElementById('outletPhone').value   = d.phone || '';
    document.getElementById('outletActive').checked = d.is_active == 1;
}
document.getElementById('outletModal').addEventListener('hidden.bs.modal', function () {
    document.getElementById('outletModalTitle').innerHTML = '<i class="bi bi-shop me-2 text-danger"></i>Tambah Outlet';
    document.getElementById('outletAction').value = 'add';
    document.getElementById('outletId').value = '';
    document.getElementById('outletName').value = '';
    document.getElementById('outletAddress').value = '';
    document.getElementById('outletPhone').value = '';
    document.getElementById('outletActive').checked = true;
});
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
