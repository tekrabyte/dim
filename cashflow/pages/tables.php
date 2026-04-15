<?php
$pageTitle = 'Table Management';
$db = getDB();
require_once __DIR__ . '/../lib/qrcode_helper.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $qrToken = generateTableQRToken();
        $db->prepare("INSERT INTO `tables` (table_number, capacity, area, outlet_id, qr_token) VALUES (?,?,?,?,?)")
           ->execute([trim($_POST['table_number']), (int)$_POST['capacity'], trim($_POST['area']), (int)$_POST['outlet_id'], $qrToken]);
        $tableId = $db->lastInsertId();
        
        // Generate QR Code
        $tableNum = trim($_POST['table_number']);
        $qrData = (isset($_SERVER['HTTPS']) ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost:3000') . '/?p=dinein&table=' . $qrToken;
        $qrFilename = 'table_' . $tableId . '_' . time() . '.png';
        generateAndSaveQRCode($qrData, $qrFilename);
        
        flash('Meja ditambahkan & QR Code dibuat!');
    } elseif ($action === 'edit') {
        $tableId = (int)$_POST['id'];
        $existing = $db->prepare("SELECT qr_token FROM `tables` WHERE id=?");
        $existing->execute([$tableId]);
        $old = $existing->fetch();
        
        $qrToken = $old['qr_token'] ?? generateTableQRToken();
        $db->prepare("UPDATE `tables` SET table_number=?, capacity=?, area=?, outlet_id=?, status=?, qr_token=? WHERE id=?")
           ->execute([trim($_POST['table_number']), (int)$_POST['capacity'], trim($_POST['area']), (int)$_POST['outlet_id'], $_POST['status'], $qrToken, $tableId]);
        
        // Regenerate QR if needed
        if (!$old['qr_token']) {
            $qrData = (isset($_SERVER['HTTPS']) ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost:3000') . '/?p=dinein&table=' . $qrToken;
            $qrFilename = 'table_' . $tableId . '_' . time() . '.png';
            generateAndSaveQRCode($qrData, $qrFilename);
        }
        
        flash('Meja diupdate!');
    } elseif ($action === 'delete') {
        $db->prepare("DELETE FROM `tables` WHERE id=?")->execute([(int)$_POST['id']]);
        flash('Meja dihapus!');
    } elseif ($action === 'status') {
        $db->prepare("UPDATE `tables` SET status=? WHERE id=?")->execute([$_POST['status'], (int)$_POST['id']]);
        flash('Status meja diupdate!');
    }
    header('Location: ?p=tables'); exit;
}

$tables = $db->query("SELECT t.*, o.name as outlet_name FROM `tables` t LEFT JOIN outlets o ON t.outlet_id = o.id WHERE t.is_active=1 ORDER BY o.name, t.table_number")->fetchAll();
$outlets = getOutlets();

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><i class="bi bi-layout-wtf me-2"></i>Table Management</h4>
    <button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#tableModal" onclick="resetTableForm()"><i class="bi bi-plus-lg me-1"></i>Tambah Meja</button>
</div>

<?php
$grouped = [];
foreach ($tables as $t) { $grouped[$t['outlet_name'] ?? 'Unknown'][] = $t; }
?>

<?php foreach ($grouped as $outletName => $tbs): ?>
<h6 class="text-muted mt-3"><?= sanitize($outletName) ?></h6>
<div class="row g-3 mb-3">
<?php foreach ($tbs as $t): ?>
<div class="col-6 col-md-3 col-lg-2 mb-3">
    <div class="card shadow-sm text-center h-100 <?= $t['status']==='occupied' ? 'border-danger' : ($t['status']==='reserved' ? 'border-warning' : 'border-success') ?>">
    <div class="card-body p-2">
        <h6 class="mb-1"><?= sanitize($t['table_number']) ?></h6>
        <small class="text-muted d-block" style="font-size:0.7rem;"><?= $t['capacity'] ?> kursi | <?= sanitize($t['area']) ?></small>
        <span class="badge mt-1 <?= $t['status']==='available' ? 'bg-success' : ($t['status']==='occupied' ? 'bg-danger' : 'bg-warning') ?>" style="font-size:0.65rem;">
            <?= ucfirst($t['status']) ?>
        </span>
        <?php if($t['qr_token']): ?>
        <div class="mt-2">
            <button class="btn btn-sm btn-outline-info" style="font-size:0.7rem;padding:0.25rem 0.5rem;" onclick="showQR('<?= $t['qr_token'] ?>', '<?= sanitize($t['table_number']) ?>')" title="Lihat QR"><i class="bi bi-qr-code"></i> QR</button>
        </div>
        <?php endif; ?>
        <div class="mt-2 btn-group btn-group-sm" role="group" style="font-size:0.65rem;">
            <form method="post" class="d-inline"><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= $t['id'] ?>"><input type="hidden" name="status" value="available"><button class="btn btn-outline-success btn-sm" style="padding:0.2rem 0.4rem;" title="Available"><i class="bi bi-check"></i></button></form>
            <form method="post" class="d-inline"><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= $t['id'] ?>"><input type="hidden" name="status" value="occupied"><button class="btn btn-outline-danger btn-sm" style="padding:0.2rem 0.4rem;" title="Occupied"><i class="bi bi-person-fill"></i></button></form>
            <form method="post" class="d-inline"><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= $t['id'] ?>"><input type="hidden" name="status" value="reserved"><button class="btn btn-outline-warning btn-sm" style="padding:0.2rem 0.4rem;" title="Reserved"><i class="bi bi-clock"></i></button></form>
        </div>
        <button class="btn btn-sm btn-link p-0 mt-1" style="font-size:0.7rem;" onclick='editTable(<?= json_encode($t) ?>)'><i class="bi bi-pencil"></i> Edit</button>
    </div>
    </div>
