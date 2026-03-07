<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireLogin();

$format    = $_GET['format'] ?? 'csv';
$filter    = $_GET['filter'] ?? 'monthly';
$customFrom = trim($_GET['date_from'] ?? '');
$customTo   = trim($_GET['date_to']   ?? '');

if ($filter === 'custom' && $customFrom && $customTo) {
    $dateFrom = $customFrom;
    $dateTo   = $customTo;
} elseif ($customFrom && $customTo) {
    // direct date_from/date_to override regardless of filter
    $dateFrom = $customFrom;
    $dateTo   = $customTo;
} else {
    [$dateFrom, $dateTo] = getDateRange($filter);
}
$outletId  = (int)($_GET['outlet'] ?? 0);
$pmFilter  = (int)($_GET['pm'] ?? 0);
$typeFilter = $_GET['type'] ?? '';
$search    = trim($_GET['search'] ?? '');

$db = getDB();

$conds  = ["t.transaction_date BETWEEN :from AND :to"];
$params = [':from' => $dateFrom, ':to' => $dateTo];

if ($outletId)   { $conds[] = "t.outlet_id = :oid";            $params[':oid']    = $outletId; }
if ($pmFilter)   { $conds[] = "t.payment_method_id = :pmid";   $params[':pmid']   = $pmFilter; }
if ($typeFilter) { $conds[] = "t.type = :type";                 $params[':type']   = $typeFilter; }
if ($search)     { $conds[] = "(t.title LIKE :search OR t.description LIKE :search)"; $params[':search'] = "%$search%"; }

$where = implode(' AND ', $conds);

