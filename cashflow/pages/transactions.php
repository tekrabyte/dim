<?php
$pageTitle = 'Transaksi';
$db = getDB();

// Handle actions
$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($action === 'add' || $action === 'edit') {
        $title       = trim($_POST['title'] ?? '');
        $type        = in_array($_POST['type'] ?? '', ['income','expense']) ? $_POST['type'] : 'income';
        $amount      = (float)($_POST['amount'] ?? 0);
        $feeAmount   = (float)($_POST['fee_amount'] ?? 0);
        $categoryId  = (int)($_POST['category_id'] ?? 0) ?: null;
        $pmId        = (int)($_POST['payment_method_id'] ?? 0) ?: null;
        $outletId    = (int)($_POST['outlet_id'] ?? 0) ?: null;
        $description = trim($_POST['description'] ?? '');
        $note        = trim($_POST['note'] ?? '');
        $txDate      = $_POST['transaction_date'] ?? date('Y-m-d');
        $txTime      = $_POST['transaction_time'] ?? date('H:i:s');
        $itemsJson   = $_POST['items_json'] ?? '';

        if ($title && $amount > 0) {
            // Handle image upload
            $imageUrl = null;
            if (!empty($_FILES['image']['name'])) {
                $imageUrl = uploadImage($_FILES['image']);
            }

            if ($action === 'add') {
                $stmt = $db->prepare("INSERT INTO transactions (title,type,amount,fee_amount,category_id,payment_method_id,outlet_id,description,note,image_url,transaction_date,transaction_time,created_by)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
                $stmt->execute([$title,$type,$amount,$feeAmount,$categoryId,$pmId,$outletId,$description,$note,$imageUrl,$txDate,$txTime,$_SESSION['user_id']]);
                $txId = $db->lastInsertId();
            } else {
                $txId = (int)($_POST['id'] ?? 0);
                $stmt = $db->prepare("UPDATE transactions SET title=?,type=?,amount=?,fee_amount=?,category_id=?,payment_method_id=?,outlet_id=?,description=?,note=?,transaction_date=?,transaction_time=? WHERE id=?");
                $stmt->execute([$title,$type,$amount,$feeAmount,$categoryId,$pmId,$outletId,$description,$note,$txDate,$txTime,$txId]);
                if ($imageUrl) {
                    $db->prepare("UPDATE transactions SET image_url=? WHERE id=?")->execute([$imageUrl, $txId]);
                }
            }

            // Handle itemized products
            if ($txId && !empty($itemsJson)) {
                $items = json_decode($itemsJson, true);
                if ($action === 'edit') {
                    $db->prepare("DELETE FROM transaction_items WHERE transaction_id=?")->execute([$txId]);
                }
                if (is_array($items)) {
                    $sort = 0;
                    foreach ($items as $item) {
                        if (empty($item['product'])) continue;
                        $qty   = max(1, (int)($item['qty'] ?? 1));
                        $price = (float)($item['price'] ?? 0);
                        $total = $qty * $price;
                        $sort++;
                        $db->prepare("INSERT INTO transaction_items (transaction_id,product_name,quantity,unit_price,total_price,sort_order) VALUES (?,?,?,?,?,?)")
                           ->execute([$txId, $item['product'], $qty, $price, $total, $sort]);
                    }
                }
            }
            flash($action === 'add' ? 'Transaksi berhasil ditambahkan!' : 'Transaksi berhasil diperbarui!');
        } else {
            flash('Data tidak lengkap atau jumlah tidak valid!', 'danger');
        }
        header('Location: ?p=transactions');
        exit;
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            $db->prepare("DELETE FROM transactions WHERE id=?")->execute([$id]);
            flash('Transaksi berhasil dihapus!');
        }
        header('Location: ?p=transactions');
        exit;
    }
}

// Filters
$filter   = $_GET['filter'] ?? 'monthly';
$customFrom = trim($_GET['date_from'] ?? '');
$customTo   = trim($_GET['date_to']   ?? '');

