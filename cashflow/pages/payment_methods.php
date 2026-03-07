<?php
$pageTitle = 'Metode Pembayaran';
$db = getDB();
requireAdmin();

$action = $_POST['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'add' || $action === 'edit') {
        $name     = trim($_POST['name'] ?? '');
        $category = trim($_POST['category'] ?? 'Tunai');
        $sub      = trim($_POST['sub_category'] ?? '');
        $enabled  = isset($_POST['is_enabled']) ? 1 : 0;

        $feeType  = in_array($_POST['fee_type'] ?? '', ['none','percentage','flat']) ? $_POST['fee_type'] : 'none';
        $feeValue = (float)($_POST['fee_value'] ?? 0);
        if ($feeType === 'none') $feeValue = 0;

        if ($name) {
            if ($action === 'add') {
                $db->prepare("INSERT INTO payment_methods (name, category, sub_category, fee_type, fee_value, is_enabled) VALUES (?,?,?,?,?,?)")
                   ->execute([$name, $category, $sub, $feeType, $feeValue, $enabled]);
                flash('Metode pembayaran berhasil ditambahkan!');
            } else {
                $id = (int)($_POST['id'] ?? 0);
                $db->prepare("UPDATE payment_methods SET name=?, category=?, sub_category=?, fee_type=?, fee_value=?, is_enabled=? WHERE id=?")
                   ->execute([$name, $category, $sub, $feeType, $feeValue, $enabled, $id]);
                flash('Metode pembayaran berhasil diperbarui!');
            }
        } else {
            flash('Nama metode tidak boleh kosong!', 'danger');
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $txCount = $db->prepare("SELECT COUNT(*) FROM transactions WHERE payment_method_id=?");
        $txCount->execute([$id]);
        if ((int)$txCount->fetchColumn() > 0) {
            flash('Metode tidak dapat dihapus karena memiliki transaksi!', 'danger');
        } else {
            $db->prepare("DELETE FROM payment_methods WHERE id=?")->execute([$id]);
            flash('Metode pembayaran berhasil dihapus!');
        }
    } elseif ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        $db->prepare("UPDATE payment_methods SET is_enabled = NOT is_enabled WHERE id=?")->execute([$id]);
        flash('Status berhasil diubah!');
    }
    header('Location: ?p=payment_methods');
    exit;
}

$pms = $db->query("SELECT pm.*, (SELECT COUNT(*) FROM transactions WHERE payment_method_id=pm.id) AS tx_count FROM payment_methods pm ORDER BY name")->fetchAll();
$categories = ['Tunai','Transfer','E-Wallet','QRIS','Kartu','Lainnya'];

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <p class="text-muted small mb-0">Kelola metode pembayaran yang tersedia</p>
    <button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#pmModal" data-testid="btn-add-pm">
        <i class="bi bi-plus-lg me-1"></i>Tambah Metode
    </button>
</div>

