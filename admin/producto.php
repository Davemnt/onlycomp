<?php
/** Crear y editar publicaciones (con imágenes). */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/images.php';
require __DIR__ . '/../includes/admin_layout.php';

require_admin();
$pdo = db();

$id = (int)($_GET['id'] ?? 0);
$product = null;
$images = [];

function load_images(int $productId): array
{
    $s = db()->prepare('SELECT * FROM product_images WHERE product_id = ? ORDER BY position, id');
    $s->execute([$productId]);
    return $s->fetchAll();
}

if ($id) {
    $s = $pdo->prepare('SELECT * FROM products WHERE id = ?');
    $s->execute([$id]);
    $product = $s->fetch();
    if (!$product) {
        flash('error', 'La publicación no existe o ya fue eliminada.');
        redirect('/admin/');
    }
    $images = load_images($id);
}

$data = $product ?? [
    'title' => '', 'description' => '', 'specs' => '', 'price' => '', 'old_price' => '', 'cost' => '', 'category' => '',
    'item_condition' => 'reacondicionado', 'stock' => 1, 'status' => 'publicado', 'featured' => 0,
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($err = csrf_check()) {
        $errors[] = $err;
    } else {
        $in = fn(string $k) => trim((string)($_POST[$k] ?? ''));
        $data = [
            'title'          => $in('title'),
            'description'    => $in('description'),
            'specs'          => $in('specs'),
            'price'          => $in('price'),
            'old_price'      => $in('old_price'),
            'cost'           => $in('cost'),
            'category'       => $in('category'),
            'item_condition' => $in('item_condition'),
            'stock'          => $in('stock'),
            'status'         => $in('status'),
            'featured'       => isset($_POST['featured']) ? 1 : 0,
        ];

        // ---- Validación ----
        $len = mb_strlen($data['title']);
        if ($len < 3 || $len > 120) {
            $errors[] = 'El título debe tener entre 3 y 120 caracteres.';
        }
        if (mb_strlen($data['description']) > 5000) {
            $errors[] = 'La descripción no puede superar los 5000 caracteres.';
        }
        if (mb_strlen($data['specs']) > 2000) {
            $errors[] = 'La ficha técnica no puede superar los 2000 caracteres.';
        }
        if (mb_strlen($data['category']) > 60) {
            $errors[] = 'La categoría es demasiado larga (máx. 60 caracteres).';
        }
        $price = filter_var($data['price'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($price === false) {
            $errors[] = 'Ingresá un precio válido (solo números, sin puntos ni centavos).';
        }
        $oldPrice = null;
        if ($data['old_price'] !== '') {
            $oldPrice = filter_var($data['old_price'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($oldPrice === false) {
                $errors[] = 'El precio anterior no es válido.';
            } elseif ($price !== false && $oldPrice <= $price) {
                $errors[] = 'El precio anterior tiene que ser mayor al precio actual (se muestra tachado).';
            }
        }
        $cost = null;
        if ($data['cost'] !== '') {
            $cost = filter_var($data['cost'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($cost === false) {
                $errors[] = 'El costo tiene que ser un número entero (sin puntos ni centavos).';
            }
        }
        $stock = filter_var($data['stock'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($stock === false) {
            $errors[] = 'El stock debe ser un número entero (0 o más).';
        }
        if (!isset(CONDITIONS[$data['item_condition']])) {
            $errors[] = 'Elegí una condición válida.';
        }
        if (!isset(STATUSES[$data['status']])) {
            $errors[] = 'Elegí un estado válido.';
        } elseif ($data['status'] === 'publicado' && is_template($data['title'])) {
            $errors[] = 'Esta es una plantilla: no se publica. Volvé a la lista y tocá «Duplicar» para crear la publicación real.';
        }

        // ---- Imágenes: borrar / ordenar / nuevas ----
        $ownIds = array_map('intval', array_column($images, 'id'));
        $deleteIds = array_values(array_intersect($ownIds, array_map('intval', (array)($_POST['delete_images'] ?? []))));
        $files = uploaded_files('images');
        $finalCount = count($ownIds) - count($deleteIds) + count($files);
        if ($finalCount > MAX_IMAGES_PER_PRODUCT) {
            $errors[] = 'Cada publicación puede tener hasta ' . MAX_IMAGES_PER_PRODUCT . ' imágenes (quedarían ' . $finalCount . ').';
        }
        if ($errors && $files) {
            $errors[] = 'Por seguridad, el navegador descarta las imágenes nuevas cuando hay un error: volvé a seleccionarlas.';
        }

        if (!$errors) {
            $now = now();
            if ($product) {
                $pdo->prepare('
                    UPDATE products SET title = ?, description = ?, specs = ?, price = ?, old_price = ?, cost = ?, category = ?,
                        item_condition = ?, stock = ?, status = ?, featured = ?, updated_at = ?
                    WHERE id = ?
                ')->execute([
                    $data['title'], $data['description'], $data['specs'], $price, $oldPrice, $cost, $data['category'],
                    $data['item_condition'], $stock, $data['status'], $data['featured'], $now, $id,
                ]);
            } else {
                $pdo->prepare('
                    INSERT INTO products (title, slug, description, specs, price, old_price, cost, category, item_condition,
                        stock, status, featured, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ')->execute([
                    $data['title'], unique_slug($data['title']), $data['description'], $data['specs'], $price, $oldPrice, $cost,
                    $data['category'], $data['item_condition'], $stock, $data['status'], $data['featured'], $now, $now,
                ]);
                $id = (int)$pdo->lastInsertId();
            }

            // Borrar imágenes marcadas
            foreach ($images as $img) {
                if (in_array((int)$img['id'], $deleteIds, true)) {
                    $pdo->prepare('DELETE FROM product_images WHERE id = ?')->execute([$img['id']]);
                    delete_image_files($img);
                }
            }

            // Orden de las existentes (la primera es la portada)
            $kept = array_values(array_diff($ownIds, $deleteIds));
            $order = array_values(array_intersect(array_map('intval', (array)($_POST['order'] ?? [])), $kept));
            $order = array_merge($order, array_diff($kept, $order));
            $setPos = $pdo->prepare('UPDATE product_images SET position = ? WHERE id = ?');
            foreach ($order as $pos => $imgId) {
                $setPos->execute([$pos, $imgId]);
            }

            // Subir nuevas al final
            $pos = count($order);
            $failed = [];
            $insert = $pdo->prepare('INSERT INTO product_images (product_id, filename, thumb, position) VALUES (?, ?, ?, ?)');
            foreach ($files as $file) {
                try {
                    $saved = store_uploaded_image($file);
                    $insert->execute([$id, $saved['filename'], $saved['thumb'], $pos++]);
                } catch (RuntimeException $ex) {
                    $failed[] = $ex->getMessage();
                }
            }

            flash('success', $product ? 'Cambios guardados.' : 'Publicación creada.');
            if ($failed) {
                flash('error', 'Algunas imágenes no se subieron: ' . implode(' ', $failed));
            }
            if ($data['status'] === 'publicado' && $pos === 0) {
                flash('error', 'La publicación está visible pero no tiene imágenes. Te conviene agregar al menos una.');
            }
            redirect('/admin/producto.php?id=' . $id);
        }
    }
}

$categories = $pdo->query("SELECT DISTINCT category FROM products WHERE category <> '' ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);
$categories = array_values(array_unique(array_merge(DEFAULT_CATEGORIES, $categories)));
$maxUpload = ini_get('upload_max_filesize');
$maxFiles = (int)ini_get('max_file_uploads');

admin_header($product ? 'Editar: ' . $product['title'] : 'Nueva publicación', $product ? '' : 'nuevo');
?>
<div class="page-head">
  <div>
    <p class="eyebrow"><a href="/admin/">← Publicaciones</a></p>
    <h1><?= $product ? 'Editar publicación' : 'Nueva publicación' ?></h1>
  </div>
  <?php if ($product): ?>
    <a href="<?= e(product_url($product)) ?>" class="btn btn-ghost" target="_blank" rel="noopener">Ver en la tienda ↗</a>
  <?php endif; ?>
</div>

<?php if ($errors): ?>
  <div class="alert alert-error" role="alert">
    <strong>Revisá lo siguiente:</strong>
    <ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
  </div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" class="editor" id="productForm"
      data-max-images="<?= MAX_IMAGES_PER_PRODUCT ?>" data-max-bytes="<?= MAX_IMAGE_BYTES ?>">
  <?= csrf_field() ?>

  <div class="editor-main">
    <section class="panel">
      <div class="field">
        <label for="title">Título</label>
        <input id="title" name="title" required minlength="3" maxlength="120"
               value="<?= e((string)$data['title']) ?>" placeholder="Ej: PC Core i5 con 16 GB">
      </div>
      <div class="field">
        <label for="specs">Ficha técnica <span class="opt">opcional</span></label>
        <textarea id="specs" name="specs" rows="5" maxlength="2000"
                  placeholder="Procesador: Intel Core i5 4.ª gen.&#10;Memoria: 16 GB DDR3&#10;Disco: 500 GB HDD&#10;Garantía: 3 meses"><?= e((string)$data['specs']) ?></textarea>
        <p class="hint">Un dato por línea, con el formato <code>Etiqueta: valor</code>. En la tienda se muestra como la ficha de la tarjeta.</p>
      </div>
      <div class="field">
        <label for="description">Descripción</label>
        <textarea id="description" name="description" rows="9" maxlength="5000"
                  placeholder="Estado general, detalles estéticos, qué incluye, para qué uso conviene."><?= e((string)$data['description']) ?></textarea>
        <p class="hint">Los saltos de línea se respetan en la tienda.</p>
      </div>
    </section>

    <section class="panel">
      <div class="panel-head">
        <h2>Imágenes</h2>
        <span class="hint" id="imgCount"></span>
      </div>
      <p class="hint">La primera es la portada. Usá ★ para elegir portada y las flechas para ordenar.</p>

      <ul class="gallery" id="gallery">
        <?php foreach ($images as $img): ?>
          <li class="gimg" data-id="<?= (int)$img['id'] ?>">
            <input type="hidden" name="order[]" value="<?= (int)$img['id'] ?>">
            <img src="<?= e(image_url($img['thumb'])) ?>" alt="" loading="lazy">
            <span class="cover-tag">Portada</span>
            <div class="gimg-tools">
              <button type="button" data-move="first" title="Usar como portada" aria-label="Usar como portada">★</button>
              <button type="button" data-move="-1" title="Mover antes" aria-label="Mover antes">←</button>
              <button type="button" data-move="1" title="Mover después" aria-label="Mover después">→</button>
              <label class="del" title="Marcar para eliminar al guardar">
                <input type="checkbox" name="delete_images[]" value="<?= (int)$img['id'] ?>" aria-label="Eliminar esta imagen"> ✕
              </label>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>

      <label class="dropzone" id="dropzone">
        <input type="file" name="images[]" id="images" accept="image/jpeg,image/png,image/webp" multiple>
        <span class="dz-ico" aria-hidden="true">＋</span>
        <strong>Agregar imágenes</strong>
        <span class="hint">Arrastralas acá o hacé click · JPG, PNG o WEBP · hasta 10 MB c/u</span>
      </label>
      <ul class="gallery gallery-new" id="newPreview" aria-live="polite"></ul>
      <p class="hint">Límite de este servidor: <?= e($maxUpload) ?> por archivo<?= $maxFiles ? ', ' . $maxFiles . ' archivos por vez' : '' ?>.</p>
    </section>
  </div>

  <aside class="editor-side">
    <section class="panel">
      <div class="field">
        <label for="status">Estado</label>
        <select id="status" name="status">
          <?php foreach (STATUSES as $k => $label): ?>
            <option value="<?= e($k) ?>" <?= $data['status'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
        <p class="hint">Los borradores no se ven en la tienda.</p>
      </div>
      <label class="check">
        <input type="checkbox" name="featured" value="1" <?= $data['featured'] ? 'checked' : '' ?>>
        Destacar (aparece primero)
      </label>
    </section>

    <section class="panel">
      <div class="field">
        <label for="price">Precio ($)</label>
        <input id="price" name="price" type="number" min="0" step="1" inputmode="numeric" required
               value="<?= e((string)$data['price']) ?>" placeholder="350000">
      </div>
      <div class="field">
        <label for="old_price">Precio anterior <span class="opt">opcional</span></label>
        <input id="old_price" name="old_price" type="number" min="0" step="1" inputmode="numeric"
               value="<?= e((string)($data['old_price'] ?? '')) ?>" placeholder="Se muestra tachado">
      </div>
      <div class="field">
        <label for="cost">Costo ($) <span class="opt">opcional · no se muestra en la tienda</span></label>
        <input id="cost" name="cost" type="number" min="0" step="1" inputmode="numeric"
               value="<?= e((string)($data['cost'] ?? '')) ?>" placeholder="Lo que te costó a vos">
        <p class="hint" id="marginHint" aria-live="polite"></p>
      </div>
      <div class="field">
        <label for="stock">Stock</label>
        <input id="stock" name="stock" type="number" min="0" step="1" inputmode="numeric" required
               value="<?= e((string)$data['stock']) ?>">
      </div>
    </section>

    <section class="panel">
      <div class="field">
        <label for="item_condition">Condición</label>
        <select id="item_condition" name="item_condition">
          <?php foreach (CONDITIONS as $k => $label): ?>
            <option value="<?= e($k) ?>" <?= $data['item_condition'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="category">Categoría</label>
        <input id="category" name="category" list="cats" maxlength="60"
               value="<?= e((string)$data['category']) ?>" placeholder="Elegí o escribí una">
        <datalist id="cats">
          <?php foreach ($categories as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?>
        </datalist>
      </div>
    </section>

    <button type="submit" class="btn btn-accent btn-block" id="saveBtn">
      <?= $product ? 'Guardar cambios' : 'Crear publicación' ?>
    </button>
  </aside>
</form>

<?php if ($product): ?>
  <section class="danger">
    <div>
      <h2>Eliminar publicación</h2>
      <p class="muted">Se borra la publicación y todas sus imágenes. No se puede deshacer.</p>
    </div>
    <form method="post" action="/admin/accion.php"
          data-confirm="¿Eliminar «<?= e($product['title']) ?>»? No se puede deshacer.">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)$product['id'] ?>">
      <input type="hidden" name="accion" value="eliminar">
      <button type="submit" class="btn btn-danger">Eliminar</button>
    </form>
  </section>
<?php endif; ?>
<?php admin_footer();