</div>
<?php endforeach; ?>
</div>
<?php endforeach; ?>

<!-- Table Modal -->
<div class="modal fade" id="tableModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
<form method="post">
<div class="modal-header"><h5 class="modal-title" id="tableModalTitle">Tambah Meja</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
<div class="modal-body">
    <input type="hidden" name="action" id="tblAction" value="add">
    <input type="hidden" name="id" id="tblId">
    <div class="mb-3"><label class="form-label">Nomor Meja</label><input type="text" name="table_number" id="tblNum" class="form-control" required></div>
    <div class="row g-2">
        <div class="col-6"><label class="form-label">Kapasitas</label><input type="number" name="capacity" id="tblCap" class="form-control" value="4" min="1"></div>
        <div class="col-6"><label class="form-label">Area</label><select name="area" id="tblArea" class="form-select"><option>Indoor</option><option>Outdoor</option><option>VIP</option></select></div>
    </div>
    <div class="mb-3 mt-2"><label class="form-label">Outlet</label><select name="outlet_id" id="tblOutlet" class="form-select" required>
        <?php foreach ($outlets as $o): ?><option value="<?= $o['id'] ?>"><?= sanitize($o['name']) ?></option><?php endforeach; ?>
    </select></div>
    <div class="mb-3" id="tblStatusGroup" style="display:none"><label class="form-label">Status</label><select name="status" id="tblStatus" class="form-select"><option value="available">Available</option><option value="occupied">Occupied</option><option value="reserved">Reserved</option></select></div>
</div>
<div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-danger">Simpan</button></div>
</form>
</div></div></div>
<script>
function resetTableForm(){document.getElementById('tblAction').value='add';document.getElementById('tblId').value='';document.getElementById('tblNum').value='';document.getElementById('tblCap').value='4';document.getElementById('tblArea').value='Indoor';document.getElementById('tblStatusGroup').style.display='none';document.getElementById('tableModalTitle').textContent='Tambah Meja';}
function editTable(t){document.getElementById('tblAction').value='edit';document.getElementById('tblId').value=t.id;document.getElementById('tblNum').value=t.table_number;document.getElementById('tblCap').value=t.capacity;document.getElementById('tblArea').value=t.area;document.getElementById('tblOutlet').value=t.outlet_id;document.getElementById('tblStatus').value=t.status;document.getElementById('tblStatusGroup').style.display='block';document.getElementById('tableModalTitle').textContent='Edit Meja';new bootstrap.Modal(document.getElementById('tableModal')).show();}
</script>
<!-- QR Modal -->
<div class="modal fade" id="qrModal" tabindex="-1">
<div class="modal-dialog modal-dialog-centered">
<div class="modal-content">
<div class="modal-header">
    <h5 class="modal-title">QR Code - <span id="qrTableName"></span></h5>
    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
</div>
<div class="modal-body text-center">
    <div id="qrCodeDisplay"></div>
    <p class="mt-3 text-muted small">Scan QR ini untuk Dine-in di meja ini</p>
    <a id="qrDownloadLink" href="#" download class="btn btn-sm btn-danger"><i class="bi bi-download me-1"></i>Download QR</a>
</div>
</div>
</div>
</div>

<script src="https://cdn.jsdelivr.net/npm/qrcode@1.5.3/build/qrcode.min.js"></script>
<script>
function showQR(token, tableName) {
    const url = window.location.origin + '/?p=dinein&table=' + token;
    document.getElementById('qrTableName').textContent = tableName;
    document.getElementById('qrCodeDisplay').innerHTML = '';
    
    QRCode.toCanvas(url, { width: 300, margin: 2 }, function (error, canvas) {
        if (error) {
            document.getElementById('qrCodeDisplay').innerHTML = '<p class="text-danger">Error generating QR</p>';
            return;
        }
        document.getElementById('qrCodeDisplay').appendChild(canvas);
        
        // Set download link
        const dataUrl = canvas.toDataURL('image/png');
        document.getElementById('qrDownloadLink').href = dataUrl;
        document.getElementById('qrDownloadLink').download = 'QR_' + tableName + '.png';
    });
    
    new bootstrap.Modal(document.getElementById('qrModal')).show();
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>