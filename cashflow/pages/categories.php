<?php
$pageTitle = 'Kategori';
$db = getDB();

$action = $_POST['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'add' || $action === 'edit') {
        $name = trim($_POST['name'] ?? '');
        $type = in_array($_POST['type'] ?? '', ['income','expense']) ? $_POST['type'] : 'income';
        $desc = trim($_POST['description'] ?? '');

        if ($name) {
            if ($action === 'add') {
                $db->prepare("INSERT INTO categories (name, type, description) VALUES (?,?,?)")
                   ->execute([$name, $type, $desc]);
                flash('Kategori berhasil ditambahkan!');
            } else {
                $id = (int)($_POST['id'] ?? 0);
                $db->prepare("UPDATE categories SET name=?, type=?, description=? WHERE id=? AND is_default=0")
                   ->execute([$name, $type, $desc, $id]);
                flash('Kategori berhasil diperbarui!');
            }
        } else {
            flash('Nama kategori tidak boleh kosong!', 'danger');
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $txCount = $db->prepare("SELECT COUNT(*) FROM transactions WHERE category_id=?");
        $txCount->execute([$id]);
        if ((int)$txCount->fetchColumn() > 0) {
            flash('Kategori tidak dapat dihapus karena memiliki transaksi!', 'danger');
        } else {
            $db->prepare("DELETE FROM categories WHERE id=? AND is_default=0")->execute([$id]);
            flash('Kategori berhasil dihapus!');
        }
    }
    header('Location: ?p=categories');
    exit;
}

$incomeCategories  = $db->query("SELECT c.*, (SELECT COUNT(*) FROM transactions WHERE category_id=c.id) AS tx_count FROM categories c WHERE type='income' ORDER BY is_default DESC, name")->fetchAll();
$expenseCategories = $db->query("SELECT c.*, (SELECT COUNT(*) FROM transactions WHERE category_id=c.id) AS tx_count FROM categories c WHERE type='expense' ORDER BY is_default DESC, name")->fetchAll();

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <p class="text-muted small mb-0">Kelola kategori transaksi pemasukan dan pengeluaran</p>
    <button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#catModal" data-testid="btn-add-category">
        <i class="bi bi-plus-lg me-1"></i>Tambah Kategori
    </button>
</div>

