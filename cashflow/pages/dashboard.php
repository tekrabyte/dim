<?php
$pageTitle = 'Dasbor';
$db = getDB();

$filter = $_GET['filter'] ?? 'monthly';
[$dateFrom, $dateTo] = getDateRange($filter);
$outletId = (int)($_GET['outlet'] ?? 0);

// Build outlet condition
$outletCond = $outletId ? " AND t.outlet_id = :outlet_id " : "";
$params = [':from' => $dateFrom, ':to' => $dateTo];
if ($outletId) $params[':outlet_id'] = $outletId;

// Summary totals (with fee breakdown for accuracy)
$summaryQ = $db->prepare("
    SELECT
        SUM(CASE WHEN type='income'  THEN amount ELSE 0 END) AS total_income,
        SUM(CASE WHEN type='expense' THEN amount ELSE 0 END) AS total_expense,
        SUM(CASE WHEN type='income'  THEN COALESCE(fee_amount,0) ELSE 0 END) AS income_fee,
        SUM(CASE WHEN type='expense' THEN COALESCE(fee_amount,0) ELSE 0 END) AS expense_fee
    FROM transactions t
    WHERE transaction_date BETWEEN :from AND :to
    $outletCond
");
$summaryQ->execute($params);
$summary = $summaryQ->fetch();
$totalIncome  = (float)($summary['total_income']  ?? 0);
$totalExpense = (float)($summary['total_expense'] ?? 0);
$incomeFee    = (float)($summary['income_fee']    ?? 0);
$expenseFee   = (float)($summary['expense_fee']   ?? 0);
$totalFee     = $incomeFee + $expenseFee;
$incomeNet    = $totalIncome - $incomeFee;
$netBalance   = $incomeNet - $totalExpense;

// Last 6 months chart data
$monthlyQ = $db->query("
    SELECT DATE_FORMAT(transaction_date,'%Y-%m') AS month,
           SUM(CASE WHEN type='income'  THEN amount ELSE 0 END) AS income,
           SUM(CASE WHEN type='expense' THEN amount ELSE 0 END) AS expense
    FROM transactions
    WHERE transaction_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY month ORDER BY month
");
$monthly = $monthlyQ->fetchAll();

// Payment method breakdown
$pmQ = $db->prepare("
    SELECT pm.name, SUM(t.amount) AS total
    FROM transactions t
    LEFT JOIN payment_methods pm ON pm.id = t.payment_method_id
    WHERE t.transaction_date BETWEEN :from AND :to AND t.type='income'
    $outletCond
    GROUP BY pm.name ORDER BY total DESC LIMIT 7
");
$pmQ->execute($params);
$pmBreakdown = $pmQ->fetchAll();

// Outlet breakdown
$obQ = $db->prepare("
    SELECT o.name, SUM(t.amount) AS total
    FROM transactions t
    LEFT JOIN outlets o ON o.id = t.outlet_id
    WHERE t.transaction_date BETWEEN :from AND :to AND t.type='income'
    GROUP BY o.name ORDER BY total DESC
");
$obQ->execute([':from' => $dateFrom, ':to' => $dateTo]);
$outletBreakdown = $obQ->fetchAll();

// Recent 8 transactions
$recentQ = $db->prepare("
    SELECT t.*, c.name AS category_name, pm.name AS payment_name, o.name AS outlet_name
    FROM transactions t
    LEFT JOIN categories c ON c.id = t.category_id
    LEFT JOIN payment_methods pm ON pm.id = t.payment_method_id
    LEFT JOIN outlets o ON o.id = t.outlet_id
    WHERE t.transaction_date BETWEEN :from AND :to $outletCond
    ORDER BY t.transaction_date DESC, t.transaction_time DESC LIMIT 8
");
$recentQ->execute($params);
$recentTx = $recentQ->fetchAll();

$outlets = getOutlets();
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>

<!-- Filter Bar -->
<div class="filter-bar d-flex flex-wrap gap-3 align-items-center mb-4 no-print">
    <form method="GET" action="?" class="d-flex flex-wrap gap-2 w-100 align-items-center">
        <input type="hidden" name="p" value="dashboard">
        <div class="d-flex gap-1" data-testid="filter-period">
            <?php foreach (['daily'=>'Harian','weekly'=>'Mingguan','monthly'=>'Bulanan'] as $k=>$v): ?>
            <button type="submit" name="filter" value="<?= $k ?>"
                class="btn btn-sm <?= $filter===$k ? 'btn-danger' : 'btn-outline-secondary' ?>"
                data-testid="filter-<?= $k ?>">
                <?= $v ?>
            </button>
            <?php endforeach; ?>
        </div>
        <select name="outlet" class="form-select form-select-sm" style="max-width:180px" onchange="this.form.submit()" data-testid="filter-outlet">
            <option value="0">Semua Outlet</option>
            <?php foreach ($outlets as $o): ?>
            <option value="<?= $o['id'] ?>" <?= $outletId==(int)$o['id']?'selected':'' ?>><?= sanitize($o['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <span class="text-muted small ms-auto">
            <i class="bi bi-calendar3 me-1"></i>
            <?= formatDate($dateFrom) ?> - <?= formatDate($dateTo) ?>
        </span>
    </form>
</div>

<!-- Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-4">
        <div class="card summary-card shadow-sm">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="summary-icon" style="background:#D1FAE5;color:#059669;">
                    <i class="bi bi-arrow-down-circle-fill"></i>
                </div>
                <div>
                    <div class="summary-label">Total Pemasukan</div>
                    <div class="summary-value text-success" data-testid="total-income"><?= formatRupiah($totalIncome) ?></div>
                    <?php if ($incomeFee > 0): ?>
                    <div class="summary-sub" style="color:#92400E;">Fee: -<?= formatRupiah($incomeFee) ?></div>
                    <div class="summary-sub" style="color:#059669;font-weight:600;">Bersih: <?= formatRupiah($incomeNet) ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-4">
        <div class="card summary-card shadow-sm">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="summary-icon" style="background:#FEE2E2;color:#DC2626;">
                    <i class="bi bi-arrow-up-circle-fill"></i>
                </div>
                <div>
                    <div class="summary-label">Total Pengeluaran</div>
                    <div class="summary-value text-danger" data-testid="total-expense"><?= formatRupiah($totalExpense) ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-12 col-xl-4">
        <div class="card summary-card shadow-sm">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="summary-icon" style="background:<?= $netBalance>=0?'#DBEAFE':'#FEE2E2' ?>;color:<?= $netBalance>=0?'#1D4ED8':'#DC2626' ?>;">
                    <i class="bi bi-wallet2"></i>
                </div>
                <div>
                    <div class="summary-label">Saldo Bersih</div>
                    <div class="summary-value <?= $netBalance>=0?'text-primary':'text-danger' ?>" data-testid="net-balance"><?= formatRupiah($netBalance) ?></div>
                    <div class="summary-sub">
                        <?= $netBalance >= 0 ? '<i class="bi bi-check-circle text-success"></i> Surplus' : '<i class="bi bi-exclamation-circle text-danger"></i> Defisit' ?>
                        <?php if ($totalFee > 0): ?>
                        <span style="color:#92400E;margin-left:0.5rem;">Total Fee: <?= formatRupiah($totalFee) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Charts Row -->
<div class="row g-3 mb-4">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-bar-chart-fill me-2 text-danger"></i>Trend 6 Bulan Terakhir</span>
            </div>
            <div class="card-body">
                <div class="chart-container">
                    <canvas id="trendChart"></canvas>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card">
            <div class="card-header">
                <i class="bi bi-pie-chart-fill me-2 text-danger"></i>Pemasukan per Metode Bayar
            </div>
            <div class="card-body">
                <div class="chart-container">
                    <canvas id="pmChart"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Outlet & Recent Transactions -->
<div class="row g-3">
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header"><i class="bi bi-shop me-2 text-danger"></i>Pemasukan per Outlet</div>
            <div class="card-body p-0">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Outlet</th><th class="text-end">Total</th></tr></thead>
                    <tbody>
                    <?php if (empty($outletBreakdown)): ?>
                    <tr><td colspan="2" class="text-center text-muted py-3">Tidak ada data</td></tr>
                    <?php else: ?>
                    <?php foreach ($outletBreakdown as $ob): ?>
                    <tr>
                        <td><?= sanitize($ob['name'] ?? 'Tanpa Outlet') ?></td>
                        <td class="text-end fw-semibold text-success"><?= formatRupiah($ob['total']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-clock-history me-2 text-danger"></i>Transaksi Terbaru</span>
                <a href="?p=transactions" class="btn btn-sm btn-outline-danger" data-testid="btn-see-all">Lihat Semua</a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Tanggal</th><th>Keterangan</th><th>Metode</th><th class="text-end">Jumlah</th></tr></thead>
                    <tbody>
                    <?php if (empty($recentTx)): ?>
                    <tr><td colspan="4" class="text-center text-muted py-3">Tidak ada transaksi</td></tr>
                    <?php else: ?>
                    <?php foreach ($recentTx as $tx): ?>
                    <tr>
                        <td class="text-muted small"><?= formatDate($tx['transaction_date']) ?></td>
                        <td>
                            <div class="fw-medium" style="max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= sanitize($tx['title']) ?></div>
                            <?php if ($tx['category_name']): ?>
                            <small class="badge bg-light text-secondary"><?= sanitize($tx['category_name']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td><small class="text-muted"><?= sanitize($tx['payment_name'] ?? '-') ?></small></td>
                        <td class="text-end fw-semibold <?= $tx['type']==='income'?'text-success':'text-danger' ?>">
                            <?= $tx['type']==='income'?'+':'-' ?><?= formatRupiah($tx['amount']) ?>
                            <?php if (!empty($tx['fee_amount']) && $tx['fee_amount'] > 0): ?>
                            <div style="font-size:0.68rem;color:#92400E;font-weight:400;">fee: <?= formatRupiah($tx['fee_amount']) ?></div>
                            <div class="net-amount-display">Bersih: <?= $tx['type']==='income'?'+':'-' ?><?= formatRupiah($tx['amount'] - $tx['fee_amount']) ?></div>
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
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Trend Chart
    const trendLabels = <?= json_encode(array_column($monthly, 'month'), JSON_UNESCAPED_UNICODE) ?>;
    const trendIncome  = <?= json_encode(array_column($monthly, 'income')) ?>;
    const trendExpense = <?= json_encode(array_column($monthly, 'expense')) ?>;

    if (typeof Chart !== 'undefined') {
        new Chart(document.getElementById('trendChart'), {
            type: 'bar',
            data: {
                labels: trendLabels,
                datasets: [
                    { label: 'Pemasukan', data: trendIncome,  backgroundColor: 'rgba(16,185,129,0.7)', borderRadius: 4 },
                    { label: 'Pengeluaran', data: trendExpense, backgroundColor: 'rgba(185,28,28,0.7)',  borderRadius: 4 }
                ]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { position: 'top' } },
                scales: {
                    y: { ticks: { callback: function(v) { return 'Rp ' + parseInt(v).toLocaleString('id-ID'); } } }
                }
            }
        });

        // PM Pie Chart
        const pmLabels = <?= json_encode(array_column($pmBreakdown, 'name'), JSON_UNESCAPED_UNICODE) ?>;
        const pmData   = <?= json_encode(array_map('floatval', array_column($pmBreakdown, 'total'))) ?>;

        new Chart(document.getElementById('pmChart'), {
            type: 'doughnut',
            data: {
                labels: pmLabels,
                datasets: [{ data: pmData, backgroundColor: ['#B91C1C','#EF4444','#F97316','#F59E0B','#10B981','#3B82F6','#8B5CF6'] }]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } } }
            }
        });
    } else {
        console.error('Chart.js not loaded');
    }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
