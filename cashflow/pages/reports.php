<?php
$pageTitle = 'Reports';
$db = getDB();

$filterPeriod = $_GET['period'] ?? 'monthly';
$filterOutlet = $_GET['outlet'] ?? '';
list($dateFrom, $dateTo) = getDateRange($filterPeriod);
if (!empty($_GET['from'])) $dateFrom = $_GET['from'];
if (!empty($_GET['to']))   $dateTo   = $_GET['to'];

$where = 'WHERE po.created_at BETWEEN ? AND ?';
$params = [$dateFrom . ' 00:00:00', $dateTo . ' 23:59:59'];
if ($filterOutlet) { $where .= ' AND po.outlet_id = ?'; $params[] = $filterOutlet; }

// Summary
$sum = $db->prepare("SELECT COUNT(*) as total_orders, COALESCE(SUM(total),0) as revenue, COALESCE(AVG(total),0) as avg_order FROM pos_orders po $where AND po.status='completed'");
$sum->execute($params);
$summary = $sum->fetch();

// Top products
$topQ = $db->prepare("SELECT oi.product_name, SUM(oi.quantity) as qty, SUM(oi.subtotal) as revenue FROM pos_order_items oi JOIN pos_orders po ON oi.order_id = po.id $where AND po.status='completed' GROUP BY oi.product_name ORDER BY qty DESC LIMIT 10");
$topQ->execute($params);
$topProducts = $topQ->fetchAll();

// Daily sales
$dailyQ = $db->prepare("SELECT DATE(po.created_at) as sale_date, COUNT(*) as orders, SUM(total) as revenue FROM pos_orders po $where AND po.status='completed' GROUP BY DATE(po.created_at) ORDER BY sale_date");
$dailyQ->execute($params);
$dailySales = $dailyQ->fetchAll();

// Payment method breakdown
$pmQ = $db->prepare("SELECT pm.name, COUNT(*) as cnt, SUM(po.total) as total FROM pos_orders po LEFT JOIN payment_methods pm ON po.payment_method_id = pm.id $where AND po.status='completed' GROUP BY pm.name ORDER BY total DESC");
$pmQ->execute($params);
$pmBreakdown = $pmQ->fetchAll();

// Per outlet
$outletQ = $db->prepare("SELECT o.name, COUNT(*) as orders, SUM(po.total) as revenue FROM pos_orders po LEFT JOIN outlets o ON po.outlet_id = o.id $where AND po.status='completed' GROUP BY o.name ORDER BY revenue DESC");
$outletQ->execute($params);
$outletSales = $outletQ->fetchAll();

$outlets = getOutlets();

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0"><i class="bi bi-file-earmark-text me-2"></i>Reports</h4>
    <button class="btn btn-success btn-sm" onclick="copyToWA()"><i class="bi bi-whatsapp me-1"></i>Copy ke WhatsApp</button>
</div>

<form class="row g-2 mb-3 no-print">
    <input type="hidden" name="p" value="reports">
    <div class="col-auto"><select name="period" class="form-select form-select-sm" onchange="this.form.submit()">
        <option value="daily" <?= $filterPeriod==='daily'?'selected':'' ?>>Hari Ini</option>
        <option value="weekly" <?= $filterPeriod==='weekly'?'selected':'' ?>>Minggu Ini</option>
        <option value="monthly" <?= $filterPeriod==='monthly'?'selected':'' ?>>Bulan Ini</option>
    </select></div>
    <div class="col-auto"><input type="date" name="from" class="form-control form-control-sm" value="<?= $dateFrom ?>"></div>
    <div class="col-auto"><input type="date" name="to" class="form-control form-control-sm" value="<?= $dateTo ?>"></div>
    <div class="col-auto"><select name="outlet" class="form-select form-select-sm">
        <option value="">Semua Outlet</option>
        <?php foreach ($outlets as $o): ?><option value="<?= $o['id'] ?>" <?= $filterOutlet==$o['id']?'selected':'' ?>><?= sanitize($o['name']) ?></option><?php endforeach; ?>
    </select></div>
    <div class="col-auto"><button class="btn btn-sm btn-danger">Filter</button></div>
</form>

<div id="reportContent">
<!-- Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-sm-4"><div class="card shadow-sm"><div class="card-body text-center">
        <div class="small text-muted">Total Pesanan</div>
        <div class="h4 fw-bold"><?= (int)$summary['total_orders'] ?></div>
    </div></div></div>
    <div class="col-sm-4"><div class="card shadow-sm"><div class="card-body text-center">
        <div class="small text-muted">Total Revenue</div>
        <div class="h4 fw-bold text-success"><?= formatRupiah($summary['revenue']) ?></div>
    </div></div></div>
    <div class="col-sm-4"><div class="card shadow-sm"><div class="card-body text-center">
        <div class="small text-muted">Rata-rata Order</div>
        <div class="h4 fw-bold"><?= formatRupiah($summary['avg_order']) ?></div>
    </div></div></div>
</div>

