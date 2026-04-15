<?php
$pageTitle = 'Dasbor';
$db = getDB();
$user = getCurrentUser();
$userRole = $user['role'];
$userOutletId = $user['outlet_id'] ?? null;
$isAdmin = in_array($userRole, ['owner','admin','manager']);

// Handle order status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_order_status') {
    $orderId = (int)($_POST['order_id'] ?? 0);
    $newStatus = $_POST['new_status'] ?? '';
    
    $validStatuses = ['pending', 'processing', 'ready', 'completed', 'canceled'];
    if ($orderId > 0 && in_array($newStatus, $validStatuses)) {
        $db->prepare("UPDATE pos_orders SET status=? WHERE id=?")->execute([$newStatus, $orderId]);
        flash('Status pesanan berhasil diupdate ke ' . ucfirst($newStatus) . '!');
    }
    header('Location: ?p=dashboard'); 
    exit;
}

// Date filter
$filterPeriod = $_GET['period'] ?? 'monthly';
$filterOutlet = $_GET['outlet'] ?? '';
list($dateFrom, $dateTo) = getDateRange($filterPeriod);
if (!empty($_GET['from'])) $dateFrom = $_GET['from'];
if (!empty($_GET['to']))   $dateTo   = $_GET['to'];

// Kasir locked to own outlet
if (!$isAdmin && $userOutletId) {
    $filterOutlet = $userOutletId;
}

$params = [':from' => $dateFrom, ':to' => $dateTo];
$outletCond = '';
if ($filterOutlet) {
    $outletCond = ' AND t.outlet_id = :outlet';
    $params[':outlet'] = $filterOutlet;
}
$outletCondPO = str_replace('t.outlet_id', 'po.outlet_id', $outletCond);
$paramsPO = $params;

