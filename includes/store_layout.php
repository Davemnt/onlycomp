<?php
/**
 * Encabezado y pie de las páginas de la tienda: los mismos del inicio (index.html),
 * con la misma hoja de estilos (site.css) más tienda.css.
 */
declare(strict_types=1);

const ASSET_VERSION = '31';

/**
 * @param array $meta ['title','description','canonical','image','noindex','og_type','head']
 */
function store_header(array $meta): void
{
    $title = $meta['title'] ?? 'Tienda · Only Comp';
    $desc = $meta['description'] ?? 'PCs remanufacturadas, revisadas y con garantía. Comprá online o consultanos por WhatsApp. Aldo Bonzi, Buenos Aires.';
    $canonical = $meta['canonical'] ?? SITE_URL . '/tienda/';
    $image = $meta['image'] ?? SITE_URL . '/assets/images/logo-fondo.png';
    ?>
<!doctype html>
<html lang="es-AR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?></title>
    <meta name="description" content="<?= e($desc) ?>">
    <?php if (!empty($meta['noindex'])): ?><meta name="robots" content="noindex"><?php endif; ?>
    <meta name="theme-color" content="#ffffff">
    <link rel="canonical" href="<?= e($canonical) ?>">
    <meta property="og:type" content="<?= e($meta['og_type'] ?? 'website') ?>">
    <meta property="og:url" content="<?= e($canonical) ?>">
    <meta property="og:title" content="<?= e($title) ?>">
    <meta property="og:description" content="<?= e($desc) ?>">
    <meta property="og:image" content="<?= e($image) ?>">
    <meta property="og:locale" content="es_AR">
    <meta property="og:site_name" content="Only Comp">
    <meta name="twitter:card" content="summary_large_image">

    <link rel="icon" href="/assets/images/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" href="/assets/images/favicon.png">
    <link rel="apple-touch-icon" href="/assets/images/favicon.png">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Condensed:wght@400;500;600&family=IBM+Plex+Sans:wght@300;400;500;600&display=swap">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/remixicon@4.3.0/fonts/remixicon.css">
    <link rel="stylesheet" href="/assets/css/site.css?v=<?= ASSET_VERSION ?>">
    <link rel="stylesheet" href="/assets/css/tienda.css?v=<?= ASSET_VERSION ?>">
    <?= $meta['head'] ?? '' ?>
    <script defer src="/assets/js/site.js?v=<?= ASSET_VERSION ?>"></script>
    <script defer src="/assets/js/tienda.js?v=<?= ASSET_VERSION ?>"></script>
</head>

<body class="store">
    <a class="sr-only skip" href="#contenido">Saltar al contenido</a>

    <header class="header" id="header">
        <div class="container header-row">
            <a class="brand" href="/" aria-label="Only Comp, inicio">
                <img src="/assets/images/logo-only.png" alt="" width="40" height="40">
                <span>Only Comp</span>
            </a>
            <nav class="nav" id="nav" aria-label="Principal">
                <ul>
                    <li><a href="/#productos">Productos</a></li>
                    <li><a href="/tienda/" class="is-active" aria-current="page">Tienda</a></li>
                    <li><a href="/#servicios">Servicios</a></li>
                    <li><a href="/#como-comprar">Cómo comprar</a></li>
                    <li><a href="/#nosotros">Nosotros</a></li>
                    <li><a href="/#contacto">Contacto</a></li>
                </ul>
            </nav>
            <a class="btn btn-wa header-cta" href="<?= e(wa_link('¡Hola Only Comp! Quiero consultar por un producto de la tienda.')) ?>" target="_blank" rel="noopener"><i class="ri-whatsapp-line"></i> WhatsApp</a>
            <button class="nav-toggle" id="navToggle" aria-controls="nav" aria-expanded="false" aria-label="Abrir menú"><i class="ri-menu-line"></i></button>
        </div>
    </header>

    <main id="contenido">
<?php
}

function store_footer(): void
{
    ?>
    </main>

    <footer class="footer">
        <div class="container">
            <div class="footer-top">
                <div>
                    <a class="brand" href="/">
                        <img src="/assets/images/logo-only.png" alt="" width="36" height="36" loading="lazy">
                        <span>Only Comp</span>
                    </a>
                    <p class="footer-about">Tu taller informático de confianza en Buenos Aires. Equipos remanufacturados, reparación y armado de PCs a medida.</p>
                </div>
                <div>
                    <h4>Tienda</h4>
                    <ul>
                        <li><a href="/tienda/">Todos los equipos</a></li>
                        <li><a href="/tienda/garantia.php">Garantía y devoluciones</a></li>
                        <li><a href="/tienda/arrepentimiento.php">Botón de arrepentimiento</a></li>
                    </ul>
                </div>
                <div>
                    <h4>Contacto</h4>
                    <ul>
                        <li>Aldo Bonzi, La Matanza</li>
                        <li>Lunes a viernes, de 9 a 18 h</li>
                        <li>Sábados, de 9 a 14 h</li>
                        <li><a href="<?= e(wa_link('¡Hola Only Comp! Los contacto desde la tienda.')) ?>" target="_blank" rel="noopener">WhatsApp</a></li>
                    </ul>
                </div>
            </div>
            <nav class="footer-legal" aria-label="Información legal">
                <a href="/tienda/arrepentimiento.php">Botón de arrepentimiento</a>
                <a href="/tienda/garantia.php">Garantía y devoluciones</a>
                <a href="https://www.argentina.gob.ar/produccion/defensadelconsumidor/formulario" target="_blank" rel="noopener">Defensa de las y los consumidores. Para reclamos ingresá acá</a>
            </nav>
            <p class="footer-bottom">© <?= date('Y') ?> Only Comp. Todos los derechos reservados.</p>
        </div>
    </footer>

    <a class="wa-float" href="<?= e(wa_link('¡Hola Only Comp! Quiero consultar por un producto de la tienda.')) ?>" target="_blank" rel="noopener" aria-label="Escribinos por WhatsApp"><i class="ri-whatsapp-fill"></i><span>¿Consultas?</span></a>
</body>
</html>
<?php
}

/** Etiqueta de disponibilidad según el stock. */
function stock_label(int $stock): string
{
    return $stock <= 0 ? 'Sin stock' : ($stock === 1 ? 'Única unidad' : ($stock <= 3 ? "Últimas $stock" : 'Disponible'));
}

/** Porcentaje de descuento entre el precio anterior y el actual. */
function discount_pct(array $p): ?int
{
    return $p['old_price'] && (int)$p['old_price'] > (int)$p['price']
        ? (int)round(100 - (int)$p['price'] * 100 / (int)$p['old_price'])
        : null;
}
