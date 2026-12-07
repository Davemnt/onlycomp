<?php
/**
 * Productos para la sección "Equipos disponibles" del inicio (index.html los pide con fetch).
 * Devuelve hasta 4 publicados con stock: primero los destacados, después los más recientes.
 * Si no hay ninguno, el inicio mantiene las tarjetas fijas que tiene en el HTML.
 */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/store_layout.php';

header('Content-Type: application/json; charset=utf-8');
// Sin caché: si no, un producto recién publicado tardaría minutos en aparecer en el inicio.
header('Cache-Control: no-cache');
header('X-Robots-Tag: noindex');

$rows = db()->query("
    SELECT * FROM products WHERE status = 'publicado' AND stock > 0
    ORDER BY featured DESC, updated_at DESC, id DESC
    LIMIT 4
")->fetchAll();
$covers = covers_for(array_column($rows, 'id'));

$out = [];
foreach ($rows as $p) {
    $stock = (int)$p['stock'];
    $cover = $covers[$p['id']] ?? null;
    $out[] = [
        'title'     => $p['title'],
        'url'       => product_url($p),
        'image'     => $cover ? image_url($cover['thumb']) : null,
        'condition' => CONDITIONS[$p['item_condition']] ?? '',
        'category'  => $p['category'],
        'price'     => money((int)$p['price']),
        'old_price' => discount_pct($p) && $stock > 0 ? money((int)$p['old_price']) : null,
        'discount'  => $stock > 0 ? discount_pct($p) : null,
        'stock'     => stock_label($stock),
        'out'       => $stock <= 0,
        'specs'     => array_slice(spec_rows((string)$p['specs']), 0, 4),
    ];
}

echo json_encode(['products' => $out], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