// ===== CASHFLOW Summary =====
$sumQ = $db->prepare("
    SELECT
        SUM(CASE WHEN type='income' THEN amount ELSE 0 END) AS total_income,
        SUM(CASE WHEN type='expense' THEN amount ELSE 0 END) AS total_expense,
        SUM(CASE WHEN type='income' THEN COALESCE(fee_amount,0) ELSE 0 END) AS income_fee
    FROM transactions t
    WHERE transaction_date BETWEEN :from AND :to $outletCond
");
$sumQ->execute($params);
$cf = $sumQ->fetch();
$cfIncome  = (float)($cf['total_income']  ?? 0);
$cfExpense = (float)($cf['total_expense'] ?? 0);
$cfFee     = (float)($cf['income_fee']    ?? 0);
$cfNet     = ($cfIncome - $cfFee) - $cfExpense;

// ===== POS Summary =====
$posQ = $db->prepare("
    SELECT COUNT(*) as order_count, COALESCE(SUM(total),0) as revenue, COALESCE(AVG(total),0) as avg_order
    FROM pos_orders po
    WHERE DATE(po.created_at) BETWEEN :from AND :to AND po.status='completed' $outletCondPO
");
$posQ->execute($paramsPO);
$pos = $posQ->fetch();

// ===== Today's POS Quick Stats =====
$today = date('Y-m-d');
$todayParams = [':today' => $today];
$todayOutlet = '';
if ($filterOutlet) { $todayOutlet = ' AND po.outlet_id = :outlet'; $todayParams[':outlet'] = $filterOutlet; }
$todayQ = $db->prepare("SELECT COUNT(*) as cnt, COALESCE(SUM(total),0) as rev FROM pos_orders po WHERE DATE(po.created_at)=:today AND po.status='completed' $todayOutlet");
$todayQ->execute($todayParams);
$todayStat = $todayQ->fetch();

// ===== Low Stock Alert =====
$lowStockCond = '';
$lowStockParams = [];
if ($filterOutlet) { $lowStockCond = 'AND ps.outlet_id = ?'; $lowStockParams[] = $filterOutlet; }
$lowStockQ = $db->prepare("
    SELECT p.name, ps.stock, ps.min_stock, o.name as outlet_name
    FROM product_stock ps
    JOIN products p ON ps.product_id = p.id AND p.is_active=1
    JOIN outlets o ON ps.outlet_id = o.id
    WHERE ps.stock <= ps.min_stock $lowStockCond
    ORDER BY ps.stock ASC LIMIT 10
");
$lowStockQ->execute($lowStockParams);
$lowStock = $lowStockQ->fetchAll();

// ===== POS Top Products =====
$topQ = $db->prepare("
    SELECT oi.product_name, SUM(oi.quantity) as qty, SUM(oi.subtotal) as rev
    FROM pos_order_items oi
    JOIN pos_orders po ON oi.order_id = po.id
    WHERE DATE(po.created_at) BETWEEN :from AND :to AND po.status='completed' $outletCondPO
    GROUP BY oi.product_name ORDER BY qty DESC LIMIT 5
");
$topQ->execute($paramsPO);
$topProducts = $topQ->fetchAll();

// ===== Monthly Trend =====
$monthlyParams = [':mfrom' => $dateFrom];
$monthlyOutletCond = '';
if ($filterOutlet) { $monthlyOutletCond = ' AND t.outlet_id = :moutlet'; $monthlyParams[':moutlet'] = $filterOutlet; }
$monthlyQ = $db->prepare("
    SELECT DATE_FORMAT(t.transaction_date, '%Y-%m') AS month,
        SUM(CASE WHEN type='income' THEN amount ELSE 0 END) AS income,
        SUM(CASE WHEN type='expense' THEN amount ELSE 0 END) AS expense
    FROM transactions t
    WHERE t.transaction_date >= DATE_SUB(:mfrom, INTERVAL 5 MONTH) $monthlyOutletCond
    GROUP BY month ORDER BY month
");
$monthlyQ->execute($monthlyParams);
$monthly = $monthlyQ->fetchAll();

// ===== POS by Payment Method =====
$pmQ = $db->prepare("
    SELECT pm.name, COUNT(*) as cnt, SUM(po.total) as total
    FROM pos_orders po
    LEFT JOIN payment_methods pm ON po.payment_method_id = pm.id
    WHERE DATE(po.created_at) BETWEEN :from AND :to AND po.status='completed' $outletCondPO
    GROUP BY pm.name ORDER BY total DESC
");
$pmQ->execute($paramsPO);
$pmBreakdown = $pmQ->fetchAll();

// ===== Recent POS Orders =====
$recentParams = [];
$recentCond = '';
if ($filterOutlet) { $recentCond = 'AND po.outlet_id = ?'; $recentParams[] = $filterOutlet; }
$recentQ = $db->prepare("
    SELECT po.*, o.name as outlet_name, pm.name as pm_name, u.full_name as staff_name
    FROM pos_orders po
    LEFT JOIN outlets o ON po.outlet_id = o.id
    LEFT JOIN payment_methods pm ON po.payment_method_id = pm.id
    LEFT JOIN users u ON po.staff_id = u.id
    WHERE 1=1 $recentCond
    ORDER BY po.created_at DESC LIMIT 8
");
$recentQ->execute($recentParams);
$recentOrders = $recentQ->fetchAll();

// ===== Pending Kiosk Orders =====
$pendingParams = [];
$pendingCond = '';
if ($filterOutlet) { $pendingCond = 'AND po.outlet_id = ?'; $pendingParams[] = $filterOutlet; }
$pendingQ = $db->prepare("
    SELECT po.*, o.name as outlet_name
    FROM pos_orders po LEFT JOIN outlets o ON po.outlet_id = o.id
    WHERE po.status IN ('pending','processing','ready') $pendingCond
    ORDER BY po.created_at ASC
");
$pendingQ->execute($pendingParams);
$pendingOrders = $pendingQ->fetchAll();

// ===== Revenue per Outlet =====
$outletRevQ = $db->prepare("
    SELECT o.name, COALESCE(SUM(po.total),0) as revenue, COUNT(po.id) as orders
    FROM outlets o
    LEFT JOIN pos_orders po ON o.id = po.outlet_id AND DATE(po.created_at) BETWEEN :from AND :to AND po.status='completed'
    WHERE o.is_active=1
    GROUP BY o.id ORDER BY revenue DESC
");
$outletRevQ->execute([':from'=>$dateFrom, ':to'=>$dateTo]);
$outletRev = $outletRevQ->fetchAll();

$outlets = getOutlets();

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>

<!-- Period Filter -->
<div class="d-flex flex-wrap gap-2 align-items-center mb-3 no-print">
    <form class="d-flex flex-wrap gap-2 align-items-center">
        <input type="hidden" name="p" value="dashboard">
        <div class="btn-group btn-group-sm">
            <a href="?p=dashboard&period=daily<?= $filterOutlet?'&outlet='.$filterOutlet:'' ?>" class="btn <?= $filterPeriod==='daily'?'btn-danger':'btn-outline-secondary' ?>">Harian</a>
            <a href="?p=dashboard&period=weekly<?= $filterOutlet?'&outlet='.$filterOutlet:'' ?>" class="btn <?= $filterPeriod==='weekly'?'btn-danger':'btn-outline-secondary' ?>">Mingguan</a>
            <a href="?p=dashboard&period=monthly<?= $filterOutlet?'&outlet='.$filterOutlet:'' ?>" class="btn <?= $filterPeriod==='monthly'?'btn-danger':'btn-outline-secondary' ?>">Bulanan</a>
        </div>
        <?php if ($isAdmin): ?>
        <select name="outlet" class="form-select form-select-sm" style="width:170px" onchange="this.form.submit()">
            <option value="">Semua Outlet</option>
            <?php foreach ($outlets as $o): ?>
            <option value="<?= $o['id'] ?>" <?= $filterOutlet == $o['id']?'selected':'' ?>><?= sanitize($o['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <?php endif; ?>
        <span class="text-muted small"><i class="bi bi-calendar3 me-1"></i><?= formatDate($dateFrom) ?> - <?= formatDate($dateTo) ?></span>
    </form>
</div>

<!-- TODAY Quick Stats Row -->
<div class="row g-2 mb-3">
    <div class="col-6 col-md-3">
        <div class="card shadow-sm border-start border-4 border-danger">
            <div class="card-body py-2 px-3">
                <div class="small text-muted">Penjualan Hari Ini</div>
                <div class="h5 fw-bold text-danger mb-0"><?= formatRupiah($todayStat['rev']) ?></div>
                <small class="text-muted"><?= (int)$todayStat['cnt'] ?> pesanan</small>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm border-start border-4 border-success">
            <div class="card-body py-2 px-3">
                <div class="small text-muted">Revenue Periode</div>
                <div class="h5 fw-bold text-success mb-0"><?= formatRupiah($pos['revenue']) ?></div>
                <small class="text-muted"><?= (int)$pos['order_count'] ?> order | avg <?= formatRupiah($pos['avg_order']) ?></small>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm border-start border-4 border-primary">
            <div class="card-body py-2 px-3">
                <div class="small text-muted">Cashflow Bersih</div>
                <div class="h5 fw-bold <?= $cfNet>=0?'text-primary':'text-danger' ?> mb-0"><?= formatRupiah($cfNet) ?></div>
                <small class="text-muted">In: <?= formatRupiah($cfIncome) ?> | Out: <?= formatRupiah($cfExpense) ?></small>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm border-start border-4 border-warning">
            <div class="card-body py-2 px-3">
                <div class="small text-muted">Antrian Pending</div>
                <div class="h5 fw-bold text-warning mb-0"><?= count($pendingOrders) ?></div>
                <small class="text-muted">pesanan belum selesai</small>
            </div>
        </div>
    </div>
</div>

<!-- Pending Orders Alert -->
<?php if (!empty($pendingOrders)): ?>
<div class="card shadow-sm border-warning mb-3">
    <div class="card-header bg-warning bg-opacity-10 d-flex justify-content-between">
        <h6 class="mb-0 text-warning"><i class="bi bi-bell-fill me-2"></i>Pesanan Menunggu (<?= count($pendingOrders) ?>)</h6>
    </div>
    <div class="table-responsive">
    <table class="table table-sm mb-0">
        <thead><tr><th>Order</th><th>Outlet</th><th>Tipe</th><th>Total</th><th>Status</th><th>Waktu</th><th>Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($pendingOrders as $po): ?>
        <tr>
            <td><code><?= sanitize($po['order_number']) ?></code></td>
            <td><?= sanitize($po['outlet_name'] ?? '') ?></td>
            <td><span class="badge bg-light text-dark"><?= $po['order_type'] ?></span></td>
            <td class="fw-semibold"><?= formatRupiah($po['total']) ?></td>
            <td>
                <?php
                $stColors = ['pending'=>'bg-warning text-dark','processing'=>'bg-info','ready'=>'bg-primary'];
                ?>
                <span class="badge <?= $stColors[$po['status']] ?? 'bg-secondary' ?>"><?= ucfirst($po['status']) ?></span>
            </td>
            <td><?= date('H:i', strtotime($po['created_at'])) ?></td>
            <td>
                <?php if ($po['status'] === 'pending'): ?>
                <form method="post" action="?p=dashboard" class="d-inline">
                    <input type="hidden" name="order_action" value="process">
                    <input type="hidden" name="order_id" value="<?= $po['id'] ?>">
                    <button class="btn btn-sm btn-outline-info"><i class="bi bi-play"></i> Proses</button>
                </form>
                <?php elseif ($po['status'] === 'processing'): ?>
                <form method="post" action="?p=dashboard" class="d-inline">
                    <input type="hidden" name="order_action" value="ready">
                    <input type="hidden" name="order_id" value="<?= $po['id'] ?>">
                    <button class="btn btn-sm btn-outline-primary"><i class="bi bi-check"></i> Siap</button>
                </form>
                <?php elseif ($po['status'] === 'ready'): ?>
                <form method="post" action="?p=dashboard" class="d-inline">
                    <input type="hidden" name="order_action" value="complete">
                    <input type="hidden" name="order_id" value="<?= $po['id'] ?>">
                    <button class="btn btn-sm btn-outline-success"><i class="bi bi-check-all"></i> Selesai</button>
                </form>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <!-- Trend Chart -->
    <div class="col-lg-8">
        <div class="card shadow-sm h-100">
            <div class="card-header"><h6 class="mb-0"><i class="bi bi-bar-chart-fill me-2 text-danger"></i>Trend Cashflow</h6></div>
            <div class="card-body" style="height:280px">
                <canvas id="trendChart"></canvas>
            </div>
        </div>
    </div>
    <!-- Top Products -->
    <div class="col-lg-4">
        <div class="card shadow-sm h-100">
            <div class="card-header"><h6 class="mb-0"><i class="bi bi-trophy-fill me-2 text-warning"></i>Top Produk</h6></div>
            <div class="list-group list-group-flush">
                <?php foreach ($topProducts as $i => $tp): ?>
                <div class="list-group-item d-flex justify-content-between">
                    <div>
                        <span class="badge bg-danger me-1"><?= $i+1 ?></span>
                        <span class="fw-semibold small"><?= sanitize($tp['product_name']) ?></span>
                    </div>
                    <div class="text-end">
                        <div class="fw-bold small"><?= $tp['qty'] ?>x</div>
                        <div class="text-muted" style="font-size:0.7rem"><?= formatRupiah($tp['rev']) ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php if (empty($topProducts)): ?>
                <div class="list-group-item text-muted text-center small">Belum ada data penjualan</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <!-- Revenue per Outlet -->
    <div class="col-md-4">
        <div class="card shadow-sm">
            <div class="card-header"><h6 class="mb-0"><i class="bi bi-shop me-2"></i>Revenue per Outlet</h6></div>
            <div class="list-group list-group-flush">
                <?php foreach ($outletRev as $or): ?>
                <div class="list-group-item d-flex justify-content-between">
                    <span><?= sanitize($or['name']) ?></span>
                    <div class="text-end">
                        <div class="fw-bold text-success"><?= formatRupiah($or['revenue']) ?></div>
                        <small class="text-muted"><?= $or['orders'] ?> order</small>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <!-- Payment Methods Pie -->
    <div class="col-md-4">
        <div class="card shadow-sm">
            <div class="card-header"><h6 class="mb-0"><i class="bi bi-credit-card me-2"></i>Metode Bayar</h6></div>
            <div class="card-body" style="height:220px">
                <canvas id="pmChart"></canvas>
            </div>
        </div>
    </div>
    <!-- Low Stock Alert -->
    <div class="col-md-4">
        <div class="card shadow-sm">
            <div class="card-header bg-warning bg-opacity-10"><h6 class="mb-0"><i class="bi bi-exclamation-triangle-fill text-warning me-2"></i>Stok Rendah</h6></div>
            <div class="list-group list-group-flush">
                <?php foreach ($lowStock as $ls): ?>
                <div class="list-group-item d-flex justify-content-between">
                    <div>
                        <span class="fw-semibold small"><?= sanitize($ls['name']) ?></span>
                        <small class="d-block text-muted"><?= sanitize($ls['outlet_name']) ?></small>
                    </div>
                    <span class="badge bg-danger"><?= $ls['stock'] ?>/<?= $ls['min_stock'] ?></span>
                </div>
                <?php endforeach; ?>
                <?php if (empty($lowStock)): ?>
                <div class="list-group-item text-muted text-center small">Semua stok aman</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Recent POS Orders -->
<div class="card shadow-sm">
    <div class="card-header d-flex justify-content-between">
        <h6 class="mb-0"><i class="bi bi-clock-history me-2"></i>Pesanan Terakhir</h6>
        <a href="?p=reports" class="btn btn-sm btn-outline-danger">Lihat Report <i class="bi bi-arrow-right"></i></a>
    </div>
    <div class="table-responsive">
    <table class="table table-sm table-hover mb-0">
        <thead class="table-light"><tr><th>Order#</th><th>Outlet</th><th>Kasir/Customer</th><th>Tipe</th><th class="text-end">Total</th><th>Bayar</th><th>Status</th><th>Waktu</th><th class="text-center">Aksi</th></tr></thead>
        <tbody>
        <?php foreach ($recentOrders as $ro): ?>
        <tr>
            <td><code class="small"><?= sanitize($ro['order_number']) ?></code></td>
            <td class="small"><?= sanitize($ro['outlet_name'] ?? '-') ?></td>
            <td class="small"><?= sanitize($ro['staff_name'] ?? '-') ?></td>
            <td><span class="badge bg-light text-dark"><?= $ro['order_type'] ?></span></td>
            <td class="text-end fw-semibold"><?= formatRupiah($ro['total']) ?></td>
            <td class="small">
                <?= sanitize($ro['pm_name'] ?? '-') ?>
                <?php if ($ro['payment_proof']): ?>
                <a href="<?= $ro['payment_proof'] ?>" target="_blank" class="badge bg-info text-decoration-none" title="Lihat Bukti"><i class="bi bi-image"></i></a>
                <?php endif; ?>
            </td>
            <td>
                <?php $sc = ['completed'=>'bg-success','pending'=>'bg-warning text-dark','processing'=>'bg-info','ready'=>'bg-primary','canceled'=>'bg-danger']; ?>
                <span class="badge <?= $sc[$ro['status']] ?? 'bg-secondary' ?>"><?= ucfirst($ro['status']) ?></span>
            </td>
            <td class="small"><?= date('d/m H:i', strtotime($ro['created_at'])) ?></td>
            <td class="text-center">
                <?php if ($ro['status'] !== 'completed' && $ro['status'] !== 'canceled'): ?>
                <div class="dropdown">
                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown"><i class="bi bi-gear"></i></button>
                    <ul class="dropdown-menu">
                        <?php if ($ro['status'] === 'pending'): ?>
                        <li><a class="dropdown-item" href="#" onclick="updateOrderStatus(<?= $ro['id'] ?>, 'processing')"><i class="bi bi-arrow-repeat text-info"></i> Proses</a></li>
                        <li><a class="dropdown-item text-danger" href="#" onclick="updateOrderStatus(<?= $ro['id'] ?>, 'canceled')"><i class="bi bi-x-circle"></i> Tolak</a></li>
                        <?php elseif ($ro['status'] === 'processing'): ?>
                        <li><a class="dropdown-item" href="#" onclick="updateOrderStatus(<?= $ro['id'] ?>, 'ready')"><i class="bi bi-box-seam text-primary"></i> Siap</a></li>
                        <?php elseif ($ro['status'] === 'ready'): ?>
                        <li><a class="dropdown-item" href="#" onclick="updateOrderStatus(<?= $ro['id'] ?>, 'completed')"><i class="bi bi-check-circle text-success"></i> Selesai</a></li>
                        <?php endif; ?>
                    </ul>
                </div>
                <?php else: ?>
                <span class="text-muted small">-</span>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($recentOrders)): ?>
        <tr><td colspan="9" class="text-center text-muted">Belum ada pesanan</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    if (typeof Chart === 'undefined') return;

    // Trend Chart
    new Chart(document.getElementById('trendChart'), {
        type: 'bar',
        data: {
            labels: <?= json_encode(array_column($monthly, 'month')) ?>,
            datasets: [
                { label: 'Pemasukan', data: <?= json_encode(array_column($monthly, 'income')) ?>, backgroundColor: 'rgba(16,185,129,0.7)', borderRadius: 4 },
                { label: 'Pengeluaran', data: <?= json_encode(array_column($monthly, 'expense')) ?>, backgroundColor: 'rgba(185,28,28,0.7)', borderRadius: 4 }
            ]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { position: 'top' } },
            scales: { y: { ticks: { callback: function(v) { return 'Rp ' + parseInt(v).toLocaleString('id-ID'); } } } }
        }
    });

    // PM Pie
    var pmLabels = <?= json_encode(array_column($pmBreakdown, 'name')) ?>;
    var pmData = <?= json_encode(array_map('floatval', array_column($pmBreakdown, 'total'))) ?>;
    if (pmLabels.length > 0) {
        new Chart(document.getElementById('pmChart'), {
            type: 'doughnut',
            data: {
                labels: pmLabels,
                datasets: [{ data: pmData, backgroundColor: ['#B91C1C','#EF4444','#F97316','#F59E0B','#10B981','#3B82F6','#8B5CF6'] }]
            },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } } } }
        });
    }
});
</script>
<script>
function updateOrderStatus(orderId, newStatus) {
    if (!confirm('Update status pesanan ini ke "' + newStatus + '"?')) return;
    
    const form = document.createElement('form');
    form.method = 'POST';
    form.style.display = 'none';
    
    const orderInput = document.createElement('input');
    orderInput.name = 'order_id';
    orderInput.value = orderId;
    form.appendChild(orderInput);
    
    const statusInput = document.createElement('input');
    statusInput.name = 'new_status';
    statusInput.value = newStatus;
    form.appendChild(statusInput);
    
    const actionInput = document.createElement('input');
    actionInput.name = 'action';
    actionInput.value = 'update_order_status';
    form.appendChild(actionInput);
    
    document.body.appendChild(form);
    form.submit();
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
