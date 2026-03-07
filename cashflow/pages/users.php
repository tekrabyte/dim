<?php
$pageTitle = 'Manajemen Pengguna';
$db = getDB();
requireAdmin();

$action = $_POST['action'] ?? '';
$currentUserId = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'add' || $action === 'edit') {
        $username  = trim($_POST['username'] ?? '');
        $fullName  = trim($_POST['full_name'] ?? '');
        $email     = trim($_POST['email'] ?? '');
        $role      = in_array($_POST['role'] ?? '', ['admin','user']) ? $_POST['role'] : 'user';
        $password  = $_POST['password'] ?? '';
        $active    = isset($_POST['is_active']) ? 1 : 0;

        if ($username) {
            if ($action === 'add') {
                if (empty($password)) {
                    flash('Password tidak boleh kosong untuk pengguna baru!', 'danger');
                    header('Location: ?p=users');
                    exit;
                }
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $db->prepare("INSERT INTO users (username, email, full_name, role, password, is_active) VALUES (?,?,?,?,?,?)")
                   ->execute([$username, $email, $fullName, $role, $hash, $active]);
                flash('Pengguna berhasil ditambahkan!');
            } else {
                $id = (int)($_POST['id'] ?? 0);
                if (!empty($password)) {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $db->prepare("UPDATE users SET username=?, email=?, full_name=?, role=?, password=?, is_active=? WHERE id=?")
                       ->execute([$username, $email, $fullName, $role, $hash, $active, $id]);
                } else {
                    $db->prepare("UPDATE users SET username=?, email=?, full_name=?, role=?, is_active=? WHERE id=?")
                       ->execute([$username, $email, $fullName, $role, $active, $id]);
                }
                flash('Pengguna berhasil diperbarui!');
            }
        } else {
            flash('Username tidak boleh kosong!', 'danger');
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id === $currentUserId) {
            flash('Tidak dapat menghapus akun sendiri!', 'danger');
        } else {
            $db->prepare("DELETE FROM users WHERE id=?")->execute([$id]);
            flash('Pengguna berhasil dihapus!');
        }
    }
    header('Location: ?p=users');
    exit;
}

$users = $db->query("SELECT u.*, (SELECT COUNT(*) FROM transactions WHERE created_by=u.id) AS tx_count FROM users u ORDER BY role, username")->fetchAll();

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <p class="text-muted small mb-0">Kelola akses pengguna sistem</p>
    <button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#userModal" data-testid="btn-add-user">
        <i class="bi bi-person-plus me-1"></i>Tambah Pengguna
    </button>
</div>

