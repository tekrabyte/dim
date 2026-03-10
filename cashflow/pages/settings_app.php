<?php
$pageTitle = 'Settings';
$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($_POST as $key => $val) {
        if ($key === 'action') continue;
        $db->prepare("INSERT INTO settings (skey, sval) VALUES (?,?) ON DUPLICATE KEY UPDATE sval=?")
           ->execute([$key, trim($val), trim($val)]);
    }
    flash('Settings berhasil disimpan!');
    header('Location: ?p=settings_app'); exit;
}

$settingsRaw = $db->query("SELECT skey, sval FROM settings")->fetchAll();
$settings = [];
foreach ($settingsRaw as $s) { $settings[$s['skey']] = $s['sval']; }

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>
<h4 class="mb-3"><i class="bi bi-gear me-2"></i>Settings</h4>

<form method="post">
<input type="hidden" name="action" value="save">
<div class="row g-4">
    <div class="col-md-6">
        <div class="card shadow-sm">
        <div class="card-header"><h6 class="mb-0">Informasi Bisnis</h6></div>
        <div class="card-body">
            <div class="mb-3"><label class="form-label">Nama Bisnis</label><input type="text" name="app_name" class="form-control" value="<?= sanitize($settings['app_name'] ?? 'Cashflow Qyudimsum') ?>"></div>
            <div class="mb-3"><label class="form-label">Mata Uang</label><input type="text" name="currency" class="form-control" value="<?= sanitize($settings['currency'] ?? 'IDR') ?>"></div>
        </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card shadow-sm">
        <div class="card-header"><h6 class="mb-0">Pengaturan POS</h6></div>
        <div class="card-body">
            <div class="mb-3"><label class="form-label">Pajak (%)</label><input type="number" name="tax_rate" class="form-control" step="0.01" value="<?= sanitize($settings['tax_rate'] ?? '0') ?>"></div>
            <div class="mb-3"><label class="form-label">Footer Struk</label><textarea name="receipt_footer" class="form-control" rows="3"><?= sanitize($settings['receipt_footer'] ?? '') ?></textarea></div>
        </div>
        </div>
    </div>
</div>
<div class="mt-3"><button type="submit" class="btn btn-danger"><i class="bi bi-check-lg me-1"></i>Simpan Settings</button></div>
</form>
<?php include __DIR__ . '/../includes/footer.php'; ?>