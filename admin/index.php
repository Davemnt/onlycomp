<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/admin_layout.php';

require_admin();

$q = trim((string)($_GET['q'] ?? ''));
$status = (string)($_GET['estado'] ?? '');

$where = [];
$args = [];
if ($q !== '') {
    $where[] = '(title LIKE ? OR category LIKE ?)';
    $args[] = "%$q%";
    $args[] = "%$q%";
}
if (isset(STATUSES[$status])) {
    $where[] = 'status = ?';
    $args[] = $status;
} elseif ($status === 'sin-stock') {
    $where[] = 'stock <= 0';
}
$sql = 'SELECT * FROM products' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY updated_at DESC, id DESC';
$stmt = db()->prepare($sql);
$stmt->execute($args);
$products = $stmt->fetchAll();
$covers = covers_for(array_column($products, 'id'));

$stats = db()->query("
    SELECT COUNT(*) AS total,
           COALESCE(SUM(status = 'publicado'), 0) AS publicados,
           COALESCE(SUM(status = 'borrador'), 0)  AS borradores,
           COALESCE(SUM(stock <= 0), 0)           AS sin_stock
    FROM products
")->fetch();

$filters = [
    ''          => ['Todas', $stats['total']],
    'publicado' => ['Publicadas', $stats['publicados']],
    'borrador'  => ['Borradores', $stats['borradores']],
    'sin-stock' => ['Sin stock', $stats['sin_stock']],
];

admin_header('Publicaciones', 'dashboard');
?>
<div class="page-head">
  <div>
    <p class="eyebrow">Dashboard</p>
    <h1>Publicaciones</h1>
  </div>
  <div class="head-actions">
    <a href="/admin/importar.php" class="btn btn-ghost">Importar desde Excel</a>
    <a href="/admin/producto.php" class="btn btn-accent">+ Nueva publicación</a>
  </div>
</div>

<section class="stats" aria-label="Resumen">
  <div class="stat"><span class="stat-n"><?= (int)$stats['total'] ?></span><span class="stat-l">Total</span></div>
  <div class="stat"><span class="stat-n ok"><?= (int)$stats['publicados'] ?></span><span class="stat-l">Publicadas</span></div>
  <div class="stat"><span class="stat-n"><?= (int)$stats['borradores'] ?></span><span class="stat-l">Borradores</span></div>
  <div class="stat"><span class="stat-n warn"><?= (int)$stats['sin_stock'] ?></span><span class="stat-l">Sin stock</span></div>
</section>

<div class="toolbar">
  <nav class="chips" aria-label="Filtrar por estado">
    <?php foreach ($filters as $key => [$label, $count]): ?>
      <a class="chip" href="?<?= e(http_build_query(array_filter(['estado' => $key, 'q' => $q]))) ?>"
         <?= $status === $key ? 'aria-current="true"' : '' ?>><?= e($label) ?> <span><?= (int)$count ?></span></a>
    <?php endforeach; ?>
  </nav>
  <form class="search" method="get" role="search">
    <?php if ($status !== ''): ?><input type="hidden" name="estado" value="<?= e($status) ?>"><?php endif; ?>
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar por título o categoría" aria-label="Buscar">
  </form>
</div>

<?php if (!$products): ?>
  <div class="empty">
    <?php if ($q !== '' || $status !== ''): ?>
      <h2>Sin resultados</h2>
      <p class="muted">No hay publicaciones que coincidan con el filtro.</p>
      <a href="/admin/" class="btn btn-ghost">Ver todas</a>
    <?php else: ?>
      <h2>Todavía no hay publicaciones</h2>
      <p class="muted">Creá la primera: título, precio, fotos y listo.</p>
      <a href="/admin/producto.php" class="btn btn-accent">+ Crear publicación</a>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="table-wrap">
    <table class="list">
      <thead>
        <tr>
          <th class="col-img"><span class="sr-only">Imagen</span></th>
          <th>Publicación</th>
          <th class="num">Precio</th>
          <th class="num">Stock</th>
          <th>Estado</th>
          <th class="col-actions"><span class="sr-only">Acciones</span></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($products as $p): $cover = $covers[$p['id']] ?? null; ?>
        <tr>
          <td class="col-img">
            <?php if ($cover): ?>
              <img src="<?= e(image_url($cover['thumb'])) ?>" alt="" loading="lazy" width="56" height="56">
            <?php else: ?>
              <span class="noimg" title="Sin imágenes">—</span>
            <?php endif; ?>
          </td>
          <td>
            <a class="title" href="/admin/producto.php?id=<?= (int)$p['id'] ?>"><?= e($p['title']) ?></a>
            <span class="meta">
              <?= e(CONDITIONS[$p['item_condition']] ?? $p['item_condition']) ?>
              <?php if ($p['category'] !== ''): ?> · <?= e($p['category']) ?><?php endif; ?>
              <?php if ($p['featured']): ?> · <b class="star">★ Destacado</b><?php endif; ?>
            </span>
          </td>
          <td class="num" data-label="Precio"><?= money((int)$p['price']) ?></td>
          <td class="num" data-label="Stock"><?= (int)$p['stock'] > 0 ? (int)$p['stock'] : '<span class="warn">0</span>' ?></td>
          <td data-label="Estado">
            <form method="post" action="/admin/accion.php" class="inline">
              <?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
              <input type="hidden" name="accion" value="estado">
              <button class="badge badge-<?= e($p['status']) ?>" type="submit"
                      title="Click para <?= $p['status'] === 'publicado' ? 'pasar a borrador' : 'publicar' ?>">
                <?= e(STATUSES[$p['status']] ?? $p['status']) ?>
              </button>
            </form>
          </td>
          <td class="col-actions">
            <a class="act" href="/admin/producto.php?id=<?= (int)$p['id'] ?>">Editar</a>
            <a class="act" href="<?= e(product_url($p)) ?>" target="_blank" rel="noopener">Ver</a>
            <form method="post" action="/admin/accion.php" class="inline">
              <?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
              <input type="hidden" name="accion" value="duplicar">
              <button class="act" type="submit" title="Crear un borrador nuevo con los mismos datos (sin fotos)">Duplicar</button>
            </form>
            <form method="post" action="/admin/accion.php" class="inline"
                  data-confirm="¿Eliminar «<?= e($p['title']) ?>»? Se borran también sus imágenes. No se puede deshacer.">
              <?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
              <input type="hidden" name="accion" value="eliminar">
              <button class="act act-danger" type="submit">Eliminar</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
<?php admin_footer();
