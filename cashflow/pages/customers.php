<?php
$pageTitle = 'Customers';
$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $db->prepare("INSERT INTO customers (name, phone, email, address) VALUES (?,?,?,?)")
           ->execute([trim($_POST['name']), trim($_POST['phone'] ?? ''), trim($_POST['email'] ?? ''), trim($_POST['address'] ?? '')]);
        flash('Customer ditambahkan!');
    } elseif ($action === 'edit') {
        $db->prepare("UPDATE customers SET name=?, phone=?, email=?, address=? WHERE id=?")
           ->execute([trim($_POST['name']), trim($_POST['phone'] ?? ''), trim($_POST['email'] ?? ''), trim($_POST['address'] ?? ''), (int)$_POST['id']]);
        flash('Customer diupdate!');
    } elseif ($action === 'delete') {
        $db->prepare("UPDATE customers SET is_active=0 WHERE id=?")->execute([(int)$_POST['id']]);
        flash('Customer dihapus!');
    } elseif ($action === 'reset_password') {
        $customerId = (int)$_POST['id'];
        $newPassword = substr(str_shuffle('abcdefghijkmnpqrstuvwxyz23456789'), 0, 8);
        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
        
        $db->prepare("UPDATE customers SET password=? WHERE id=?")->execute([$hashedPassword, $customerId]);
        
        $customer = $db->prepare("SELECT name, email FROM customers WHERE id=?");
        $customer->execute([$customerId]);
        $cust = $customer->fetch();
        
        flash("Password reset! Password baru: <strong>$newPassword</strong> untuk {$cust['name']} ({$cust['email']})");
    }
    header('Location: ?p=customers'); exit;
}

$customers = $db->query("SELECT c.*, (SELECT COUNT(*) FROM pos_orders po WHERE po.customer_id=c.id) as order_count FROM customers c WHERE c.is_active=1 ORDER BY c.name")->fetchAll();

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><i class="bi bi-person-check me-2"></i>Customers</h4>
    <button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#custModal" onclick="resetCustForm()"><i class="bi bi-plus-lg me-1"></i>Tambah</button>
</div>
<div class="card shadow-sm"><div class="table-responsive">
<table class="table table-hover mb-0">
<thead class="table-light"><tr><th>Nama</th><th>Telepon</th><th>Email</th><th>Alamat</th><th class="text-center">Orders</th><th class="text-center">Aksi</th></tr></thead>
<tbody>
<?php foreach ($customers as $c): ?>
<tr>
    <td class="fw-semibold"><?= sanitize($c['name']) ?></td>
    <td><?= sanitize($c['phone'] ?? '-') ?></td>
    <td><?= sanitize($c['email'] ?? '-') ?></td>
    <td><?= sanitize(mb_strimwidth($c['address'] ?? '-', 0, 40, '...')) ?></td>
    <td class="text-center"><span class="badge bg-primary"><?= $c['order_count'] ?></span></td>
    <td class="text-center">
        <button class="btn btn-sm btn-outline-primary" onclick='editCust(<?= json_encode($c) ?>)'><i class="bi bi-pencil"></i></button>
        <?php if ($c['email'] && $c['password']): ?>
        <form method="post" class="d-inline" onsubmit="return confirm('Reset password customer ini?')"><input type="hidden" name="action" value="reset_password"><input type="hidden" name="id" value="<?= $c['id'] ?>"><button class="btn btn-sm btn-outline-warning" title="Reset Password"><i class="bi bi-key"></i></button></form>
        <?php endif; ?>
        <form method="post" class="d-inline" onsubmit="return confirm('Hapus?')"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $c['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
    </td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>

<div class="modal fade" id="custModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
<form method="post">
<div class="modal-header"><h5 class="modal-title" id="custModalTitle">Tambah Customer</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
<div class="modal-body">
    <input type="hidden" name="action" id="custAction" value="add">
    <input type="hidden" name="id" id="custId">
    <div class="mb-3"><label class="form-label">Nama *</label><input type="text" name="name" id="custName" class="form-control" required></div>
    <div class="mb-3"><label class="form-label">Telepon</label><input type="text" name="phone" id="custPhone" class="form-control"></div>
    <div class="mb-3"><label class="form-label">Email</label><input type="email" name="email" id="custEmail" class="form-control"></div>
    <div class="mb-3"><label class="form-label">Alamat</label><textarea name="address" id="custAddr" class="form-control" rows="2"></textarea></div>
</div>
<div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-danger">Simpan</button></div>
</form>
</div></div></div>
<script>
function resetCustForm(){document.getElementById('custAction').value='add';document.getElementById('custId').value='';document.getElementById('custName').value='';document.getElementById('custPhone').value='';document.getElementById('custEmail').value='';document.getElementById('custAddr').value='';document.getElementById('custModalTitle').textContent='Tambah Customer';}
function editCust(c){document.getElementById('custAction').value='edit';document.getElementById('custId').value=c.id;document.getElementById('custName').value=c.name;document.getElementById('custPhone').value=c.phone||'';document.getElementById('custEmail').value=c.email||'';document.getElementById('custAddr').value=c.address||'';document.getElementById('custModalTitle').textContent='Edit Customer';new bootstrap.Modal(document.getElementById('custModal')).show();}
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>