if ($filter === 'custom' && $customFrom && $customTo) {
    $dateFrom = $customFrom;
    $dateTo   = $customTo;
} else {
    [$dateFrom, $dateTo] = getDateRange($filter);
    if ($filter === 'custom') $filter = 'monthly'; // fallback
}
$outletId  = (int)($_GET['outlet'] ?? 0);
$pmFilter = (int)($_GET['pm'] ?? 0);
$typeFilter = $_GET['type'] ?? '';
$search = trim($_GET['search'] ?? '');

$conds = ["t.transaction_date BETWEEN :from AND :to"];
$params = [':from' => $dateFrom, ':to' => $dateTo];

if ($outletId) { $conds[] = "t.outlet_id = :oid"; $params[':oid'] = $outletId; }
if ($pmFilter) { $conds[] = "t.payment_method_id = :pmid"; $params[':pmid'] = $pmFilter; }
if ($typeFilter) { $conds[] = "t.type = :type"; $params[':type'] = $typeFilter; }
if ($search)  { $conds[] = "(t.title LIKE :search OR t.description LIKE :search)"; $params[':search'] = "%$search%"; }

$where = implode(' AND ', $conds);

$txQ = $db->prepare("
    SELECT t.*, c.name AS category_name, pm.name AS payment_name, o.name AS outlet_name,
           (SELECT COUNT(*) FROM transaction_items WHERE transaction_id=t.id) AS item_count
    FROM transactions t
    LEFT JOIN categories c ON c.id = t.category_id
    LEFT JOIN payment_methods pm ON pm.id = t.payment_method_id
    LEFT JOIN outlets o ON o.id = t.outlet_id
    WHERE $where ORDER BY t.transaction_date DESC, t.transaction_time DESC
");
$txQ->execute($params);
$transactions = $txQ->fetchAll();

// Summary for current filtersx
$sumQ = $db->prepare("SELECT 
    SUM(CASE WHEN type='income' THEN amount ELSE 0 END) AS inc,
    SUM(CASE WHEN type='expense' THEN amount ELSE 0 END) AS exp,
    SUM(CASE WHEN type='income' THEN COALESCE(fee_amount,0) ELSE 0 END) AS inc_fee,
    SUM(CASE WHEN type='expense' THEN COALESCE(fee_amount,0) ELSE 0 END) AS exp_fee
    FROM transactions t WHERE $where");
$sumQ->execute($params);
$sum = $sumQ->fetch();

$incomeGross = (float)($sum['inc'] ?? 0);
$expenseGross = (float)($sum['exp'] ?? 0);
$incomeFee = (float)($sum['inc_fee'] ?? 0);
$expenseFee = (float)($sum['exp_fee'] ?? 0);
$totalFee = $incomeFee + $expenseFee;
$incomeNet = $incomeGross - $incomeFee;
$expenseNet = $expenseGross - $expenseFee;
$saldoNet = $incomeNet - $expenseGross; // expense stays gross (money out), income net (fee deducted)

$outlets        = getOutlets();
$paymentMethods = getPaymentMethods();
$categories     = getCategories();

// Build PM fee data map for JS
$pmFeeData = [];
foreach ($paymentMethods as $pm) {
    $pmFeeData[$pm['id']] = [
        'name'      => $pm['name'],
        'fee_type'  => $pm['fee_type'],
        'fee_value' => (float)$pm['fee_value'],
    ];
}
// Also fetch all PMs including disabled for display consistency
$allPms = $db->query("SELECT id, name, fee_type, fee_value FROM payment_methods")->fetchAll();
foreach ($allPms as $pm) {
    if (!isset($pmFeeData[$pm['id']])) {
        $pmFeeData[$pm['id']] = [
            'name'      => $pm['name'],
            'fee_type'  => $pm['fee_type'],
            'fee_value' => (float)$pm['fee_value'],
        ];
    }
}

// Edit data
$editTx = null;
$editItems = [];
if (isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    $editTx = $db->prepare("SELECT * FROM transactions WHERE id=?")->execute([$editId]) ? 
              $db->prepare("SELECT * FROM transactions WHERE id=?")->execute([$editId]) && 
              ($q = $db->prepare("SELECT * FROM transactions WHERE id=?")) && 
              $q->execute([$editId]) ? $q->fetch() : null : null;
    if (!$editTx) {
        $q = $db->prepare("SELECT * FROM transactions WHERE id=?");
        $q->execute([$editId]);
        $editTx = $q->fetch();
    }
    if ($editTx) {
        $qi = $db->prepare("SELECT * FROM transaction_items WHERE transaction_id=? ORDER BY sort_order");
        $qi->execute([$editId]);
        $editItems = $qi->fetchAll();
    }
}

include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/sidebar.php';
?>

<!-- Filter Bar -->
<div class="filter-bar no-print">
    <form method="GET" action="?" id="filterForm" class="row g-2 align-items-center">
        <input type="hidden" name="p" value="transactions">
        <div class="col-auto">
            <div class="d-flex gap-1 flex-wrap" data-testid="filter-type-group">
                <?php foreach ([''=>'Semua','income'=>'Pemasukan','expense'=>'Pengeluaran'] as $k=>$v): ?>
                <a href="?p=transactions&filter=<?= $filter ?>&date_from=<?= urlencode($customFrom) ?>&date_to=<?= urlencode($customTo) ?>&outlet=<?= $outletId ?>&type=<?= $k ?>"
                    class="btn btn-sm <?= $typeFilter===$k ? 'btn-danger' : 'btn-outline-secondary' ?>"
                    data-testid="filter-type-<?= $k ?: 'all' ?>"><?= $v ?></a>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="col-auto d-flex gap-1 flex-wrap">
            <?php foreach (['daily'=>'Harian','weekly'=>'Mingguan','monthly'=>'Bulanan'] as $k=>$v): ?>
            <a href="?p=transactions&filter=<?= $k ?>&outlet=<?= $outletId ?>&type=<?= $typeFilter ?>"
                class="btn btn-sm <?= ($filter===$k && $filter!=='custom') ? 'btn-danger' : 'btn-outline-secondary' ?>"
                data-testid="filter-period-<?= $k ?>"><?= $v ?></a>
            <?php endforeach; ?>
            <button type="button"
                class="btn btn-sm <?= $filter==='custom' ? 'btn-danger' : 'btn-outline-secondary' ?>"
                onclick="toggleCustomDate()" data-testid="filter-period-custom">
                <i class="bi bi-calendar-range me-1"></i>Kustom
            </button>
        </div>

        <!-- Custom Date Range (hidden by default) -->
        <div class="col-12" id="customDateRow" style="display:<?= $filter==='custom' ? 'block' : 'none' ?>">
            <div class="d-flex gap-2 align-items-center flex-wrap">
                <input type="hidden" name="filter" id="filterInput" value="<?= sanitize($filter) ?>">
                <div class="d-flex align-items-center gap-2">
                    <label class="small fw-semibold mb-0 text-muted">Dari:</label>
                    <input type="date" name="date_from" id="dateFrom" class="form-control form-control-sm"
                        style="max-width:150px" value="<?= sanitize($customFrom ?: $dateFrom) ?>"
                        data-testid="filter-date-from">
                </div>
                <div class="d-flex align-items-center gap-2">
                    <label class="small fw-semibold mb-0 text-muted">Sampai:</label>
                    <input type="date" name="date_to" id="dateTo" class="form-control form-control-sm"
                        style="max-width:150px" value="<?= sanitize($customTo ?: $dateTo) ?>"
                        data-testid="filter-date-to">
                </div>
                <button type="submit" class="btn btn-danger btn-sm" data-testid="btn-apply-custom-date">
                    <i class="bi bi-search me-1"></i>Terapkan
                </button>
            </div>
        </div>

        <div class="col-sm-auto">
            <select name="outlet" class="form-select form-select-sm" onchange="this.form.submit()" data-testid="filter-outlet">
                <option value="0">Semua Outlet</option>
                <?php foreach ($outlets as $o): ?>
                <option value="<?= $o['id'] ?>" <?= $outletId==(int)$o['id']?'selected':'' ?>><?= sanitize($o['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-auto">
            <select name="pm" class="form-select form-select-sm" onchange="this.form.submit()" data-testid="filter-pm">
                <option value="0">Semua Metode</option>
                <?php foreach ($paymentMethods as $pm): ?>
                <option value="<?= $pm['id'] ?>" <?= $pmFilter==(int)$pm['id']?'selected':'' ?>><?= sanitize($pm['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm">
            <input type="text" name="search" class="form-control form-control-sm" placeholder="Cari transaksi..." value="<?= sanitize($search) ?>" data-testid="search-input">
        </div>
        <div class="col-auto ms-auto d-flex gap-2">
            <div class="dropdown">
                <button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" data-testid="btn-export">
                    <i class="bi bi-download me-1"></i>Export
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li>
                        <a class="dropdown-item" href="?api=export&format=csv&filter=<?= $filter ?>&date_from=<?= urlencode($dateFrom) ?>&date_to=<?= urlencode($dateTo) ?>&outlet=<?= $outletId ?>&pm=<?= $pmFilter ?>&type=<?= $typeFilter ?>&search=<?= urlencode($search) ?>" data-testid="btn-export-csv">
                            <i class="bi bi-file-earmark-spreadsheet me-2 text-success"></i>Export Excel (CSV)
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item" href="?api=export&format=pdf&filter=<?= $filter ?>&date_from=<?= urlencode($dateFrom) ?>&date_to=<?= urlencode($dateTo) ?>&outlet=<?= $outletId ?>&pm=<?= $pmFilter ?>&type=<?= $typeFilter ?>&search=<?= urlencode($search) ?>" target="_blank" data-testid="btn-export-pdf">
                            <i class="bi bi-file-earmark-pdf me-2 text-danger"></i>Export / Cetak PDF
                        </a>
                    </li>
                </ul>
            </div>
            <button type="button" class="btn btn-danger btn-sm" onclick="resetTxModal()" data-bs-toggle="modal" data-bs-target="#txModal" data-testid="btn-add-transaction">
                <i class="bi bi-plus-lg me-1"></i>Tambah
            </button>
        </div>
    </form>
</div>

<!-- Summary Strip -->
<div class="row g-2 mb-3 no-print">
    <div class="col-6 col-md-3">
        <div class="card shadow-sm"><div class="card-body py-2 px-3">
            <div class="small text-muted">Pemasukan</div>
            <div class="fw-bold text-success" data-testid="filter-income"><?= formatRupiah($incomeGross) ?></div>
            <?php if ($incomeFee > 0): ?>
            <div style="font-size:0.7rem;color:#92400E;">Fee: -<?= formatRupiah($incomeFee) ?></div>
            <div style="font-size:0.72rem;color:#059669;font-weight:600;">Bersih: <?= formatRupiah($incomeNet) ?></div>
            <?php endif; ?>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm"><div class="card-body py-2 px-3">
            <div class="small text-muted">Pengeluaran</div>
            <div class="fw-bold text-danger" data-testid="filter-expense"><?= formatRupiah($expenseGross) ?></div>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm"><div class="card-body py-2 px-3">
            <div class="small text-muted">Saldo Bersih</div>
            <div class="fw-bold <?= $saldoNet>=0?'text-primary':'text-danger' ?>"><?= formatRupiah($saldoNet) ?></div>
            <?php if ($totalFee > 0): ?>
            <div style="font-size:0.7rem;color:#92400E;">Total Fee: <?= formatRupiah($totalFee) ?></div>
            <?php endif; ?>
        </div></div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card shadow-sm"><div class="card-body py-2 px-3">
            <div class="small text-muted">Total Transaksi</div>
            <div class="fw-bold"><?= count($transactions) ?></div>
        </div></div>
    </div>
</div>

<!-- Transactions Table -->
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-list-ul me-2 text-danger"></i>Riwayat Transaksi</span>
        <span class="text-muted small"><?= formatDate($dateFrom) ?> - <?= formatDate($dateTo) ?></span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Keterangan</th>
                    <th>Kategori</th>
                    <th>Outlet</th>
                    <th>Metode</th>
                    <th>Jenis</th>
                    <th class="text-end">Jumlah</th>
                    <th class="text-center no-print">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($transactions)): ?>
            <tr><td colspan="8">
                <div class="empty-state">
                    <i class="bi bi-inbox"></i>
                    <p>Tidak ada transaksi pada periode ini</p>
                </div>
            </td></tr>
            <?php else: ?>
            <?php foreach ($transactions as $tx): ?>
            <tr data-testid="tx-row-<?= $tx['id'] ?>">
                <td class="text-muted small">
                    <?= formatDate($tx['transaction_date']) ?>
                    <div class="text-muted" style="font-size:0.7rem"><?= substr($tx['transaction_time'],0,5) ?></div>
                </td>
                <td>
                    <div class="fw-medium"><?= sanitize($tx['title']) ?></div>
                    <?php if ($tx['description']): ?>
                    <small class="text-muted d-block" style="max-width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= sanitize($tx['description']) ?></small>
                    <?php endif; ?>
                    <?php if ($tx['item_count'] > 0): ?>
                    <button class="btn btn-sm btn-outline-secondary py-0 px-1 mt-1" style="font-size:0.72rem;"
                        onclick="viewNota(<?= $tx['id'] ?>)" data-testid="btn-nota-<?= $tx['id'] ?>">
                        <i class="bi bi-receipt me-1"></i>Nota (<?= $tx['item_count'] ?>)
                    </button>
                    <?php endif; ?>
                    <?php if ($tx['image_url']): ?>
                    <a href="<?= sanitize($tx['image_url']) ?>" target="_blank" class="btn btn-sm btn-outline-secondary py-0 px-1 mt-1" style="font-size:0.72rem;">
                        <i class="bi bi-image"></i>
                    </a>
                    <?php endif; ?>
                </td>
                <td><span class="badge bg-light text-secondary"><?= sanitize($tx['category_name'] ?? '-') ?></span></td>
                <td class="text-muted small"><?= sanitize($tx['outlet_name'] ?? '-') ?></td>
                <td class="text-muted small"><?= sanitize($tx['payment_name'] ?? '-') ?></td>
                <td>
                    <span class="badge <?= $tx['type']==='income' ? 'badge-income' : 'badge-expense' ?>">
                        <?= $tx['type']==='income' ? 'Pemasukan' : 'Pengeluaran' ?>
                    </span>
                </td>
                <td class="text-end fw-semibold <?= $tx['type']==='income' ? 'text-success' : 'text-danger' ?>">
                    <?= $tx['type']==='income' ? '+' : '-' ?><?= formatRupiah($tx['amount']) ?>
                    <?php if ($tx['fee_amount'] > 0): ?>
                    <div class="text-muted" style="font-size:0.7rem;font-weight:400;">fee: <?= formatRupiah($tx['fee_amount']) ?></div>
                    <div class="net-amount-display">Bersih: <?= $tx['type']==='income' ? '+' : '-' ?><?= formatRupiah($tx['amount'] - $tx['fee_amount']) ?></div>
                    <?php endif; ?>
                </td>
                <td class="text-center no-print">
                    <button class="btn btn-sm btn-outline-secondary me-1" 
                        onclick="editTransaction(<?= $tx['id'] ?>)"
                        data-testid="btn-edit-<?= $tx['id'] ?>">
                        <i class="bi bi-pencil"></i>
                    </button>
                    <form method="POST" style="display:inline;" onsubmit="return confirmDelete()">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= $tx['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger" data-testid="btn-delete-<?= $tx['id'] ?>">
                            <i class="bi bi-trash"></i>
                        </button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>

<!-- Add/Edit Transaction Modal -->
<div class="modal fade" id="txModal" tabindex="-1" data-testid="tx-modal">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="txModalTitle"><i class="bi bi-plus-circle me-2 text-danger"></i>Tambah Transaksi</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" enctype="multipart/form-data" id="txForm">
                <input type="hidden" name="p" value="transactions">
                <input type="hidden" name="action" id="formAction" value="add">
                <input type="hidden" name="id" id="formId" value="">
                <input type="hidden" name="items_json" id="itemsJsonInput" value="">
                <input type="hidden" name="fee_amount" id="feeAmountInput" value="0">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Jenis Transaksi <span class="text-danger">*</span></label>
                            <select name="type" id="formType" class="form-select" required data-testid="form-type">
                                <option value="income">Pemasukan</option>
                                <option value="expense">Pengeluaran</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Tanggal <span class="text-danger">*</span></label>
                            <input type="date" name="transaction_date" id="transaction_date" class="form-control" required data-testid="form-date">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">Keterangan / Judul <span class="text-danger">*</span></label>
                            <input type="text" name="title" id="formTitle" class="form-control" placeholder="e.g. Penjualan Dimsum Set A" required data-testid="form-title">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Waktu</label>
                            <input type="time" name="transaction_time" id="transaction_time" class="form-control" data-testid="form-time">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Kategori</label>
                            <select name="category_id" id="formCategory" class="form-select" data-testid="form-category">
                                <option value="">-- Pilih Kategori --</option>
                                <?php foreach ($categories as $cat): ?>
                                <option value="<?= $cat['id'] ?>" data-type="<?= $cat['type'] ?>">
                                    <?= sanitize($cat['name']) ?> (<?= $cat['type']==='income'?'Pemasukan':'Pengeluaran' ?>)
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Metode Pembayaran</label>
                            <select name="payment_method_id" id="formPm" class="form-select" data-testid="form-pm" onchange="updateFeePreview()">
                                <option value="">-- Pilih Metode --</option>
                                <?php foreach ($paymentMethods as $pm): ?>
                                <option value="<?= $pm['id'] ?>"
                                    data-fee-type="<?= $pm['fee_type'] ?>"
                                    data-fee-value="<?= $pm['fee_value'] ?>">
                                    <?= sanitize($pm['name']) ?>
                                    <?php if ($pm['fee_type'] !== 'none' && $pm['fee_value'] > 0): ?>
                                    (fee: <?= $pm['fee_type']==='percentage' ? number_format($pm['fee_value'],2).'%' : 'Rp '.number_format($pm['fee_value'],0,',','.') ?>)
                                    <?php endif; ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Outlet</label>
                            <select name="outlet_id" id="formOutlet" class="form-select" data-testid="form-outlet">
                                <option value="">-- Pilih Outlet --</option>
                                <?php foreach ($outlets as $o): ?>
                                <option value="<?= $o['id'] ?>"><?= sanitize($o['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Jumlah (Rp) <span class="text-danger">*</span></label>
                            <input type="number" name="amount" id="amount" class="form-control" placeholder="0" min="0" step="1" required data-testid="form-amount" oninput="updateFeePreview()">
                            <!-- Fee preview box -->
                            <div id="feePreviewBox" class="fee-preview-box" style="display:none"></div>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Keterangan Tambahan</label>
                            <textarea name="description" id="formDesc" class="form-control" rows="2" placeholder="Keterangan..." data-testid="form-description"></textarea>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">Catatan</label>
                            <input type="text" name="note" id="formNote" class="form-control" placeholder="Catatan..." data-testid="form-note">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Bukti (Foto)</label>
                            <input type="file" name="image" class="form-control" accept="image/*" data-testid="form-image">
                        </div>

                        <!-- Itemized Products -->
                        <div class="col-12">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <label class="form-label mb-0"><i class="bi bi-list-check me-1"></i>Rincian Produk (Nota)</label>
                                <button type="button" class="btn btn-sm btn-outline-danger" onclick="addItemRow()" data-testid="btn-add-item">
                                    <i class="bi bi-plus me-1"></i>Tambah Item
                                </button>
                            </div>
                            <div class="table-responsive">
                            <table class="table table-sm table-bordered mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Produk</th><th style="width:80px">Qty</th>
                                        <th style="width:120px">Harga</th>
                                        <th style="width:110px">Subtotal</th>
                                        <th style="width:50px"></th>
                                    </tr>
                                </thead>
                                <tbody id="itemTableBody"></tbody>
                                <tfoot>
                                    <tr class="table-light">
                                        <td colspan="3" class="text-end fw-semibold small">Total Rincian:</td>
                                        <td class="fw-bold text-danger" id="itemizedTotal">Rp 0</td>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            </table>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal" data-testid="btn-cancel-tx">Batal</button>
                    <button type="submit" class="btn btn-danger" onclick="document.getElementById('itemsJsonInput').value = getItemizedJSON()" data-testid="btn-save-tx">
                        <i class="bi bi-save me-1"></i>Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Nota Viewer Modal -->
<div class="modal fade" id="notaModal" tabindex="-1" data-testid="nota-modal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-receipt me-2"></i>Nota Transaksi</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="notaContent">
                <div class="text-center py-3"><div class="spinner-border text-danger" role="status"></div></div>
            </div>
            <div class="modal-footer no-print">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Tutup</button>
                <button type="button" class="btn btn-danger" onclick="printNota()" data-testid="btn-print-nota">
                    <i class="bi bi-printer me-1"></i>Cetak
                </button>
            </div>
        </div>
    </div>
</div>

<?php
// Pass PHP edit data to JS
$editDataJson = $editTx ? json_encode([
    'id'                => $editTx['id'],
    'title'             => $editTx['title'],
    'type'              => $editTx['type'],
    'amount'            => $editTx['amount'],
    'fee_amount'        => $editTx['fee_amount'],
    'category_id'       => $editTx['category_id'],
    'payment_method_id' => $editTx['payment_method_id'],
    'outlet_id'         => $editTx['outlet_id'],
    'description'       => $editTx['description'],
    'note'              => $editTx['note'],
    'transaction_date'  => $editTx['transaction_date'],
    'transaction_time'  => substr($editTx['transaction_time'], 0, 5),
    'items'             => $editItems,
]) : 'null';
?>

<script>
window.pmFeeData = <?= json_encode($pmFeeData, JSON_UNESCAPED_UNICODE) ?>;

const editData = <?= $editDataJson ?>;
if (editData) {
    document.addEventListener('DOMContentLoaded', function () {
        setTimeout(() => openEditModal(editData), 300);
    });
}

function openEditModal(d) {
    document.getElementById('txModalTitle').innerHTML = '<i class="bi bi-pencil me-2 text-warning"></i>Edit Transaksi';
    document.getElementById('formAction').value = 'edit';
    document.getElementById('formId').value     = d.id;
    document.getElementById('formType').value   = d.type;
    document.getElementById('formTitle').value  = d.title;
    document.getElementById('amount').value     = d.amount;
    document.getElementById('feeAmountInput').value = d.fee_amount || 0;
    document.getElementById('formCategory').value = d.category_id || '';
    document.getElementById('formPm').value       = d.payment_method_id || '';
    document.getElementById('formOutlet').value   = d.outlet_id || '';
    document.getElementById('formDesc').value     = d.description || '';
    document.getElementById('formNote').value     = d.note || '';
    document.getElementById('transaction_date').value = d.transaction_date || '';
    document.getElementById('transaction_time').value = d.transaction_time || '';
    if (d.items && d.items.length > 0) {
        const mapped = d.items.map(i => ({ product: i.product_name, qty: i.quantity, price: i.unit_price }));
        loadItemized(JSON.stringify(mapped));
    }
    updateFeePreview();
    new bootstrap.Modal(document.getElementById('txModal')).show();
}

function editTransaction(id) {
    window.location.href = '?p=transactions&edit=' + id + '&filter=<?= $filter ?>&date_from=<?= urlencode($dateFrom) ?>&date_to=<?= urlencode($dateTo) ?>&outlet=<?= $outletId ?>';
}

function viewNota(id) {
    const modal = new bootstrap.Modal(document.getElementById('notaModal'));
    document.getElementById('notaContent').innerHTML = '<div class="text-center py-3"><div class="spinner-border text-danger" role="status"></div></div>';
    modal.show();
    fetch('?api=nota&id=' + id)
        .then(r => r.text())
        .then(html => { document.getElementById('notaContent').innerHTML = html; })
        .catch(() => { document.getElementById('notaContent').innerHTML = '<p class="text-danger text-center">Gagal memuat nota</p>'; });
}

function toggleCustomDate() {
    const row   = document.getElementById('customDateRow');
    const input = document.getElementById('filterInput');
    const shown = row.style.display !== 'none';
    row.style.display = shown ? 'none' : 'block';
    if (!shown) {
        input.value = 'custom';
        document.getElementById('dateFrom').focus();
    }
}
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>