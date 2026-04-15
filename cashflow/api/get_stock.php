<?php
$productId = (int)($_GET['product_id'] ?? 0);
$outletId = (int)($_GET['outlet_id'] ?? 0);

if (!$productId || !$outletId) {
    jsonResponse(['error' => 'Invalid parameters'], 400);
}

$stmt = $db->prepare("SELECT stock FROM product_stock WHERE product_id=? AND outlet_id=?");
$stmt->execute([$productId, $outletId]);
$result = $stmt->fetch();

jsonResponse(['stock' => $result['stock'] ?? 0]);
