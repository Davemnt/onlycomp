<?php
/**
 * Importar productos pegando filas copiadas de Excel.
 * Columnas: Cantidad | Producto | Categoría | Precio | Procesador | Memoria | Disco
 * Las tres últimas son opcionales y arman la ficha técnica. Se crean como borradores
 * (sin fotos) para completar y publicar desde el panel.
 */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/admin_layout.php';

require_admin();
$pdo = db();

const IMPORT_COLUMNS = ['Cantidad', 'Producto', 'Categoría', 'Precio', 'Procesador', 'Memoria', 'Disco'];

function nice_case(string $s): string
{
    $s = trim(preg_replace('/\s+/', ' ', $s));
    return $s === '' ? '' : mb_strtoupper(mb_substr($s, 0, 1), 'UTF-8') . mb_substr($s, 1);
}

/** "$ 210.000", "210000", "210.000,00" → 210000. Devuelve null si está vacío y false si no es un precio. */
function parse_price(string $s): int|false|null
{
    $s = trim($s);
    if ($s === '') {
        return null;
    }
    $s = preg_replace('/[\s$]/', '', $s);
    $s = preg_replace('/,\d{1,2}$/', '', $s); // centavos
    $s = str_replace(['.', ','], '', $s);
    return preg_match('/^\d{1,9}$/', $s) ? (int)$s : false;
}

function parse_rows(string $raw): array
{
    $rows = [];
    $titles = [];
    $existing = db()->prepare('SELECT id FROM products WHERE lower(title) = lower(?)');
    foreach (preg_split('/\r\n|\r|\n/', $raw) as $n => $line) {
        if (trim($line) === '') {
            continue;
        }
        $cells = str_contains($line, "\t") ? explode("\t", $line) : (str_contains($line, ';') ? explode(';', $line) : preg_split('/\s{2,}/', trim($line)));
        $cells = array_map('trim', $cells) + array_fill(0, 7, '');
        [$qty, $title, $category, $priceIn, $cpu, $ram, $disk] = $cells;
        $row = ['line' => $n + 1, 'raw' => $line, 'error' => null];

        if (!preg_match('/^\d+$/', $qty) || (int)$qty < 1) {
            if (preg_match('/cant/i', $qty)) {
                continue; // fila de títulos del Excel
            }
            $row['error'] = $qty === '' ? 'Falta la cantidad' : 'La cantidad no es un número';
            $rows[] = $row;
            continue;
        }
        $title = nice_case($title);
        if (mb_strlen($title) < 3) {
            $row['error'] = 'Falta el nombre del producto';
            $rows[] = $row;
            continue;
        }
        $price = parse_price($priceIn);
        if ($price === false) {
            $row['error'] = 'El precio no es un número';
            $rows[] = $row + ['title' => $title];
            continue;
        }

        $category = nice_case($category);
        foreach (DEFAULT_CATEGORIES as $c) {
            if (mb_strtolower($c, 'UTF-8') === mb_strtolower($category, 'UTF-8')) {
                $category = $c;
            }
        }
        $specs = implode("\n", array_filter([
            $cpu !== '' ? 'Procesador: ' . $cpu : '',
            $ram !== '' ? 'Memoria: ' . $ram : '',
            $disk !== '' ? 'Disco: ' . $disk : '',
        ]));

        $existing->execute([$title]);
        $key = mb_strtolower($title, 'UTF-8');
        if ($existing->fetchColumn()) {
            $row['error'] = 'Ya existe una publicación con este nombre';
        } elseif (isset($titles[$key])) {
            $row['error'] = 'Repetido en la lista (fila ' . $titles[$key] . ')';
        }
        $titles[$key] ??= $n + 1;

        $rows[] = $row + [
            'title' => mb_substr($title, 0, 120), 'stock' => (int)$qty, 'category' => mb_substr($category, 0, 60),
            'price' => $price ?? 0, 'specs' => $specs,
        ];
    }
    return $rows;
}