<div class="row g-3">
    <!-- Income Categories -->
    <div class="col-md-6">
        <div class="card">
            <div class="card-header d-flex align-items-center gap-2">
                <i class="bi bi-arrow-down-circle-fill text-success"></i>
                <span>Kategori Pemasukan (<?= count($incomeCategories) ?>)</span>
            </div>
            <div class="card-body p-0">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Nama</th><th>Jenis</th><th>Transaksi</th><th class="text-center">Aksi</th></tr></thead>
                    <tbody>
                    <?php if (empty($incomeCategories)): ?>
                    <tr><td colspan="4" class="text-center text-muted py-3">Belum ada kategori</td></tr>
                    <?php else: ?>
                    <?php foreach ($incomeCategories as $cat): ?>
                    <tr data-testid="cat-row-<?= $cat['id'] ?>">
                        <td>
                            <div class="fw-medium"><?= sanitize($cat['name']) ?></div>
                            <?php if ($cat['description']): ?><small class="text-muted"><?= sanitize($cat['description']) ?></small><?php endif; ?>
                        </td>
                        <td><?= $cat['is_default'] ? '<span class="badge bg-secondary">Default</span>' : '<span class="badge bg-light text-secondary">Custom</span>' ?></td>
                        <td class="text-center"><span class="badge bg-light text-secondary"><?= $cat['tx_count'] ?></span></td>
                        <td class="text-center">
                            <?php if (!$cat['is_default']): ?>
                            <button class="btn btn-sm btn-outline-secondary me-1" data-bs-toggle="modal" data-bs-target="#catModal"
                                onclick="fillEditCat(<?= htmlspecialchars(json_encode($cat)) ?>)"
                                data-testid="btn-edit-cat-<?= $cat['id'] ?>"><i class="bi bi-pencil"></i></button>
                            <?php if ($cat['tx_count'] == 0): ?>
                            <form method="POST" style="display:inline" onsubmit="return confirmDelete()">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $cat['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger" data-testid="btn-delete-cat-<?= $cat['id'] ?>"><i class="bi bi-trash"></i></button>
                            </form>
                            <?php endif; ?>
                            <?php else: ?>
                            <span class="text-muted small">-</span>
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

    <!-- Expense Categories -->
    <div class="col-md-6">
        <div class="card">
            <div class="card-header d-flex align-items-center gap-2">
                <i class="bi bi-arrow-up-circle-fill text-danger"></i>
                <span>Kategori Pengeluaran (<?= count($expenseCategories) ?>)</span>
            </div>
            <div class="card-body p-0">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Nama</th><th>Jenis</th><th>Transaksi</th><th class="text-center">Aksi</th></tr></thead>
                    <tbody>
                    <?php if (empty($expenseCategories)): ?>
                    <tr><td colspan="4" class="text-center text-muted py-3">Belum ada kategori</td></tr>
                    <?php else: ?>
                    <?php foreach ($expenseCategories as $cat): ?>
                    <tr data-testid="cat-row-<?= $cat['id'] ?>">
                        <td>
                            <div class="fw-medium"><?= sanitize($cat['name']) ?></div>
                            <?php if ($cat['description']): ?><small class="text-muted"><?= sanitize($cat['description']) ?></small><?php endif; ?>
                        </td>
                        <td><?= $cat['is_default'] ? '<span class="badge bg-secondary">Default</span>' : '<span class="badge bg-light text-secondary">Custom</span>' ?></td>
                        <td class="text-center"><span class="badge bg-light text-secondary"><?= $cat['tx_count'] ?></span></td>
                        <td class="text-center">
                            <?php if (!$cat['is_default']): ?>
                            <button class="btn btn-sm btn-outline-secondary me-1" data-bs-toggle="modal" data-bs-target="#catModal"
                                onclick="fillEditCat(<?= htmlspecialchars(json_encode($cat)) ?>)"
                                data-testid="btn-edit-cat-<?= $cat['id'] ?>"><i class="bi bi-pencil"></i></button>
                            <?php if ($cat['tx_count'] == 0): ?>
                            <form method="POST" style="display:inline" onsubmit="return confirmDelete()">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= $cat['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger" data-testid="btn-delete-cat-<?= $cat['id'] ?>"><i class="bi bi-trash"></i></button>
                            </form>
                            <?php endif; ?>
                            <?php else: ?>
                            <span class="text-muted small">-</span>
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
</div>

<div class="modal fade" id="catModal" tabindex="-1" data-testid="category-modal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="catModalTitle"><i class="bi bi-tags me-2 text-danger"></i>Tambah Kategori</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" id="catAction" value="add">
                <input type="hidden" name="id" id="catId" value="">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Nama Kategori <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="catName" class="form-control" required placeholder="e.g. Penjualan Online" data-testid="category-name-input">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Jenis</label>
                        <select name="type" id="catType" class="form-select" data-testid="category-type-select">
                            <option value="income">Pemasukan</option>
                            <option value="expense">Pengeluaran</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Deskripsi</label>
                        <textarea name="description" id="catDesc" class="form-control" rows="2" placeholder="Deskripsi opsional..." data-testid="category-desc-input"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger" data-testid="btn-save-category"><i class="bi bi-save me-1"></i>Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
function fillEditCat(d) {
    document.getElementById('catModalTitle').innerHTML = '<i class="bi bi-pencil me-2 text-warning"></i>Edit Kategori';
    document.getElementById('catAction').value = 'edit';
    document.getElementById('catId').value   = d.id;
    document.getElementById('catName').value = d.name;
    document.getElementById('catType').value = d.type;
    document.getElementById('catDesc').value = d.description || '';
}
document.getElementById('catModal').addEventListener('hidden.bs.modal', function () {
    document.getElementById('catModalTitle').innerHTML = '<i class="bi bi-tags me-2 text-danger"></i>Tambah Kategori';
    document.getElementById('catAction').value = 'add';
    document.getElementById('catId').value = '';
    document.getElementById('catName').value = '';
    document.getElementById('catType').value = 'income';
    document.getElementById('catDesc').value = '';
});
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