$q = $db->prepare("
    SELECT t.id, t.transaction_date, t.transaction_time, t.title, t.type,
           t.amount, t.fee_amount, c.name AS category, pm.name AS payment_method,
           o.name AS outlet, t.description, t.note
    FROM transactions t
    LEFT JOIN categories c      ON c.id  = t.category_id
    LEFT JOIN payment_methods pm ON pm.id = t.payment_method_id
    LEFT JOIN outlets o          ON o.id  = t.outlet_id
    WHERE $where ORDER BY t.transaction_date DESC, t.transaction_time DESC
");
$q->execute($params);
$rows = $q->fetchAll();

// ===== CSV EXPORT =====
if ($format === 'csv') {
    $filename = 'cashflow_qyudimsum_' . $dateFrom . '_' . $dateTo . '.csv';

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    // BOM for Excel UTF-8 compatibility
    echo "\xEF\xBB\xBF";

    $out = fopen('php://output', 'w');
    fputcsv($out, ['No','Tanggal','Waktu','Keterangan','Jenis','Jumlah (Rp)','Fee (Rp)','Neto (Rp)','Kategori','Metode Pembayaran','Outlet','Deskripsi','Catatan'], ';');

    $totalIncome  = 0;
    $totalExpense = 0;
    $totalFee     = 0;
    foreach ($rows as $i => $row) {
        $neto = (float)$row['amount'] + (float)$row['fee_amount'];
        fputcsv($out, [
            $i + 1,
            $row['transaction_date'],
            substr($row['transaction_time'], 0, 5),
            $row['title'],
            $row['type'] === 'income' ? 'Pemasukan' : 'Pengeluaran',
            number_format($row['amount'],      0, ',', ''),
            number_format($row['fee_amount'],  0, ',', ''),
            number_format($neto,               0, ',', ''),
            $row['category']        ?? '-',
            $row['payment_method']  ?? '-',
            $row['outlet']          ?? '-',
            $row['description']     ?? '',
            $row['note']            ?? '',
        ], ';');
        if ($row['type'] === 'income') $totalIncome  += $row['amount'];
        else                           $totalExpense += $row['amount'];
        $totalFee += $row['fee_amount'];
    }

    fputcsv($out, [], ';');
    fputcsv($out, ['','','','','Total Pemasukan', number_format($totalIncome,0,',',''), '', '', '', '', '', '', ''], ';');
    fputcsv($out, ['','','','','Total Pengeluaran', number_format($totalExpense,0,',',''), '', '', '', '', '', '', ''], ';');
    fputcsv($out, ['','','','','Total Fee', '', number_format($totalFee,0,',',''), '', '', '', '', '', ''], ';');
    fputcsv($out, ['','','','','Saldo Bersih', number_format($totalIncome - $totalExpense,0,',',''), '', '', '', '', '', '', ''], ';');
    fclose($out);
    exit;
}

// ===== PDF (Print-friendly HTML) =====
$totalIncome  = array_sum(array_map(fn($r) => $r['type']==='income' ? (float)$r['amount'] : 0, $rows));
$totalExpense = array_sum(array_map(fn($r) => $r['type']==='expense' ? (float)$r['amount'] : 0, $rows));
$netBalance   = $totalIncome - $totalExpense;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Laporan Cashflow - <?= $dateFrom ?> s/d <?= $dateTo ?></title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: Arial, sans-serif; font-size: 11px; color: #1e293b; background: #fff; }
        .page { padding: 24px 28px; max-width: 900px; margin: 0 auto; }
        .header { text-align: center; border-bottom: 2px solid #B91C1C; padding-bottom: 12px; margin-bottom: 16px; }
        .header h1 { font-size: 18px; color: #B91C1C; }
        .header p  { font-size: 11px; color: #64748b; margin-top: 3px; }
        .summary-row { display: flex; gap: 16px; margin-bottom: 16px; }
        .summary-box { flex: 1; border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px 14px; }
        .summary-box .label { font-size: 10px; text-transform: uppercase; letter-spacing: .5px; color: #64748b; }
        .summary-box .value { font-size: 15px; font-weight: 700; margin-top: 3px; }
        .income  .value { color: #059669; }
        .expense .value { color: #dc2626; }
        .balance .value { color: #1d4ed8; }
        table { width: 100%; border-collapse: collapse; font-size: 10.5px; }
        thead th { background: #B91C1C; color: #fff; padding: 6px 8px; text-align: left; font-weight: 600; }
        tbody tr:nth-child(even) { background: #f8fafc; }
        tbody td { padding: 5px 8px; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        .badge-income  { background: #d1fae5; color: #065f46; padding: 1px 5px; border-radius: 4px; font-weight: 600; font-size: 9.5px; }
        .badge-expense { background: #fee2e2; color: #991b1b; padding: 1px 5px; border-radius: 4px; font-weight: 600; font-size: 9.5px; }
        .amount-income  { color: #059669; font-weight: 700; text-align: right; }
        .amount-expense { color: #dc2626; font-weight: 700; text-align: right; }
        .footer { margin-top: 16px; text-align: right; font-size: 10px; color: #94a3b8; }
        .no-records { text-align: center; padding: 24px; color: #94a3b8; }
        @media print {
            .no-print { display: none !important; }
            body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body>
<div class="page">
    <!-- Header -->
    <div class="header">
        <h1>Cashflow Qyudimsum</h1>
        <p>Laporan Transaksi: <?= htmlspecialchars($dateFrom) ?> s/d <?= htmlspecialchars($dateTo) ?></p>
        <p>Dicetak: <?= date('d/m/Y H:i') ?> &nbsp;|&nbsp; Filter: <?= ucfirst($filter) ?>
        <?= $outletId ? ' | Outlet ID: '.$outletId : '' ?>
        <?= $typeFilter ? ' | '.($typeFilter==='income'?'Pemasukan':'Pengeluaran') : ' | Semua Jenis' ?></p>
    </div>

    <!-- Summary -->
    <div class="summary-row">
        <div class="summary-box income">
            <div class="label">Total Pemasukan</div>
            <div class="value">Rp <?= number_format($totalIncome,0,',','.') ?></div>
        </div>
        <div class="summary-box expense">
            <div class="label">Total Pengeluaran</div>
            <div class="value">Rp <?= number_format($totalExpense,0,',','.') ?></div>
        </div>
        <div class="summary-box balance">
            <div class="label">Saldo Bersih</div>
            <div class="value" style="color:<?= $netBalance >= 0 ? '#1d4ed8' : '#dc2626' ?>">Rp <?= number_format($netBalance,0,',','.') ?></div>
        </div>
        <div class="summary-box">
            <div class="label">Jumlah Transaksi</div>
            <div class="value" style="color:#1e293b;"><?= count($rows) ?></div>
        </div>
    </div>

    <!-- Print button -->
    <div class="no-print" style="text-align:right;margin-bottom:10px;">
        <button onclick="window.print()" style="background:#B91C1C;color:#fff;border:none;padding:7px 18px;border-radius:6px;font-size:12px;cursor:pointer;font-weight:600;">
            &#128424; Cetak / Simpan PDF
        </button>
        <button onclick="window.close()" style="background:#64748b;color:#fff;border:none;padding:7px 14px;border-radius:6px;font-size:12px;cursor:pointer;margin-left:6px;">
            Tutup
        </button>
    </div>

    <!-- Table -->
    <?php if (empty($rows)): ?>
    <div class="no-records">Tidak ada transaksi pada periode ini</div>
    <?php else: ?>
    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Tanggal</th>
                <th>Keterangan</th>
                <th>Jenis</th>
                <th>Kategori</th>
                <th>Metode</th>
                <th>Outlet</th>
                <th style="text-align:right">Jumlah (Rp)</th>
                <th style="text-align:right">Fee (Rp)</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $i => $row): ?>
        <tr>
            <td><?= $i+1 ?></td>
            <td><?= date('d/m/Y', strtotime($row['transaction_date'])) ?><br><span style="color:#94a3b8"><?= substr($row['transaction_time'],0,5) ?></span></td>
            <td>
                <?= htmlspecialchars($row['title']) ?>
                <?php if ($row['description']): ?><br><span style="color:#94a3b8;font-size:9.5px;"><?= htmlspecialchars($row['description']) ?></span><?php endif; ?>
            </td>
            <td><span class="<?= $row['type']==='income' ? 'badge-income' : 'badge-expense' ?>"><?= $row['type']==='income' ? 'Pemasukan' : 'Pengeluaran' ?></span></td>
            <td><?= htmlspecialchars($row['category'] ?? '-') ?></td>
            <td><?= htmlspecialchars($row['payment_method'] ?? '-') ?></td>
            <td><?= htmlspecialchars($row['outlet'] ?? '-') ?></td>
            <td class="<?= $row['type']==='income' ? 'amount-income' : 'amount-expense' ?>">
                <?= $row['type']==='income' ? '+' : '-' ?>Rp <?= number_format($row['amount'],0,',','.') ?>
            </td>
            <td style="text-align:right;color:#92400E;">
                <?= $row['fee_amount'] > 0 ? 'Rp '.number_format($row['fee_amount'],0,',','.') : '-' ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr style="background:#f1f5f9;font-weight:700;">
                <td colspan="7" style="text-align:right;padding:7px 8px;">Total Pemasukan:</td>
                <td style="text-align:right;color:#059669;padding:7px 8px;">+Rp <?= number_format($totalIncome,0,',','.') ?></td>
            </tr>
            <tr style="background:#f1f5f9;font-weight:700;">
                <td colspan="7" style="text-align:right;padding:4px 8px;">Total Pengeluaran:</td>
                <td style="text-align:right;color:#dc2626;padding:4px 8px;">-Rp <?= number_format($totalExpense,0,',','.') ?></td>
            </tr>
            <tr style="background:#f1f5f9;font-weight:700;border-top:2px solid #B91C1C;">
                <td colspan="7" style="text-align:right;padding:7px 8px;">Saldo Bersih:</td>
                <td style="text-align:right;color:<?= $netBalance>=0?'#1d4ed8':'#dc2626' ?>;padding:7px 8px;font-size:13px;">Rp <?= number_format($netBalance,0,',','.') ?></td>
            </tr>
        </tfoot>
    </table>
    <?php endif; ?>

    <div class="footer">Cashflow Qyudimsum &mdash; <?= date('d/m/Y H:i:s') ?></div>
</div>
</body>
</html>
