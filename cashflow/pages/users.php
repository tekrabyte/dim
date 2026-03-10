<?php
$pageTitle = 'Staff Management';
$db = getDB();
requireAdmin();

$action = $_POST['action'] ?? '';
$currentUserId = (int)$_SESSION['user_id'];
$outlets = getOutlets();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'add' || $action === 'edit') {
        $username  = trim($_POST['username'] ?? '');
        $fullName  = trim($_POST['full_name'] ?? '');
        $email     = trim($_POST['email'] ?? '');
        $role      = $_POST['role'] ?? 'user';
        $validRoles = ['owner','admin','manager','kasir','staff','user'];
        if (!in_array($role, $validRoles)) $role = 'user';
        $password  = $_POST['password'] ?? '';
        $active    = isset($_POST['is_active']) ? 1 : 0;
        $outletId  = $_POST['outlet_id'] ?: null;

        if ($username) {
            if ($action === 'add') {
                if (empty($password)) {
                    flash('Password tidak boleh kosong!', 'danger');
                    header('Location: ?p=users'); exit;
                }
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $db->prepare("INSERT INTO users (username, email, full_name, role, outlet_id, password, is_active) VALUES (?,?,?,?,?,?,?)")
                   ->execute([$username, $email, $fullName, $role, $outletId, $hash, $active]);
                flash('Staff berhasil ditambahkan!');
            } else {
                $id = (int)($_POST['id'] ?? 0);
                if (!empty($password)) {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $db->prepare("UPDATE users SET username=?, email=?, full_name=?, role=?, outlet_id=?, password=?, is_active=? WHERE id=?")
                       ->execute([$username, $email, $fullName, $role, $outletId, $hash, $active, $id]);
                } else {
                    $db->prepare("UPDATE users SET username=?, email=?, full_name=?, role=?, outlet_id=?, is_active=? WHERE id=?")
                       ->execute([$username, $email, $fullName, $role, $outletId, $active, $id]);
                }
                flash('Staff berhasil diperbarui!');
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id === $currentUserId) {
            flash('Tidak dapat menghapus akun sendiri!', 'danger');
        } else {
            $db->prepare("DELETE FROM users WHERE id=?")->execute([$id]);
            flash('Staff berhasil dihapus!');
        }
    }
    header('Location: ?p=users'); exit;
}

$users = $db->query("SELECT u.*, o.name as outlet_name FROM users u LEFT JOIN outlets o ON u.outlet_id = o.id ORDER BY u.role, u.username")->fetchAll();

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><i class="bi bi-people me-2"></i>Staff Management</h4>
    <button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#staffModal" onclick="resetStaffForm()">
        <i class="bi bi-plus-lg me-1"></i>Tambah Staff
    </button>
</div>

<!-- Role Legend -->
<div class="d-flex gap-2 mb-3 flex-wrap">
    <span class="badge bg-danger">Owner</span>
    <span class="badge bg-warning text-dark">Admin</span>
    <span class="badge bg-info text-dark">Manager</span>
    <span class="badge bg-primary">Kasir</span>
    <span class="badge bg-secondary">Staff</span>
    <span class="badge bg-light text-dark">User</span>
</div>