<div class="row g-4">
<!-- Top Products -->
<div class="col-md-6">
    <div class="card shadow-sm"><div class="card-header"><h6 class="mb-0">Top 10 Produk</h6></div>
    <div class="table-responsive"><table class="table table-sm mb-0">
    <thead><tr><th>Produk</th><th class="text-center">Qty</th><th class="text-end">Revenue</th></tr></thead>
    <tbody>
    <?php foreach ($topProducts as $i => $tp): ?>
    <tr><td><?= ($i+1) ?>. <?= sanitize($tp['product_name']) ?></td><td class="text-center"><?= $tp['qty'] ?></td><td class="text-end"><?= formatRupiah($tp['revenue']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (empty($topProducts)): ?><tr><td colspan="3" class="text-center text-muted">Belum ada data</td></tr><?php endif; ?>
    </tbody></table></div></div>
</div>
<!-- Per Outlet -->
<div class="col-md-6">
    <div class="card shadow-sm"><div class="card-header"><h6 class="mb-0">Revenue per Outlet</h6></div>
    <div class="table-responsive"><table class="table table-sm mb-0">
    <thead><tr><th>Outlet</th><th class="text-center">Orders</th><th class="text-end">Revenue</th></tr></thead>
    <tbody>
    <?php foreach ($outletSales as $os): ?>
    <tr><td><?= sanitize($os['name'] ?? 'Unknown') ?></td><td class="text-center"><?= $os['orders'] ?></td><td class="text-end"><?= formatRupiah($os['revenue']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (empty($outletSales)): ?><tr><td colspan="3" class="text-center text-muted">Belum ada data</td></tr><?php endif; ?>
    </tbody></table></div></div>
</div>
<!-- Payment Methods -->
<div class="col-md-6">
    <div class="card shadow-sm"><div class="card-header"><h6 class="mb-0">Metode Pembayaran</h6></div>
    <div class="table-responsive"><table class="table table-sm mb-0">
    <thead><tr><th>Metode</th><th class="text-center">Jumlah</th><th class="text-end">Total</th></tr></thead>
    <tbody>
    <?php foreach ($pmBreakdown as $pm): ?>
    <tr><td><?= sanitize($pm['name'] ?? 'Lainnya') ?></td><td class="text-center"><?= $pm['cnt'] ?></td><td class="text-end"><?= formatRupiah($pm['total']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (empty($pmBreakdown)): ?><tr><td colspan="3" class="text-center text-muted">Belum ada data</td></tr><?php endif; ?>
    </tbody></table></div></div>
</div>
<!-- Daily Sales -->
<div class="col-md-6">
    <div class="card shadow-sm"><div class="card-header"><h6 class="mb-0">Penjualan Harian</h6></div>
    <div class="table-responsive"><table class="table table-sm mb-0">
    <thead><tr><th>Tanggal</th><th class="text-center">Orders</th><th class="text-end">Revenue</th></tr></thead>
    <tbody>
    <?php foreach ($dailySales as $ds): ?>
    <tr><td><?= formatDate($ds['sale_date']) ?></td><td class="text-center"><?= $ds['orders'] ?></td><td class="text-end"><?= formatRupiah($ds['revenue']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (empty($dailySales)): ?><tr><td colspan="3" class="text-center text-muted">Belum ada data</td></tr><?php endif; ?>
    </tbody></table></div></div>
</div>
</div>
</div>

<script>
function copyToWA() {
    let text = '*LAPORAN PENJUALAN*\n';
    text += '📅 Periode: <?= $dateFrom ?> s/d <?= $dateTo ?>\n\n';
    text += '📊 *RINGKASAN*\n';
    text += 'Total Pesanan: <?= (int)$summary['total_orders'] ?>\n';
    text += 'Total Revenue: <?= formatRupiah($summary['revenue']) ?>\n';
    text += 'Rata-rata: <?= formatRupiah($summary['avg_order']) ?>\n\n';
    text += '🏆 *TOP PRODUK*\n';
    <?php foreach ($topProducts as $i => $tp): ?>
    text += '<?= ($i+1) ?>. <?= addslashes($tp['product_name']) ?> (<?= $tp['qty'] ?>x) - <?= formatRupiah($tp['revenue']) ?>\n';
    <?php endforeach; ?>
    text += '\n🏪 *PER OUTLET*\n';
    <?php foreach ($outletSales as $os): ?>
    text += '• <?= addslashes($os['name'] ?? 'Unknown') ?>: <?= $os['orders'] ?> order - <?= formatRupiah($os['revenue']) ?>\n';
    <?php endforeach; ?>
    
    navigator.clipboard.writeText(text).then(() => {
        alert('Laporan berhasil di-copy! Paste di WhatsApp.');
    }).catch(() => {
        // Fallback
        const ta = document.createElement('textarea');
        ta.value = text; document.body.appendChild(ta); ta.select();
        document.execCommand('copy'); document.body.removeChild(ta);
        alert('Laporan berhasil di-copy! Paste di WhatsApp.');
    });
}
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>