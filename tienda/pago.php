<?php
/** Vuelta desde Mercado Pago: confirma el estado consultando la API y muestra el resultado. */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/mercadopago.php';
require __DIR__ . '/../includes/store_layout.php';

header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');

$paymentId = (string)($_GET['payment_id'] ?? $_GET['collection_id'] ?? '');
$ref = (string)($_GET['external_reference'] ?? '');

$order = null;
if (mp_enabled() && $paymentId !== '' && $paymentId !== 'null') {
    $order = mp_sync_payment($paymentId);
}
if (!$order && preg_match('/^[a-f0-9]{20}$/', $ref)) {
    $s = db()->prepare('SELECT * FROM orders WHERE ref = ?');
    $s->execute([$ref]);
    $order = $s->fetch() ?: null;
    if ($order && $order['status'] !== 'aprobado' && $order['payment_method'] !== 'transferencia' && mp_enabled()) {
        $order = mp_sync_order($order) ?? $order;
    }
}

$status = $order['status'] ?? 'desconocido';
// Compra por transferencia que todavía no se confirmó: mostrar los datos de la cuenta.
$transfer = [];
if ($order && $order['payment_method'] === 'transferencia' && $status === 'pendiente') {
    $status = 'transferir';
    $transfer = transfer_details();
}
$view = [
    'transferir' => ['Último paso: hacé la transferencia', 'Transferí el total a esta cuenta y mandanos el comprobante por WhatsApp. Confirmamos la compra cuando se acredita.', 'wait'],
    'aprobado'   => ['¡Listo, pago aprobado!', 'Gracias por tu compra. Te vamos a escribir por WhatsApp para coordinar la entrega.', 'ok'],
    'en_proceso' => ['Tu pago está en revisión', 'Mercado Pago está verificando el pago. Apenas se acredite te escribimos.', 'wait'],
    'pendiente'  => ['Falta completar el pago', 'Si elegiste pagar en efectivo, tenés que hacerlo en el local de pago. Cuando se acredite, te escribimos.', 'wait'],
    'rechazado'  => ['El pago fue rechazado', 'No se cobró nada. Podés intentarlo de nuevo con otro medio de pago.', 'bad'],
    'cancelado'  => ['El pago se canceló', 'No se cobró nada. Si querés, podés intentarlo de nuevo.', 'bad'],
][$status] ?? ['No encontramos tu compra', 'Si pagaste y ves este mensaje, escribinos por WhatsApp con el comprobante de Mercado Pago.', 'bad'];

$productSlug = null;
if ($order && $order['product_id']) {
    $s = db()->prepare('SELECT slug FROM products WHERE id = ?');
    $s->execute([$order['product_id']]);
    $productSlug = $s->fetchColumn() ?: null;
}

$waMsg = match (true) {
    $status === 'transferir' => "¡Hola Only Comp! Te mando el comprobante de la transferencia de la compra #{$order['id']} ({$order['product_title']}, "
        . money((int)$order['total']) . "). Mi nombre es {$order['buyer_name']}.",
    (bool)$order => "¡Hola Only Comp! Hice la compra #{$order['id']} ({$order['product_title']}). Mi nombre es {$order['buyer_name']}.",
    default => '¡Hola Only Comp! Hice un pago en la tienda y quería confirmarlo.',
};

store_header(['title' => $view[0] . ' · Only Comp', 'noindex' => true]);
?>
<section class="store-hero pay-result pay-<?= e($view[2]) ?>">
    <div class="container">
        <span class="pay-icon" aria-hidden="true"><i class="<?= ['ok' => 'ri-check-line', 'wait' => 'ri-time-line', 'bad' => 'ri-error-warning-line'][$view[2]] ?>"></i></span>
        <h1><?= e($view[0]) ?></h1>
        <p class="store-lead"><?= e($view[1]) ?></p>

        <?php if ($order): ?>
            <dl class="pay-summary">
                <div><dt>Compra</dt><dd>#<?= (int)$order['id'] ?></dd></div>
                <div><dt>Producto</dt><dd><?= e($order['product_title']) ?><?= $order['quantity'] > 1 ? ' × ' . (int)$order['quantity'] : '' ?></dd></div>
                <div><dt>Total</dt><dd><?= money((int)$order['total']) ?></dd></div>
                <div><dt>Envío</dt><dd><?= e(ship_line($order) ?: (DELIVERY[$order['delivery']] ?? '')) ?><?= $order['payment_method'] === 'transferencia' && $order['delivery'] === 'envio' ? ' (gratis)' : '' ?></dd></div>
            </dl>
        <?php endif; ?>

        <?php if ($transfer): ?>
            <div class="transfer-box">
                <h2>Datos para transferir</h2>
                <dl>
                    <div><dt>Monto</dt><dd><?= money((int)$order['total']) ?></dd></div>
                    <?php foreach ($transfer as $label => $value): ?>
                        <div>
                            <dt><?= e($label) ?></dt>
                            <dd><span><?= e($value) ?></span>
                                <?php if (in_array($label, ['Alias', 'CBU / CVU'], true)): ?>
                                    <button type="button" class="copy-btn" data-copy="<?= e($value) ?>" aria-label="Copiar <?= e($label) ?>"><i class="ri-file-copy-line" aria-hidden="true"></i> <span>Copiar</span></button>
                                <?php endif; ?>
                            </dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
                <p class="hint">No reservamos el equipo hasta recibir la transferencia. Si se agotó antes, te devolvemos el dinero.</p>
            </div>
        <?php elseif ($status === 'transferir'): ?>
            <p class="store-alert is-warn">Escribinos por WhatsApp y te pasamos los datos de la cuenta.</p>
        <?php endif; ?>

        <div class="hero-actions">
            <?php if ($status === 'transferir'): ?>
                <a href="<?= e(wa_link($waMsg)) ?>" class="btn btn-wa btn-lg" target="_blank" rel="noopener"><i class="ri-whatsapp-line"></i> Enviar comprobante por WhatsApp</a>
                <a href="/tienda/" class="btn btn-outline btn-lg">Volver a la tienda</a>
            <?php else: ?>
            <?php if (in_array($status, ['rechazado', 'cancelado'], true) && $productSlug): ?>
                <a href="/tienda/comprar.php?p=<?= e(rawurlencode($productSlug)) ?>&amp;cantidad=<?= (int)$order['quantity'] ?>" class="btn btn-primary btn-lg">Intentar de nuevo</a>
            <?php endif; ?>
            <a href="<?= e(wa_link($waMsg)) ?>" class="btn <?= $view[2] === 'ok' ? 'btn-wa' : 'btn-outline' ?> btn-lg" target="_blank" rel="noopener"><i class="ri-whatsapp-line"></i> Escribinos por WhatsApp</a>
            <a href="/tienda/" class="btn btn-outline btn-lg">Volver a la tienda</a>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php store_footer();
