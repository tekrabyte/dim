<?php
$pageTitle = 'Settings';
$db = getDB();
requireAdmin();

// Handle save settings
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'save_settings') {
        $resendApiKey = trim($_POST['resend_api_key'] ?? '');
        $resendFromEmail = trim($_POST['resend_from_email'] ?? '');
        $resendFromName = trim($_POST['resend_from_name'] ?? '');
        $taxRate = (float)($_POST['tax_rate'] ?? 0);
        
        // Update or insert settings
        $db->prepare("INSERT INTO settings (skey, sval) VALUES ('resend_api_key', ?) ON DUPLICATE KEY UPDATE sval=?")
           ->execute([$resendApiKey, $resendApiKey]);
        
        $db->prepare("INSERT INTO settings (skey, sval) VALUES ('resend_from_email', ?) ON DUPLICATE KEY UPDATE sval=?")
           ->execute([$resendFromEmail, $resendFromEmail]);
           
        $db->prepare("INSERT INTO settings (skey, sval) VALUES ('resend_from_name', ?) ON DUPLICATE KEY UPDATE sval=?")
           ->execute([$resendFromName, $resendFromName]);
        
        $db->prepare("INSERT INTO settings (skey, sval) VALUES ('tax_rate', ?) ON DUPLICATE KEY UPDATE sval=?")
           ->execute([$taxRate, $taxRate]);
        
        flash('Settings berhasil disimpan!');
        header('Location: ?p=settings');
        exit;
    }
}

// Fetch current settings
$settings = [];
$stmt = $db->query("SELECT skey, sval FROM settings WHERE skey IN ('resend_api_key', 'resend_from_email', 'resend_from_name', 'tax_rate')");
foreach ($stmt->fetchAll() as $row) {
    $settings[$row['skey']] = $row['sval'];
}

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><i class="bi bi-gear me-2"></i>Settings</h4>
</div>

<div class="card shadow-sm">
    <div class="card-header">
        <h6 class="mb-0"><i class="bi bi-sliders me-2 text-danger"></i>Konfigurasi Aplikasi</h6>
    </div>
    <div class="card-body">
        <form method="post">
            <input type="hidden" name="action" value="save_settings">
            
            <h6 class="text-danger mb-3"><i class="bi bi-envelope me-2"></i>Email Integration (Resend)</h6>
            <div class="mb-3">
                <label class="form-label">Resend API Key</label>
                <input type="text" name="resend_api_key" class="form-control" placeholder="re_..." value="<?= sanitize($settings['resend_api_key'] ?? '') ?>">
                <small class="text-muted">Dapatkan API key gratis di <a href="https://resend.com" target="_blank">resend.com</a></small>
            </div>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">From Email</label>
                    <input type="email" name="resend_from_email" class="form-control" placeholder="noreply@yourdomain.com" value="<?= sanitize($settings['resend_from_email'] ?? '') ?>">
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">From Name</label>
                    <input type="text" name="resend_from_name" class="form-control" placeholder="Qyudimsum" value="<?= sanitize($settings['resend_from_name'] ?? 'Qyudimsum') ?>">
                </div>
            </div>
            
            <hr class="my-4">
            
            <h6 class="text-danger mb-3"><i class="bi bi-calculator me-2"></i>General Settings</h6>
            <div class="mb-3">
                <label class="form-label">Tax Rate (%)</label>
                <input type="number" name="tax_rate" class="form-control" step="0.01" min="0" max="100" placeholder="11" value="<?= $settings['tax_rate'] ?? 0 ?>">
                <small class="text-muted">PPN atau pajak lainnya yang diterapkan</small>
            </div>
            
            <div class="text-end">
                <button type="submit" class="btn btn-danger"><i class="bi bi-save me-2"></i>Simpan Settings</button>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm mt-3">
    <div class="card-header bg-info bg-opacity-10">
        <h6 class="mb-0"><i class="bi bi-info-circle text-info me-2"></i>Informasi</h6>
    </div>
    <div class="card-body">
        <p class="mb-2"><strong>Fungsi Email:</strong></p>
        <ul class="small">
            <li>Password reset untuk customer</li>
            <li>Notifikasi status pesanan (opsional)</li>
            <li>Email konfirmasi pembuatan akun otomatis</li>
        </ul>
        <p class="mb-0 small text-muted"><i class="bi bi-shield-check me-1"></i>API key akan disimpan dengan aman di database</p>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