<div class="card">
    <div class="card-header"><i class="bi bi-people me-2 text-danger"></i>Daftar Pengguna (<?= count($users) ?>)</div>
    <div class="card-body p-0">
        <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead><tr><th>#</th><th>Nama Lengkap</th><th>Username</th><th>Email</th><th>Role</th><th>Status</th><th>Transaksi</th><th class="text-center">Aksi</th></tr></thead>
            <tbody>
            <?php if (empty($users)): ?>
            <tr><td colspan="8"><div class="empty-state"><i class="bi bi-people"></i><p>Belum ada pengguna</p></div></td></tr>
            <?php else: ?>
            <?php foreach ($users as $i => $u): ?>
            <tr data-testid="user-row-<?= $u['id'] ?>">
                <td class="text-muted"><?= $i+1 ?></td>
                <td>
                    <div class="fw-medium"><?= sanitize($u['full_name'] ?: $u['username']) ?></div>
                    <?php if ($u['id'] === $currentUserId): ?><small class="text-muted">(Anda)</small><?php endif; ?>
                </td>
                <td><span class="badge bg-light text-dark"><?= sanitize($u['username']) ?></span></td>
                <td class="text-muted small"><?= sanitize($u['email'] ?: '-') ?></td>
                <td>
                    <span class="badge <?= $u['role']==='admin' ? 'bg-danger' : 'bg-secondary' ?>">
                        <?= ucfirst($u['role']) ?>
                    </span>
                </td>
                <td><span class="<?= $u['is_active'] ? 'status-active' : 'status-inactive' ?>"><?= $u['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></td>
                <td class="text-center"><span class="badge bg-light text-secondary"><?= $u['tx_count'] ?></span></td>
                <td class="text-center">
                    <button class="btn btn-sm btn-outline-secondary me-1" data-bs-toggle="modal" data-bs-target="#userModal"
                        onclick="fillEditUser(<?= htmlspecialchars(json_encode($u)) ?>)"
                        data-testid="btn-edit-user-<?= $u['id'] ?>"><i class="bi bi-pencil"></i></button>
                    <?php if ($u['id'] !== $currentUserId): ?>
                    <form method="POST" style="display:inline" onsubmit="return confirmDelete()">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= $u['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger" data-testid="btn-delete-user-<?= $u['id'] ?>"><i class="bi bi-trash"></i></button>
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

<div class="modal fade" id="userModal" tabindex="-1" data-testid="user-modal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="userModalTitle"><i class="bi bi-person-plus me-2 text-danger"></i>Tambah Pengguna</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" id="userAction" value="add">
                <input type="hidden" name="id" id="userId" value="">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Username <span class="text-danger">*</span></label>
                            <input type="text" name="username" id="userUsername" class="form-control" required placeholder="e.g. kasir1" data-testid="user-username-input">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Nama Lengkap</label>
                            <input type="text" name="full_name" id="userFullname" class="form-control" placeholder="e.g. Budi Santoso" data-testid="user-fullname-input">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" id="userEmail" class="form-control" placeholder="email@domain.com" data-testid="user-email-input">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Role</label>
                            <select name="role" id="userRole" class="form-select" data-testid="user-role-select">
                                <option value="user">User (Kasir)</option>
                                <option value="admin">Admin</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Password <span id="pwReq" class="text-danger">*</span></label>
                            <input type="password" name="password" id="userPassword" class="form-control" placeholder="Isi untuk set/ubah password" data-testid="user-password-input">
                            <div id="pwHint" class="form-text text-muted d-none">Kosongkan jika tidak ingin mengubah password</div>
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input type="checkbox" name="is_active" id="userActive" class="form-check-input" value="1" checked data-testid="user-active-check">
                                <label class="form-check-label" for="userActive">Aktif</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger" data-testid="btn-save-user"><i class="bi bi-save me-1"></i>Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
function fillEditUser(d) {
    document.getElementById('userModalTitle').innerHTML = '<i class="bi bi-pencil me-2 text-warning"></i>Edit Pengguna';
    document.getElementById('userAction').value   = 'edit';
    document.getElementById('userId').value       = d.id;
    document.getElementById('userUsername').value = d.username;
    document.getElementById('userFullname').value = d.full_name || '';
    document.getElementById('userEmail').value    = d.email || '';
    document.getElementById('userRole').value     = d.role || 'user';
    document.getElementById('userPassword').value = '';
    document.getElementById('userActive').checked = d.is_active == 1;
    document.getElementById('pwReq').style.display = 'none';
    document.getElementById('pwHint').classList.remove('d-none');
}
document.getElementById('userModal').addEventListener('hidden.bs.modal', function () {
    document.getElementById('userModalTitle').innerHTML = '<i class="bi bi-person-plus me-2 text-danger"></i>Tambah Pengguna';
    document.getElementById('userAction').value = 'add';
    document.getElementById('userId').value = '';
    document.getElementById('userUsername').value = '';
    document.getElementById('userFullname').value = '';
    document.getElementById('userEmail').value = '';
    document.getElementById('userPassword').value = '';
    document.getElementById('userActive').checked = true;
    document.getElementById('pwReq').style.display = '';
    document.getElementById('pwHint').classList.add('d-none');
});
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
