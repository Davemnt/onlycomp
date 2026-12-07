<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/store_layout.php';
require __DIR__ . '/../includes/mercadopago.php';

// Si hay sesión de admin abierta, se pueden previsualizar borradores.
if (isset($_COOKIE[SESSION_NAME])) {
    start_session();
}
$admin = is_admin();

$slug = (string)($_GET['p'] ?? '');
$stmt = db()->prepare('SELECT * FROM products WHERE slug = ?' . ($admin ? '' : " AND status = 'publicado'"));
$stmt->execute([$slug]);
$p = $stmt->fetch();

if (!$p) {
    http_response_code(404);
    store_header(['title' => 'Producto no encontrado · Only Comp', 'noindex' => true]);
    ?>
    <section class="store-hero">
        <div class="container">
            <h1>Este producto ya no está disponible</h1>
            <p class="store-lead">Puede que se haya vendido. Mirá los equipos que tenemos ahora.</p>
            <div class="hero-actions"><a href="/tienda/" class="btn btn-primary btn-lg">Ir a la tienda</a></div>
        </div>
    </section>
    <?php
    store_footer();
    exit;
}

$imgs = db()->prepare('SELECT * FROM product_images WHERE product_id = ? ORDER BY position, id');
$imgs->execute([$p['id']]);
$imgs = $imgs->fetchAll();

$url = SITE_URL . product_url($p);
$stock = (int)$p['stock'];
$out = $stock <= 0;
$off = $out ? null : discount_pct($p);
$specs = spec_rows((string)$p['specs']);
$waText = ($out ? '¡Hola Only Comp! ¿Va a volver a entrar ' : '¡Hola Only Comp! Me interesa ') . $p['title'] . ' (' . money((int)$p['price']) . '). ' . $url;
$desc = trim(preg_replace('/\s+/', ' ', $p['description']));
$metaDesc = $desc !== '' ? mb_substr($desc, 0, 155) : $p['title'] . ' en Only Comp, Aldo Bonzi.';

$jsonLd = [
    '@context'      => 'https://schema.org',
    '@type'         => 'Product',
    'name'          => $p['title'],
    'description'   => $metaDesc,
    'image'         => array_map(fn($i) => SITE_URL . image_url($i['filename']), $imgs),
    'itemCondition' => [
        'nuevo'           => 'https://schema.org/NewCondition',
        'usado'           => 'https://schema.org/UsedCondition',
        'reacondicionado' => 'https://schema.org/RefurbishedCondition',
    ][$p['item_condition']] ?? 'https://schema.org/RefurbishedCondition',
    'offers' => [
        '@type'         => 'Offer',
        'price'         => (int)$p['price'],
        'priceCurrency' => 'ARS',
        'availability'  => $out ? 'https://schema.org/OutOfStock' : 'https://schema.org/InStock',
        'url'           => $url,
    ],
];
if ($p['category'] !== '') {
    $jsonLd['category'] = $p['category'];
}

store_header([
    'title'       => $p['title'] . ' · Only Comp',
    'description' => $metaDesc,
    'canonical'   => $url,
    'image'       => $imgs ? SITE_URL . image_url($imgs[0]['filename']) : null,
    'og_type'     => 'product',
    'noindex'     => $p['status'] !== 'publicado',
    'head'        => '<script type="application/ld+json">' . json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>',
]);
?>
<?php if ($admin): ?>
    <div class="admin-strip">
        <div class="container">
            <span><?= $p['status'] === 'publicado' ? 'Publicado' : 'Borrador: solo vos lo ves' ?></span>
            <a href="/admin/producto.php?id=<?= (int)$p['id'] ?>">Editar publicación</a>
        </div>
    </div>
<?php endif; ?>

