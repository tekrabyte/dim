<?php
$outletId = (int)($_GET['outlet_id'] ?? 0);

if (!$outletId) {
    jsonResponse(['error' => 'Invalid outlet'], 400);
}

$db = getDB(); // Initialize database connection

$stmt = $db->prepare("
    SELECT 
        p.id, 
        p.name, 
        p.sku,
        pc.name as category,
        COALESCE(ps.stock, 0) as stock
    FROM products p
    LEFT JOIN product_categories pc ON p.category_id = pc.id
    LEFT JOIN product_stock ps ON p.id = ps.product_id AND ps.outlet_id = ?
    WHERE p.is_active = 1
    ORDER BY p.name
");
$stmt->execute([$outletId]);
$products = $stmt->fetchAll();

jsonResponse(['products' => $products]);
