<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$id = (int)($_GET['id'] ?? 0);
if (!$id) { echo '<p class="text-danger text-center">ID tidak valid</p>'; exit; }

$db = getDB();
$txQ = $db->prepare("SELECT t.*, o.name AS outlet_name, pm.name AS payment_name, pm.fee_type, pm.fee_value FROM transactions t
    LEFT JOIN outlets o ON o.id = t.outlet_id
    LEFT JOIN payment_methods pm ON pm.id = t.payment_method_id
    WHERE t.id=?");
$txQ->execute([$id]);
$tx = $txQ->fetch();

if (!$tx) { echo '<p class="text-danger text-center">Transaksi tidak ditemukan</p>'; exit; }

$itemsQ = $db->prepare("SELECT * FROM transaction_items WHERE transaction_id=? ORDER BY sort_order");
$itemsQ->execute([$id]);
$items = $itemsQ->fetchAll();

$grandTotal = array_sum(array_column($items, 'total_price'));
if (empty($items)) $grandTotal = $tx['amount'];
?>

<div class="nota-container" id="notaPrint">
    <div class="nota-header">
        <h4>Cashflow Qyudimsum</h4>
        <div style="font-size:0.75rem;color:#666;margin-top:4px;">Nota Transaksi</div>
    </div>

    <table class="nota-table" style="font-size:0.78rem;margin:8px 0;">
        <tr>
            <td style="color:#666;width:40%">No. Transaksi</td>
            <td>: #<?= str_pad($tx['id'], 6, '0', STR_PAD_LEFT) ?></td>
        </tr>
        <tr>
            <td style="color:#666">Tanggal</td>
            <td>: <?= formatDate($tx['transaction_date']) ?> <?= substr($tx['transaction_time'],0,5) ?></td>
        </tr>
        <?php if ($tx['outlet_name']): ?>
        <tr>
            <td style="color:#666">Outlet</td>
            <td>: <?= sanitize($tx['outlet_name']) ?></td>
        </tr>
        <?php endif; ?>
        <?php if ($tx['payment_name']): ?>
        <tr>
            <td style="color:#666">Pembayaran</td>
            <td>: <?= sanitize($tx['payment_name']) ?></td>
        </tr>
        <?php endif; ?>
        <tr>
            <td style="color:#666">Keterangan</td>
            <td>: <?= sanitize($tx['title']) ?></td>
        </tr>
    </table>

    <?php if (!empty($items)): ?>
    <div style="border-top: 2px dashed #999; padding-top:8px; margin-top:4px;">
        <table style="width:100%;font-size:0.78rem;border-collapse:collapse;">
            <thead>
                <tr style="border-bottom:1px dashed #ccc;">
                    <th style="text-align:left;padding:3px 0;font-weight:600;">Produk</th>
                    <th style="text-align:center;width:35px;font-weight:600;">Qty</th>
                    <th style="text-align:right;font-weight:600;">Harga</th>
                    <th style="text-align:right;font-weight:600;">Sub</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($items as $item): ?>
            <tr style="border-bottom:1px solid #f0f0f0;">
                <td style="padding:4px 0;"><?= sanitize($item['product_name']) ?></td>
                <td style="text-align:center;padding:4px 0;"><?= (int)$item['quantity'] ?>x</td>
                <td style="text-align:right;padding:4px 0;"><?= number_format($item['unit_price'],0,',','.') ?></td>
                <td style="text-align:right;padding:4px 0;font-weight:600;"><?= number_format($item['total_price'],0,',','.') ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <div class="nota-total" style="margin-top:8px;padding-top:8px;border-top:2px dashed #999;">
        <table style="width:100%;font-size:0.85rem;">
            <tr>
                <td>Subtotal</td>
                <td style="text-align:right;"><?= formatRupiah($grandTotal) ?></td>
            </tr>
            <?php if ($tx['fee_amount'] > 0): ?>
            <tr>
                <td style="color:#666;">
                    Fee <?= sanitize($tx['payment_name'] ?? '') ?>
                    <?php if ($tx['fee_type'] === 'percentage' && $tx['fee_value'] > 0): ?>
                    <small>(<?= number_format($tx['fee_value'],2) ?>%)</small>
                    <?php endif; ?>
                </td>
                <td style="text-align:right;color:#DC2626;"><?= formatRupiah($tx['fee_amount']) ?></td>
            </tr>
            <?php endif; ?>
            <tr style="border-top:1px solid #ddd;">
                <td style="font-weight:700;padding-top:4px;">TOTAL</td>
                <td style="text-align:right;font-weight:700;font-size:1rem;padding-top:4px;">
                    <?= formatRupiah($grandTotal + (float)$tx['fee_amount']) ?>
                </td>
            </tr>
        </table>
    </div>

    <?php if ($tx['note']): ?>
    <div style="margin-top:8px;font-size:0.75rem;color:#666;border-top:1px dashed #ccc;padding-top:6px;">
        Catatan: <?= sanitize($tx['note']) ?>
    </div>
    <?php endif; ?>

    <div class="nota-footer">
        <div style="margin-top:8px">Terima kasih atas kunjungan Anda!</div>
        <div>- Qyudimsum -</div>
        <div style="color:#999;font-size:0.68rem;margin-top:4px;"><?= date('d/m/Y H:i:s') ?></div>
    </div>
</div>