<section class="pdp">
    <div class="container">
        <nav class="crumbs" aria-label="Ruta">
            <a href="/tienda/">Tienda</a>
            <?php if ($p['category'] !== ''): ?>
                <i class="ri-arrow-right-s-line" aria-hidden="true"></i>
                <a href="/tienda/?categoria=<?= e(rawurlencode($p['category'])) ?>"><?= e($p['category']) ?></a>
            <?php endif; ?>
        </nav>

        <div class="pdp-grid">
            <div class="pdp-gallery">
                <div class="pdp-main">
                    <?php if ($off): ?><span class="tag tag-sale">-<?= $off ?>%</span><?php endif; ?>
                    <?php if ($imgs): ?>
                        <img id="mainImg" src="<?= e(image_url($imgs[0]['filename'])) ?>" alt="<?= e($p['title']) ?>" width="1600" height="1600">
                    <?php else: ?>
                        <span class="noimg">Sin foto</span>
                    <?php endif; ?>
                </div>
                <?php if (count($imgs) > 1): ?>
                    <ul class="pdp-thumbs" aria-label="Más fotos">
                        <?php foreach ($imgs as $i => $img): ?>
                            <li>
                                <button type="button" data-full="<?= e(image_url($img['filename'])) ?>" <?= $i === 0 ? 'aria-current="true"' : '' ?>
                                        aria-label="Ver foto <?= $i + 1 ?> de <?= count($imgs) ?>">
                                    <img src="<?= e(image_url($img['thumb'])) ?>" alt="" loading="lazy" width="120" height="120">
                                </button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <div class="pdp-info">
                <p class="product-brand"><?= e(CONDITIONS[$p['item_condition']] ?? '') ?><?= $p['category'] !== '' ? ', ' . e(mb_strtolower($p['category'], 'UTF-8')) : '' ?></p>
                <h1><?= e($p['title']) ?></h1>
                <p class="price pdp-price">
                    <span class="price-now"><?= money((int)$p['price']) ?></span>
                    <?php if ($off): ?><s class="price-was"><span class="sr-only">Antes </span><?= money((int)$p['old_price']) ?></s><?php endif; ?>
                </p>
                <p class="stock-note<?= $out ? ' is-out' : ($stock <= 3 ? ' is-few' : '') ?>"><?= e(stock_label($stock)) ?></p>

                <div class="pdp-buy">
                    <?php if (!$out && checkout_enabled()): $maxQty = min($stock, 10); ?>
                        <form method="get" action="/tienda/comprar.php">
                            <input type="hidden" name="p" value="<?= e($p['slug']) ?>">
                            <?php if ($maxQty > 1): ?>
                                <div class="field qty">
                                    <label for="cantidad">Cantidad</label>
                                    <select id="cantidad" name="cantidad">
                                        <?php for ($i = 1; $i <= $maxQty; $i++): ?><option value="<?= $i ?>"><?= $i ?></option><?php endfor; ?>
                                    </select>
                                </div>
                            <?php endif; ?>
                            <button type="submit" class="btn btn-primary btn-lg btn-block"><?= mp_enabled() && transfer_enabled() ? 'Comprar' : (mp_enabled() ? 'Comprar con Mercado Pago' : 'Comprar por transferencia') ?></button>
                        </form>
                        <a class="btn btn-outline btn-lg btn-block" href="<?= e(wa_link('¡Hola Only Comp! Tengo una consulta sobre ' . $p['title'] . '. ' . $url)) ?>" target="_blank" rel="noopener">
                            <i class="ri-whatsapp-line"></i> Consultar por WhatsApp
                        </a>
                    <?php else: ?>
                        <a class="btn btn-wa btn-lg btn-block" href="<?= e(wa_link($waText)) ?>" target="_blank" rel="noopener">
                            <i class="ri-whatsapp-line"></i> <?= $out ? 'Avisame cuando vuelva' : 'Comprar por WhatsApp' ?>
                        </a>
                    <?php endif; ?>
                </div>

                <?php if ($specs): ?>
                    <dl class="spec pdp-spec">
                        <?php foreach ($specs as [$label, $value]): ?>
                            <div><dt><?= e($label) ?></dt><dd><?= e($value) ?></dd></div>
                        <?php endforeach; ?>
                    </dl>
                <?php endif; ?>

                <ul class="pdp-facts">
                    <?php if (mp_enabled()): ?><li><i class="ri-bank-card-line" aria-hidden="true"></i> Pagá con tarjeta, débito, dinero en cuenta o efectivo con Mercado Pago</li><?php endif; ?>
                    <?php if (transfer_enabled()): ?><li><i class="ri-bank-line" aria-hidden="true"></i> O por transferencia bancaria, con envío gratis</li><?php endif; ?>
                    <li><i class="ri-truck-line" aria-hidden="true"></i> Envío a domicilio, coordinado por WhatsApp</li>
                    <li><i class="ri-shield-check-line" aria-hidden="true"></i> Revisado y probado en nuestro taller, con 3 meses de garantía</li>
                </ul>

                <?php if ($p['description'] !== ''): ?>
                    <div class="pdp-desc">
                        <h2>Descripción</h2>
                        <p><?= nl2br(e($p['description'])) ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>
<?php store_footer();
