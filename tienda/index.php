<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/store_layout.php';
require __DIR__ . '/../includes/mercadopago.php';

const PER_PAGE = 24;
$mp = mp_enabled();

$q = trim((string)($_GET['q'] ?? ''));
$cat = trim((string)($_GET['categoria'] ?? ''));
$sort = (string)($_GET['orden'] ?? '');
$page = max(1, (int)($_GET['pagina'] ?? 1));

$sorts = [
    ''             => ['Destacados', 'featured DESC, (stock > 0) DESC, updated_at DESC'],
    'recientes'    => ['Más nuevos', 'created_at DESC'],
    'menor-precio' => ['Menor precio', 'price ASC'],
    'mayor-precio' => ['Mayor precio', 'price DESC'],
];
if (!isset($sorts[$sort])) {
    $sort = '';
}

$where = ["status = 'publicado'"];
$args = [];
if ($q !== '') {
    $where[] = '(title LIKE ? OR description LIKE ? OR specs LIKE ? OR category LIKE ?)';
    array_push($args, "%$q%", "%$q%", "%$q%", "%$q%");
}
if ($cat !== '') {
    $where[] = 'category = ?';
    $args[] = $cat;
}
$whereSql = implode(' AND ', $where);

$count = db()->prepare("SELECT COUNT(*) FROM products WHERE $whereSql");
$count->execute($args);
$total = (int)$count->fetchColumn();
$pages = max(1, (int)ceil($total / PER_PAGE));
$page = min($page, $pages);

$offset = ($page - 1) * PER_PAGE;
$stmt = db()->prepare("SELECT * FROM products WHERE $whereSql ORDER BY {$sorts[$sort][1]}, id DESC LIMIT " . PER_PAGE . " OFFSET $offset");
$stmt->execute($args);
$products = $stmt->fetchAll();
$covers = covers_for(array_column($products, 'id'));

