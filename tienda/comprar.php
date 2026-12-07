<?php
/** Checkout: datos del comprador → orden pendiente → Mercado Pago o datos para transferir. */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/mercadopago.php';
require __DIR__ . '/../includes/store_layout.php';

header('X-Robots-Tag: noindex');

$slug = (string)($_GET['p'] ?? $_POST['p'] ?? '');
$s = db()->prepare("SELECT * FROM products WHERE slug = ? AND status = 'publicado'");
$s->execute([$slug]);
$p = $s->fetch();

$payOptions = checkout_pay_options();
if (!$p || !$payOptions) {
    redirect($p ? product_url($p) : '/tienda/');
}

$stock = (int)$p['stock'];
$maxQty = min($stock, 10);
$cover = covers_for([$p['id']])[$p['id']] ?? null;

$form = [
    'quantity'    => (string)max(1, min(max($maxQty, 1), (int)($_GET['cantidad'] ?? 1))),
    'buyer_name'  => '',
    'buyer_phone' => '',
    'buyer_email' => '',
    'ship_address' => '',
    'ship_city'    => '',
    'ship_zip'     => '',
    'pay'         => (string)array_key_first($payOptions),
    'notes'       => '',
];
$errors = [];

if ($stock <= 0) {
    $errors[] = 'Este producto se quedó sin stock. Escribinos por WhatsApp y te avisamos cuando vuelva.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $stock > 0) {
    foreach ($form as $k => $_) {
        $form[$k] = trim((string)($_POST[$k] ?? ''));
    }
    // Campo trampa: los humanos no lo ven, los bots lo completan.
    if (($_POST['website'] ?? '') !== '') {
        redirect('/tienda/');
    }

    $qty = filter_var($form['quantity'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $maxQty]]);
    if ($qty === false) {
        $errors[] = "Elegí una cantidad entre 1 y $maxQty.";
    }
    $nameLen = mb_strlen($form['buyer_name']);
    if ($nameLen < 2 || $nameLen > 80) {
        $errors[] = 'Ingresá tu nombre y apellido.';
    }
    $digits = preg_replace('/\D/', '', $form['buyer_phone']);
    if (strlen($digits) < 8 || strlen($digits) > 15) {
        $errors[] = 'Ingresá un celular válido (con código de área), así coordinamos la entrega.';
    }
    if ($form['buyer_email'] !== '' && (!filter_var($form['buyer_email'], FILTER_VALIDATE_EMAIL) || mb_strlen($form['buyer_email']) > 120)) {
        $errors[] = 'El email no es válido. Si no querés dejarlo, dejá el campo vacío.';
    }
    $addrLen = mb_strlen($form['ship_address']);
    if ($addrLen < 4 || $addrLen > 150 || !preg_match('/\d/', $form['ship_address'])) {
        $errors[] = 'Ingresá la dirección de envío con calle y número.';
    }
    $cityLen = mb_strlen($form['ship_city']);
    if ($cityLen < 2 || $cityLen > 80) {
        $errors[] = 'Ingresá la localidad.';
    }
    if (!preg_match('/^[A-Za-z]?\d{4}[A-Za-z]{0,3}$/', str_replace(' ', '', $form['ship_zip']))) {
        $errors[] = 'Ingresá el código postal (por ejemplo 1770).';
    }
    if (!isset($payOptions[$form['pay']])) {
        $errors[] = 'Elegí cómo querés pagar.';
    }
    if (mb_strlen($form['notes']) > 500) {
        $errors[] = 'El comentario es demasiado largo (máx. 500 caracteres).';
    }

    if (!$errors) {
        $total = (int)$p['price'] * $qty;
        $order = [
            'ref'        => bin2hex(random_bytes(10)),
            'product_id' => $p['id'],
            'quantity'   => $qty,
            'unit_price' => (int)$p['price'],
            'buyer_name'  => $form['buyer_name'],
            'buyer_email' => $form['buyer_email'],
        ];
        $now = now();
        db()->prepare('
            INSERT INTO orders (ref, product_id, product_title, unit_price, unit_cost, quantity, total, buyer_name, buyer_phone,
                                buyer_email, delivery, ship_address, ship_city, ship_zip, notes, status, payment_method, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'envio\', ?, ?, ?, ?, \'pendiente\', ?, ?, ?)
        ')->execute([
            $order['ref'], $p['id'], $p['title'], $order['unit_price'], $p['cost'], $qty, $total, $form['buyer_name'],
            $form['buyer_phone'], $form['buyer_email'] !== '' ? $form['buyer_email'] : null,
            $form['ship_address'], $form['ship_city'], strtoupper(str_replace(' ', '', $form['ship_zip'])), $form['notes'], $form['pay'], $now, $now,
        ]);
        $order['id'] = (int)db()->lastInsertId();

        if ($form['pay'] === 'transferencia') {
            $s = db()->prepare('SELECT * FROM orders WHERE id = ?');
            $s->execute([$order['id']]);
            transfer_notify_new($s->fetch());
            redirect('/tienda/pago.php?external_reference=' . $order['ref']);
        }

        $payUrl = mp_create_preference($order, $p, $cover ? image_url($cover['filename']) : null);
        if ($payUrl) {
            redirect($payUrl);
        }
        db()->prepare("UPDATE orders SET status = 'cancelado', notes = notes || ' [no se pudo crear el pago]' WHERE id = ?")
            ->execute([$order['id']]);
        $errors[] = 'No pudimos conectar con Mercado Pago. Probá de nuevo en unos minutos o escribinos por WhatsApp.';
    }
}