<div class="card">
    <div class="card-header"><i class="bi bi-credit-card-2-front me-2 text-danger"></i>Metode Pembayaran (<?= count($pms) ?>)</div>
    <div class="card-body p-0">
        <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead><tr><th>#</th><th>Nama</th><th>Kategori</th><th>Fee</th><th>Status</th><th>Transaksi</th><th class="text-center">Aksi</th></tr></thead>
            <tbody>
            <?php if (empty($pms)): ?>
            <tr><td colspan="7"><div class="empty-state"><i class="bi bi-credit-card"></i><p>Belum ada metode pembayaran</p></div></td></tr>
            <?php else: ?>
            <?php foreach ($pms as $i => $pm): ?>
            <?php
                // Format fee display
                if ($pm['fee_type'] === 'percentage' && $pm['fee_value'] > 0) {
                    $feeDisplay = number_format($pm['fee_value'], 2, ',', '.') . '%';
                    $feeBadge   = 'bg-warning text-dark';
                } elseif ($pm['fee_type'] === 'flat' && $pm['fee_value'] > 0) {
                    $feeDisplay = 'Rp ' . number_format($pm['fee_value'], 0, ',', '.');
                    $feeBadge   = 'bg-info text-dark';
                } else {
                    $feeDisplay = 'Tidak Ada';
                    $feeBadge   = 'bg-light text-secondary';
                }
            ?>
            <tr data-testid="pm-row-<?= $pm['id'] ?>">
                <td class="text-muted"><?= $i+1 ?></td>
                <td>
                    <div class="fw-medium"><?= sanitize($pm['name']) ?></div>
                    <?php if ($pm['sub_category']): ?>
                    <small class="text-muted"><?= sanitize($pm['sub_category']) ?></small>
                    <?php endif; ?>
                </td>
                <td><span class="badge bg-light text-secondary"><?= sanitize($pm['category']) ?></span></td>
                <td><span class="badge <?= $feeBadge ?>" data-testid="pm-fee-<?= $pm['id'] ?>"><?= $feeDisplay ?></span></td>
                <td>
                    <form method="POST" style="display:inline">
                        <input type="hidden" name="action" value="toggle">
                        <input type="hidden" name="id" value="<?= $pm['id'] ?>">
                        <button type="submit" class="btn btn-sm <?= $pm['is_enabled'] ? 'btn-success' : 'btn-outline-secondary' ?>" style="font-size:0.72rem;" data-testid="btn-toggle-pm-<?= $pm['id'] ?>">
                            <?= $pm['is_enabled'] ? 'Aktif' : 'Nonaktif' ?>
                        </button>
                    </form>
                </td>
                <td class="text-center"><span class="badge bg-light text-secondary"><?= $pm['tx_count'] ?></span></td>
                <td class="text-center">
                    <button class="btn btn-sm btn-outline-secondary me-1" data-bs-toggle="modal" data-bs-target="#pmModal"
                        onclick="fillEditPm(<?= htmlspecialchars(json_encode($pm)) ?>)"
                        data-testid="btn-edit-pm-<?= $pm['id'] ?>"><i class="bi bi-pencil"></i></button>
                    <?php if ($pm['tx_count'] == 0): ?>
                    <form method="POST" style="display:inline" onsubmit="return confirmDelete()">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= $pm['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger" data-testid="btn-delete-pm-<?= $pm['id'] ?>"><i class="bi bi-trash"></i></button>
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

<div class="modal fade" id="pmModal" tabindex="-1" data-testid="pm-modal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="pmModalTitle"><i class="bi bi-plus-circle me-2 text-danger"></i>Tambah Metode Pembayaran</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" id="pmAction" value="add">
                <input type="hidden" name="id" id="pmId" value="">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Nama Metode <span class="text-danger">*</span></label>
                            <input type="text" name="name" id="pmName" class="form-control" required placeholder="e.g. GoPay" data-testid="pm-name-input">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Kategori</label>
                            <select name="category" id="pmCategory" class="form-select" data-testid="pm-category-select">
                                <?php foreach ($categories as $cat): ?>
                                <option value="<?= $cat ?>"><?= $cat ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Sub Kategori</label>
                            <input type="text" name="sub_category" id="pmSub" class="form-control" placeholder="Opsional" data-testid="pm-sub-input">
                        </div>

                        <!-- Fee Section -->
                        <div class="col-12">
                            <hr class="my-1">
                            <label class="form-label fw-semibold"><i class="bi bi-percent me-1 text-danger"></i>Fee / Biaya Transaksi</label>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">Jenis Fee</label>
                            <select name="fee_type" id="pmFeeType" class="form-select" onchange="toggleFeeValue(this.value)" data-testid="pm-fee-type-select">
                                <option value="none">Tidak Ada Fee</option>
                                <option value="percentage">Persentase (%)</option>
                                <option value="flat">Nominal Tetap (Rp)</option>
                            </select>
                        </div>
                        <div class="col-md-7" id="feeValueWrap" style="display:none;">
                            <label class="form-label" id="feeValueLabel">Nilai Fee</label>
                            <div class="input-group">
                                <span class="input-group-text" id="feeUnitLabel">%</span>
                                <input type="number" name="fee_value" id="pmFeeValue" class="form-control"
                                    min="0" step="0.01" placeholder="0"
                                    data-testid="pm-fee-value-input">
                            </div>
                            <div class="form-text text-muted" id="feeHint"></div>
                        </div>

                        <div class="col-12">
                            <div class="form-check">
                                <input type="checkbox" name="is_enabled" id="pmEnabled" class="form-check-input" value="1" checked data-testid="pm-enabled-check">
                                <label class="form-check-label" for="pmEnabled">Aktif / Digunakan</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger" data-testid="btn-save-pm"><i class="bi bi-save me-1"></i>Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
function toggleFeeValue(type) {
    const wrap  = document.getElementById('feeValueWrap');
    const unit  = document.getElementById('feeUnitLabel');
    const hint  = document.getElementById('feeHint');
    const lbl   = document.getElementById('feeValueLabel');
    if (type === 'none') {
        wrap.style.display = 'none';
        document.getElementById('pmFeeValue').value = '';
    } else {
        wrap.style.display = '';
        if (type === 'percentage') {
            unit.textContent = '%';
            lbl.textContent  = 'Nilai Fee (%)';
            hint.textContent = 'Contoh: 2.5 artinya fee 2.5% dari jumlah transaksi';
            document.getElementById('pmFeeValue').step = '0.01';
            document.getElementById('pmFeeValue').max  = '100';
        } else {
            unit.textContent = 'Rp';
            lbl.textContent  = 'Nominal Fee (Rp)';
            hint.textContent = 'Contoh: 2500 artinya fee tetap Rp 2.500 per transaksi';
            document.getElementById('pmFeeValue').step = '1';
            document.getElementById('pmFeeValue').removeAttribute('max');
        }
    }
}

function fillEditPm(d) {
    document.getElementById('pmModalTitle').innerHTML = '<i class="bi bi-pencil me-2 text-warning"></i>Edit Metode';
    document.getElementById('pmAction').value    = 'edit';
    document.getElementById('pmId').value        = d.id;
    document.getElementById('pmName').value      = d.name;
    document.getElementById('pmCategory').value  = d.category || 'Tunai';
    document.getElementById('pmSub').value       = d.sub_category || '';
    document.getElementById('pmFeeType').value   = d.fee_type || 'none';
    document.getElementById('pmFeeValue').value  = d.fee_value > 0 ? d.fee_value : '';
    document.getElementById('pmEnabled').checked = d.is_enabled == 1;
    toggleFeeValue(d.fee_type || 'none');
}

document.getElementById('pmModal').addEventListener('hidden.bs.modal', function () {
    document.getElementById('pmModalTitle').innerHTML = '<i class="bi bi-plus-circle me-2 text-danger"></i>Tambah Metode';
    document.getElementById('pmAction').value   = 'add';
    document.getElementById('pmId').value       = '';
    document.getElementById('pmName').value     = '';
    document.getElementById('pmSub').value      = '';
    document.getElementById('pmFeeType').value  = 'none';
    document.getElementById('pmFeeValue').value = '';
    document.getElementById('pmEnabled').checked = true;
    toggleFeeValue('none');
});
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