$raw = (string)($_POST['rows'] ?? '');
$condition = isset(CONDITIONS[$_POST['condition'] ?? '']) ? $_POST['condition'] : 'reacondicionado';
$rows = [];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($err = csrf_check()) {
        $errors[] = $err;
    } else {
        if (mb_strlen($raw) > 50000) {
            $errors[] = 'Es demasiado texto. Pegá menos filas por vez.';
        }
        if (!$errors) {
            $rows = parse_rows($raw);
            if (!$rows) {
                $errors[] = 'No encontramos filas. Copiá las celdas desde Excel y pegalas en el cuadro.';
            }
        }
        if (!$errors && ($_POST['accion'] ?? '') === 'crear') {
            $ok = array_filter($rows, fn($r) => $r['error'] === null);
            $now = now();
            $ins = $pdo->prepare("
                INSERT INTO products (title, slug, description, specs, price, category, item_condition, stock, status, featured, created_at, updated_at)
                VALUES (?, ?, '', ?, ?, ?, ?, ?, 'borrador', 0, ?, ?)
            ");
            $pdo->beginTransaction();
            foreach ($ok as $r) {
                $ins->execute([$r['title'], unique_slug($r['title']), $r['specs'], $r['price'], $r['category'],
                    $condition, $r['stock'], $now, $now]);
            }
            $pdo->commit();
            flash('success', count($ok) . ' borrador' . (count($ok) === 1 ? '' : 'es') . ' creado' . (count($ok) === 1 ? '' : 's')
                . '. Abrí cada uno, sumale fotos, revisá el precio y cambiá el estado a Publicado.');
            redirect('/admin/?estado=borrador');
        }
    }
}

$valid = count(array_filter($rows, fn($r) => $r['error'] === null));
admin_header('Importar desde Excel', 'dashboard');
?>
<div class="page-head">
  <div>
    <p class="eyebrow">Publicaciones</p>
    <h1>Importar desde Excel</h1>
  </div>
  <a href="/admin/" class="btn btn-ghost">Volver</a>
</div>

<?php if ($errors): ?>
  <div class="alert alert-error" role="alert"><?= e(implode(' ', $errors)) ?></div>
<?php endif; ?>

<form method="post" class="panel form import-form">
  <?= csrf_field() ?>
  <p>Seleccioná las filas en Excel, copialas (Ctrl+C) y pegalas acá (Ctrl+V). Las columnas tienen que estar en este orden:</p>
  <p class="import-cols"><?php foreach (IMPORT_COLUMNS as $c): ?><span><?= e($c) ?></span><?php endforeach; ?></p>
  <p class="hint">Procesador, memoria y disco son opcionales: arman la ficha técnica de la tarjeta. El precio también es opcional; si falta, lo completás después.</p>
  <div class="field">
    <label for="rows">Filas</label>
    <textarea id="rows" name="rows" rows="10" spellcheck="false" placeholder="2	PC Core i5 con 16 GB	Computadoras	210000	Intel Core i5 2.ª/3.ª gen.	16 GB DDR3	500 GB HDD"><?= e($raw) ?></textarea>
  </div>
  <div class="import-opts">
    <div class="field">
      <label for="condition">Condición de todos los productos</label>
      <select id="condition" name="condition">
        <?php foreach (CONDITIONS as $k => $label): ?>
          <option value="<?= e($k) ?>" <?= $condition === $k ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>
  <p class="hint">Se crean como <strong>borrador</strong>: nadie los ve hasta que les pongas fotos y los publiques.</p>
  <div class="import-actions">
    <button type="submit" name="accion" value="revisar" class="btn btn-ghost">Revisar</button>
    <?php if ($valid): ?>
      <button type="submit" name="accion" value="crear" class="btn btn-accent">Crear <?= $valid ?> borrador<?= $valid === 1 ? '' : 'es' ?></button>
    <?php endif; ?>
  </div>
</form>

<?php if ($rows): ?>
  <div class="table-wrap">
    <table class="list import-preview">
      <thead>
        <tr><th>Producto</th><th class="num">Stock</th><th>Categoría</th><th class="num">Precio</th><th>Ficha</th></tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <?php if ($r['error']): ?>
          <tr class="is-error">
            <td colspan="5"><span class="title">Fila <?= (int)$r['line'] ?>: <?= e($r['error']) ?> · no se importa</span>
              <span class="meta"><?= e($r['title'] ?? implode(' · ', array_filter(array_map('trim', preg_split('/\t|;/', $r['raw']))))) ?></span></td>
          </tr>
        <?php else: ?>
          <tr>
            <td><span class="title"><?= e($r['title']) ?></span></td>
            <td class="num"><?= (int)$r['stock'] ?></td>
            <td><?= e($r['category']) ?></td>
            <td class="num"><?= $r['price'] ? money($r['price']) : '<span class="warn">Sin precio</span>' ?></td>
            <td><span class="meta"><?= nl2br(e($r['specs'])) ?></span></td>
          </tr>
        <?php endif; ?>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
<?php admin_footer();
