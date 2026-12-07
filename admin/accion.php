<?php
/** Acciones rápidas desde el dashboard: eliminar y publicar/despublicar. */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/images.php';

require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/admin/');
}
if ($err = csrf_check()) {
    flash('error', $err);
    redirect('/admin/');
}

$id = (int)($_POST['id'] ?? 0);
$stmt = db()->prepare('SELECT * FROM products WHERE id = ?');
$stmt->execute([$id]);
$product = $stmt->fetch();
if (!$product) {
    flash('error', 'La publicación no existe.');
    redirect('/admin/');
}

switch ($_POST['accion'] ?? '') {
    case 'eliminar':
        $imgs = db()->prepare('SELECT * FROM product_images WHERE product_id = ?');
        $imgs->execute([$id]);
        $imgs = $imgs->fetchAll();
        db()->prepare('DELETE FROM products WHERE id = ?')->execute([$id]); // imágenes: ON DELETE CASCADE
        foreach ($imgs as $img) {
            delete_image_files($img);
        }
        flash('success', '«' . $product['title'] . '» se eliminó.');
        break;

    case 'duplicar':
        $title = is_template($product['title'])
            ? trim(preg_replace('/^plantilla\s*[·:\-–]?\s*/iu', '', $product['title']) ?? 'Nueva publicación') . ' (completar)'
            : $product['title'] . ' (copia)';
        $now = now();
        db()->prepare("
            INSERT INTO products (title, slug, description, specs, price, old_price, cost, category, item_condition, stock, status, featured, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, NULL, ?, ?, ?, 1, 'borrador', 0, ?, ?)
        ")->execute([$title, unique_slug($title), $product['description'], $product['specs'], $product['price'], $product['cost'],
            $product['category'], $product['item_condition'], $now, $now]);
        $newId = (int)db()->lastInsertId();
        flash('success', 'Copia creada como borrador. Completá los datos, sumale fotos y publicala.');
        redirect('/admin/producto.php?id=' . $newId);

    case 'estado':
        $new = $product['status'] === 'publicado' ? 'borrador' : 'publicado';
        if ($new === 'publicado' && is_template($product['title'])) {
            flash('error', 'Las plantillas no se publican. Usá «Duplicar» para crear una publicación a partir de ella.');
            break;
        }
        db()->prepare('UPDATE products SET status = ?, updated_at = ? WHERE id = ?')->execute([$new, now(), $id]);
        flash('success', '«' . $product['title'] . '» ahora está ' . ($new === 'publicado' ? 'publicada.' : 'en borrador.'));
        break;
}

// Volver al dashboard conservando filtros (solo rutas internas, nunca una URL externa).
$back = parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''));
$path = $back['path'] ?? '';
$to = ($path === '/admin/' || $path === '/admin/index.php')
    ? '/admin/' . (isset($back['query']) ? '?' . $back['query'] : '')
    : '/admin/';
redirect($to);