<div class="card shadow-sm">
<div class="table-responsive">
<table class="table table-hover mb-0">
<thead class="table-light">
<tr><th>Username</th><th>Nama</th><th>Email</th><th>Role</th><th>Outlet</th><th>Status</th><th class="text-center">Aksi</th></tr>
</thead>
<tbody>
<?php foreach ($users as $u): ?>
<tr>
    <td><code><?= sanitize($u['username']) ?></code></td>
    <td class="fw-semibold"><?= sanitize($u['full_name'] ?? '-') ?></td>
    <td><?= sanitize($u['email'] ?? '-') ?></td>
    <td>
        <?php
        $roleColors = ['owner'=>'bg-danger','admin'=>'bg-warning text-dark','manager'=>'bg-info text-dark','kasir'=>'bg-primary','staff'=>'bg-secondary','user'=>'bg-light text-dark'];
        $roleCls = $roleColors[$u['role']] ?? 'bg-light text-dark';
        ?>
        <span class="badge <?= $roleCls ?>"><?= ucfirst($u['role']) ?></span>
    </td>
    <td><?= sanitize($u['outlet_name'] ?? 'Semua') ?></td>
    <td><span class="badge <?= $u['is_active'] ? 'bg-success' : 'bg-secondary' ?>"><?= $u['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></td>
    <td class="text-center">
        <?php if ($u['id'] !== $currentUserId): ?>
        <button class="btn btn-sm btn-outline-primary" onclick='editStaff(<?= json_encode($u) ?>)'><i class="bi bi-pencil"></i></button>
        <form method="post" class="d-inline" onsubmit="return confirm('Hapus staff ini?')">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= $u['id'] ?>">
            <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
        </form>
        <?php endif; ?>
    </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
</div>

<!-- Staff Modal -->
<div class="modal fade" id="staffModal" tabindex="-1">
<div class="modal-dialog modal-dialog-scrollable">
<div class="modal-content">
<form method="post">
<div class="modal-header">
    <h5 class="modal-title" id="staffModalTitle"><i class="bi bi-plus-circle me-2"></i>Tambah Staff</h5>
    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
</div>
<div class="modal-body">
    <input type="hidden" name="action" id="sfAction" value="add">
    <input type="hidden" name="id" id="sfId">
    <div class="mb-3"><label class="form-label">Username *</label><input type="text" name="username" id="sfUsername" class="form-control" required></div>
    <div class="mb-3"><label class="form-label">Nama Lengkap</label><input type="text" name="full_name" id="sfFullname" class="form-control"></div>
    <div class="mb-3"><label class="form-label">Email</label><input type="email" name="email" id="sfEmail" class="form-control"></div>
    <div class="row g-2 mb-3">
        <div class="col-6">
            <label class="form-label">Role *</label>
            <select name="role" id="sfRole" class="form-select">
                <option value="owner">Owner</option>
                <option value="admin">Admin</option>
                <option value="manager">Manager</option>
                <option value="kasir">Kasir</option>
                <option value="staff">Staff</option>
                <option value="user">User</option>
            </select>
        </div>
        <div class="col-6">
            <label class="form-label">Outlet</label>
            <select name="outlet_id" id="sfOutlet" class="form-select">
                <option value="">Semua Outlet</option>
                <?php foreach ($outlets as $o): ?>
                <option value="<?= $o['id'] ?>"><?= sanitize($o['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <small class="text-muted">Kasir/Staff harus pilih outlet</small>
        </div>
    </div>
    <div class="mb-3">
        <label class="form-label">Password <small class="text-muted" id="sfPwdHint">(wajib untuk staff baru)</small></label>
        <input type="password" name="password" id="sfPassword" class="form-control">
    </div>
    <div class="form-check mb-3">
        <input type="checkbox" name="is_active" id="sfActive" class="form-check-input" value="1" checked>
        <label class="form-check-label" for="sfActive">Aktif</label>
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
function resetStaffForm() {
    document.getElementById('staffModalTitle').innerHTML = '<i class="bi bi-plus-circle me-2"></i>Tambah Staff';
    document.getElementById('sfAction').value = 'add';
    document.getElementById('sfId').value = '';
    document.getElementById('sfUsername').value = '';
    document.getElementById('sfFullname').value = '';
    document.getElementById('sfEmail').value = '';
    document.getElementById('sfRole').value = 'kasir';
    document.getElementById('sfOutlet').value = '';
    document.getElementById('sfPassword').value = '';
    document.getElementById('sfActive').checked = true;
    document.getElementById('sfPwdHint').textContent = '(wajib untuk staff baru)';
}
function editStaff(u) {
    document.getElementById('staffModalTitle').innerHTML = '<i class="bi bi-pencil me-2"></i>Edit Staff';
    document.getElementById('sfAction').value = 'edit';
    document.getElementById('sfId').value = u.id;
    document.getElementById('sfUsername').value = u.username;
    document.getElementById('sfFullname').value = u.full_name || '';
    document.getElementById('sfEmail').value = u.email || '';
    document.getElementById('sfRole').value = u.role;
    document.getElementById('sfOutlet').value = u.outlet_id || '';
    document.getElementById('sfPassword').value = '';
    document.getElementById('sfActive').checked = u.is_active == 1;
    document.getElementById('sfPwdHint').textContent = '(kosongkan jika tidak diubah)';
    new bootstrap.Modal(document.getElementById('staffModal')).show();
}

// Reset modal when hidden
document.getElementById('staffModal').addEventListener('hidden.bs.modal', resetStaffForm);
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
