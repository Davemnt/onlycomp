<?php
/**
 * Garantía, cambios y devoluciones de la tienda.
 * El plazo (3 meses) es el que figura en el sitio. Las condiciones de cobertura son un texto base:
 * revisalo con el cliente y ajustalo a su política real.
 */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/store_layout.php';

store_header([
    'title'       => 'Garantía y devoluciones · Only Comp',
    'description' => 'Garantía de los equipos, devoluciones y botón de arrepentimiento de la tienda Only Comp.',
    'canonical'   => SITE_URL . '/tienda/garantia.php',
]);
?>
<section class="pdp legal-page">
    <div class="container legal-text">
        <h1>Garantía y devoluciones</h1>
        <p class="store-lead">Cada equipo que vendemos pasa por nuestro taller: lo revisamos y lo probamos antes de publicarlo. Si algo no anda como corresponde, lo resolvemos.</p>

        <h2>Garantía</h2>
        <p>Todos los equipos y las reparaciones tienen <strong>3 meses de garantía</strong> desde que los recibís.</p>
        <p>La garantía cubre fallas de funcionamiento. No cubre golpes, líquidos, mal uso, desgaste normal ni equipos abiertos o reparados por otra persona.</p>
        <p>Para usarla, escribinos por WhatsApp con tu número de compra. Revisamos el equipo en el taller y, según el caso, lo reparamos, lo cambiamos por otro igual o te devolvemos el dinero.</p>

        <h2>Arrepentimiento: 10 días para cancelar la compra</h2>
        <p><a class="btn btn-primary btn-lg" href="/tienda/arrepentimiento.php">Ir al botón de arrepentimiento</a></p>

        <h2>Contacto</h2>
        <p>Only Comp, Aldo Bonzi, La Matanza, Buenos Aires.<br>
            Lunes a viernes, de 9 a 18 h. Sábados, de 9 a 14 h.<br>
            WhatsApp: <a href="<?= e(wa_link('¡Hola Only Comp! Tengo una consulta sobre la garantía de una compra.')) ?>" target="_blank" rel="noopener">+<?= e(WA_NUMBER) ?></a></p>
        <p class="legal-note">Defensa de las y los consumidores. Para reclamos <a href="https://www.argentina.gob.ar/produccion/defensadelconsumidor/formulario" target="_blank" rel="noopener">ingresá acá</a>.</p>
    </div>
</section>
<?php store_footer();