store_header(['title' => 'Comprar: ' . $p['title'] . ' · Only Comp', 'noindex' => true]);
?>
<section class="pdp checkout">
    <div class="container">
        <nav class="crumbs" aria-label="Ruta">
            <a href="/tienda/">Tienda</a>
            <i class="ri-arrow-right-s-line" aria-hidden="true"></i>
            <a href="<?= e(product_url($p)) ?>"><?= e($p['title']) ?></a>
            <i class="ri-arrow-right-s-line" aria-hidden="true"></i>
            <span>Comprar</span>
        </nav>

        <div class="co-grid">
            <form method="post" class="co-form" novalidate>
                <h1>Tus datos</h1>
                <p class="co-lead">Los usamos solo para coordinar la entrega.</p>

                <?php if ($errors): ?>
                    <div class="store-alert is-error" role="alert">
                        <ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>

                <input type="hidden" name="p" value="<?= e($p['slug']) ?>">
                <div class="hp" aria-hidden="true"><label>No completar <input name="website" tabindex="-1" autocomplete="off"></label></div>

                <div class="form">
                    <div class="field field-full">
                        <label for="buyer_name">Nombre y apellido</label>
                        <input id="buyer_name" name="buyer_name" required maxlength="80" autocomplete="name" value="<?= e($form['buyer_name']) ?>">
                    </div>
                    <div class="field<?= $maxQty > 1 ? '' : ' field-full' ?>">
                        <label for="buyer_phone">Celular o WhatsApp</label>
                        <input id="buyer_phone" name="buyer_phone" type="tel" required autocomplete="tel" inputmode="tel"
                               placeholder="11 2345-6789" value="<?= e($form['buyer_phone']) ?>">
                    </div>
                    <div class="field<?= $maxQty > 1 ? '' : ' field-full' ?>">
                        <label for="buyer_email">Email <small>(opcional, para la confirmación)</small></label>
                        <input id="buyer_email" name="buyer_email" type="email" autocomplete="email" maxlength="120"
                               placeholder="tu@email.com" value="<?= e($form['buyer_email']) ?>">
                    </div>
                    <?php if ($maxQty > 1): ?>
                        <div class="field">
                            <label for="quantity">Cantidad</label>
                            <select id="quantity" name="quantity">
                                <?php for ($i = 1; $i <= $maxQty; $i++): ?>
                                    <option value="<?= $i ?>" <?= (int)$form['quantity'] === $i ? 'selected' : '' ?>><?= $i ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                    <?php else: ?>
                        <input type="hidden" name="quantity" value="1">
                    <?php endif; ?>

                    <div class="co-section field-full">
                        <h2>Dirección de envío</h2>
                        <p><?= isset($payOptions['transferencia'])
                            ? 'Te escribimos por WhatsApp para coordinar el día. Pagando con transferencia, el envío es gratis.'
                            : 'Te escribimos por WhatsApp para coordinar el envío.' ?></p>
                    </div>
                    <div class="field field-full">
                        <label for="ship_address">Calle y número <small>(piso y depto. si corresponde)</small></label>
                        <input id="ship_address" name="ship_address" required maxlength="150" autocomplete="street-address"
                               placeholder="Av. Ejemplo 1234, 2.º B" value="<?= e($form['ship_address']) ?>">
                    </div>
                    <div class="field">
                        <label for="ship_city">Localidad</label>
                        <input id="ship_city" name="ship_city" required maxlength="80" autocomplete="address-level2" value="<?= e($form['ship_city']) ?>">
                    </div>
                    <div class="field">
                        <label for="ship_zip">Código postal</label>
                        <input id="ship_zip" name="ship_zip" required maxlength="8" autocomplete="postal-code" placeholder="1770" value="<?= e($form['ship_zip']) ?>">
                    </div>

                    <fieldset class="co-delivery field-full">
                        <legend class="co-section"><h2>Forma de pago</h2></legend>
                        <?php foreach ($payOptions as $k => [$label, $detail]): ?>
                            <label class="co-option">
                                <input type="radio" name="pay" value="<?= e($k) ?>" <?= $form['pay'] === $k ? 'checked' : '' ?>>
                                <span><strong><?= e($label) ?></strong> <small><?= e($detail) ?></small></span>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>

                    <div class="field field-full">
                        <label for="notes">Comentario <small>(opcional: horarios, referencias para encontrar la casa)</small></label>
                        <textarea id="notes" name="notes" rows="3" maxlength="500"><?= e($form['notes']) ?></textarea>
                    </div>

                    <div class="field-full">
                        <button type="submit" class="btn btn-primary btn-lg btn-block" data-label-mercadopago="Ir a pagar con Mercado Pago"
                                data-label-transferencia="Confirmar y ver datos para transferir" <?= $stock <= 0 ? 'disabled' : '' ?>><?= $form['pay'] === 'transferencia' ? 'Confirmar y ver datos para transferir' : 'Ir a pagar con Mercado Pago' ?></button>
                    </div>
                </div>
                <?php if (isset($payOptions['mercadopago'])): ?>
                    <p class="co-secure"><i class="ri-lock-line" aria-hidden="true"></i> Si pagás con Mercado Pago, nosotros no vemos ni guardamos los datos de tu tarjeta.</p>
                <?php endif; ?>
                <?php if (isset($payOptions['mercadopago']) && mp_is_test()): ?>
                    <p class="store-alert is-warn">Modo de prueba: los pagos no son reales.</p>
                <?php endif; ?>
            </form>

            <aside class="co-summary">
                <h2>Resumen</h2>
                <div class="co-item">
                    <?php if ($cover): ?><img src="<?= e(image_url($cover['thumb'])) ?>" alt="" width="88" height="88"><?php endif; ?>
                    <div>
                        <strong><?= e($p['title']) ?></strong>
                        <span><?= e(CONDITIONS[$p['item_condition']] ?? '') ?>, <?= money((int)$p['price']) ?> c/u</span>
                    </div>
                </div>
                <dl class="co-total">
                    <div><dt>Total</dt><dd id="coTotal" data-unit="<?= (int)$p['price'] ?>"><?= money((int)$p['price'] * (int)$form['quantity']) ?></dd></div>
                </dl>
                <p class="co-help">¿Dudas antes de comprar? <a href="<?= e(wa_link('¡Hola Only Comp! Tengo una consulta sobre ' . $p['title'])) ?>" target="_blank" rel="noopener">Escribinos por WhatsApp</a>.</p>
            </aside>
        </div>
    </div>
</section>
<?php store_footer();