$categories = db()->query("
    SELECT category, COUNT(*) AS n FROM products
    WHERE status = 'publicado' AND category <> ''
    GROUP BY category ORDER BY category
")->fetchAll();

function store_query(array $changes): string
{
    $params = array_merge([
        'q' => $GLOBALS['q'], 'categoria' => $GLOBALS['cat'], 'orden' => $GLOBALS['sort'],
    ], $changes);
    $params = array_filter($params, fn($v) => $v !== '' && $v !== null && $v !== 1);
    return $params ? '?' . http_build_query($params) : '/tienda/';
}

store_header([
    'title'     => ($cat !== '' ? $cat . ' · ' : '') . 'Tienda · Only Comp',
    'canonical' => SITE_URL . '/tienda/' . ($cat !== '' ? '?categoria=' . rawurlencode($cat) : ''),
    'noindex'   => $q !== '' || $page > 1,
]);
?>
<section class="store-hero">
    <div class="container store-hero-grid">
        <div>
            <h1>Tienda</h1>
            <p class="store-lead">PCs remanufacturadas, revisadas y probadas en nuestro taller, con 3 meses de garantía.</p>
        </div>
        <ol class="store-steps" aria-label="Cómo comprar">
            <li>
                <h2>Elegí tu equipo</h2>
                <p>Mirá las fotos y la ficha. Si tenés dudas, preguntanos por WhatsApp.</p>
            </li>
            <li>
                <?php if ($mp): ?>
                    <h2>Pagá con Mercado Pago</h2>
                    <p>Tarjeta de crédito o débito, dinero en cuenta o efectivo.</p>
                <?php else: ?>
                    <h2>Coordiná el pago</h2>
                    <p>Te pasamos los datos por WhatsApp.</p>
                <?php endif; ?>
            </li>
            <li>
                <h2>Retiralo o recibilo</h2>
                <p>Envío a domicilio, coordinado por WhatsApp.</p>
            </li>
        </ol>
    </div>
</section>

<section class="section section-white store-list">
    <div class="container">
        <form class="store-filters" method="get" role="search">
            <?php if ($cat !== ''): ?><input type="hidden" name="categoria" value="<?= e($cat) ?>"><?php endif; ?>
            <label class="store-search">
                <i class="ri-search-line" aria-hidden="true"></i>
                <span class="sr-only">Buscar productos</span>
                <input type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar: i5, 16 GB, SSD…">
            </label>
            <label class="store-sort">
                <span>Ordenar</span>
                <select name="orden" data-autosubmit>
                    <?php foreach ($sorts as $k => [$label]): ?>
                        <option value="<?= e($k) ?>" <?= $sort === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="btn btn-outline" type="submit">Buscar</button>
        </form>

        <?php if ($categories): ?>
            <nav class="cat-chips" aria-label="Categorías">
                <a href="<?= e(store_query(['categoria' => '', 'pagina' => null])) ?>" <?= $cat === '' ? 'aria-current="true"' : '' ?>>Todo</a>
                <?php foreach ($categories as $c): ?>
                    <a href="<?= e(store_query(['categoria' => $c['category'], 'pagina' => null])) ?>"
                       <?= $cat === $c['category'] ? 'aria-current="true"' : '' ?>><?= e($c['category']) ?> <span><?= (int)$c['n'] ?></span></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>

        <?php if (!$products): ?>
            <div class="store-empty">
                <?php if ($q !== '' || $cat !== ''): ?>
                    <h2>No encontramos productos con ese filtro</h2>
                    <p>Probá con otra búsqueda o escribinos: quizás lo tenemos en el taller.</p>
                    <div class="hero-actions">
                        <a href="/tienda/" class="btn btn-outline">Ver todo</a>
                        <a href="<?= e(wa_link('¡Hola Only Comp! Estoy buscando: ' . $q)) ?>" class="btn btn-wa" target="_blank" rel="noopener"><i class="ri-whatsapp-line"></i> Consultar por WhatsApp</a>
                    </div>
                <?php else: ?>
                    <h2>Estamos cargando los equipos</h2>
                    <p>Muy pronto vas a verlos acá. Mientras tanto, consultanos por lo que necesites.</p>
                    <div class="hero-actions">
                        <a href="<?= e(wa_link('¡Hola Only Comp! Quería consultar qué equipos tienen disponibles.')) ?>" class="btn btn-wa" target="_blank" rel="noopener"><i class="ri-whatsapp-line"></i> Consultar por WhatsApp</a>
                    </div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <p class="result-count"><?= $total ?> producto<?= $total === 1 ? '' : 's' ?><?= $cat !== '' ? ' en ' . e($cat) : '' ?><?= $q !== '' ? ' para “' . e($q) . '”' : '' ?></p>
            <div class="product-grid">
                <?php foreach ($products as $p):
                    $cover = $covers[$p['id']] ?? null;
                    $stock = (int)$p['stock'];
                    $out = $stock <= 0;
                    $off = $out ? null : discount_pct($p);
                    $specs = array_slice(spec_rows((string)$p['specs']), 0, 4);
                ?>
                    <article class="product store-card<?= $out ? ' is-out' : '' ?>">
                        <div class="product-media">
                            <?php if ($out): ?><span class="tag">Sin stock</span>
                            <?php elseif ($off): ?><span class="tag tag-sale">-<?= $off ?>%</span><?php endif; ?>
                            <?php if ($cover): ?>
                                <img src="<?= e(image_url($cover['thumb'])) ?>" alt="" width="600" height="600" loading="lazy">
                            <?php else: ?>
                                <span class="noimg">Sin foto</span>
                            <?php endif; ?>
                        </div>
                        <div class="product-body">
                            <p class="product-brand"><?= e(CONDITIONS[$p['item_condition']] ?? '') ?><?= $p['category'] !== '' ? ', ' . e(mb_strtolower($p['category'], 'UTF-8')) : '' ?></p>
                            <h3><a class="card-link" href="<?= e(product_url($p)) ?>"><?= e($p['title']) ?></a></h3>
                            <?php if ($specs): ?>
                                <dl class="spec">
                                    <?php foreach ($specs as [$label, $value]): ?>
                                        <div><dt><?= e($label) ?></dt><dd><?= e($value) ?></dd></div>
                                    <?php endforeach; ?>
                                </dl>
                            <?php endif; ?>
                            <p class="price">
                                <span class="price-now"><?= money((int)$p['price']) ?></span>
                                <?php if ($off): ?><s class="price-was"><span class="sr-only">Antes </span><?= money((int)$p['old_price']) ?></s><?php endif; ?>
                            </p>
                            <p class="stock-note<?= $out ? ' is-out' : ($stock <= 3 ? ' is-few' : '') ?>"><?= e(stock_label($stock)) ?></p>
                            <span class="btn btn-primary btn-block card-cta" aria-hidden="true"><?= $out ? 'Ver producto' : 'Ver y comprar' ?></span>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <?php if ($pages > 1): ?>
                <nav class="pager" aria-label="Páginas">
                    <?php for ($i = 1; $i <= $pages; $i++): ?>
                        <a href="<?= e(store_query(['pagina' => $i])) ?>" <?= $i === $page ? 'aria-current="page"' : '' ?>><?= $i ?></a>
                    <?php endfor; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($products): ?>
            <div class="custom-cta">
                <div>
                    <h3>¿No encontrás lo que buscás?</h3>
                    <p>Conseguimos equipos, componentes y accesorios, y armamos PCs a medida según tu presupuesto.</p>
                </div>
                <a class="btn btn-light btn-lg" href="<?= e(wa_link('¡Hola Only Comp! Estoy buscando un equipo que no vi en la tienda: ')) ?>" target="_blank" rel="noopener">Preguntar por WhatsApp</a>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php store_footer();
