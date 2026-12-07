<?php
/**
 * Botón de arrepentimiento (Res. 424/2020 SCI · art. 34 Ley 24.240).
 * Sin registro: el cliente completa el formulario, recibe un código y a nosotros nos llega el aviso.
 *
 * El mismo formulario se usa de dos formas:
 *  - Ventana (site.js): GET ?modal=1 devuelve solo el formulario y el envío responde JSON.
 *  - Página normal: si el navegador no tiene JavaScript, todo funciona sin la ventana.
 */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/mailer.php';
require __DIR__ . '/../includes/store_layout.php';

$isAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
$form = ['name' => '', 'order_text' => '', 'phone' => '', 'email' => '', 'kind' => '', 'motive' => '', 'received' => '', 'reason' => ''];
$errors = [];
$done = null;

/** El formulario (compartido entre la ventana y la página). */
function arr_form(array $form, array $errors, bool $modal): void
{
    ?>
    <form method="post" action="/tienda/arrepentimiento.php" class="co-form arr-form" novalidate>
        <?php if (!$modal): ?>
            <h1>Botón de arrepentimiento</h1>
        <?php endif; ?>
        <p class="arr-note"><i class="ri-information-line" aria-hidden="true"></i>
            <span>Si compraste en nuestra tienda online, podés cancelar la compra dentro de los 10 días corridos desde que la recibiste,
            sin costo y sin explicar el motivo. También podés pedir un cambio o avisarnos de una falla.</span></p>

        <div class="store-alert is-error" role="alert" data-arr-errors <?= $errors ? '' : 'hidden' ?>>
            <ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
        </div>

        <div class="hp" aria-hidden="true"><label>No completar <input name="website" tabindex="-1" autocomplete="off"></label></div>

        <div class="form">
            <div class="field">
                <label for="arr_name">Nombre y apellido</label>
                <input id="arr_name" name="name" required maxlength="80" autocomplete="name" value="<?= e($form['name']) ?>">
            </div>
            <div class="field">
                <label for="arr_order">Número de compra <small>(si lo tenés)</small></label>
                <input id="arr_order" name="order_text" maxlength="60" placeholder="Ej.: 12" value="<?= e($form['order_text']) ?>">
            </div>
            <div class="field">
                <label for="arr_email">Email de la compra</label>
                <input id="arr_email" name="email" type="email" maxlength="120" autocomplete="email" value="<?= e($form['email']) ?>">
            </div>
            <div class="field">
                <label for="arr_phone">Celular o WhatsApp</label>
                <input id="arr_phone" name="phone" type="tel" autocomplete="tel" inputmode="tel" placeholder="11 2345-6789" value="<?= e($form['phone']) ?>">
            </div>
            <div class="field">
                <label for="arr_kind">Tipo de solicitud</label>
                <select id="arr_kind" name="kind" required>
                    <option value="">Elegí una opción</option>
                    <?php foreach (WITHDRAWAL_KINDS as $k => $label): ?>
                        <option value="<?= e($k) ?>" <?= $form['kind'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="arr_motive">Motivo <small>(opcional)</small></label>
                <select id="arr_motive" name="motive">
                    <option value="">Elegí una opción</option>
                    <?php foreach (WITHDRAWAL_MOTIVES as $k => $label): ?>
                        <option value="<?= e($k) ?>" <?= $form['motive'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <fieldset class="field field-full arr-received">
                <legend>¿Recibiste el pedido?</legend>
                <label><input type="radio" name="received" value="si" <?= $form['received'] === 'si' ? 'checked' : '' ?>> Sí</label>
                <label><input type="radio" name="received" value="no" <?= $form['received'] === 'no' ? 'checked' : '' ?>> No</label>
            </fieldset>
            <div class="field field-full">
                <label for="arr_reason">¿Qué pasó con tu pedido? <small>(opcional)</small></label>
                <textarea id="arr_reason" name="reason" rows="3" maxlength="1000"><?= e($form['reason']) ?></textarea>
            </div>
            <div class="field-full">
                <button type="submit" class="btn btn-primary btn-lg btn-block">Enviar solicitud</button>
            </div>
        </div>
    </form>
    <?php
}

// Ventana: solo el formulario.
if (($_GET['modal'] ?? '') === '1') {
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    arr_form($form, [], true);
    exit;
}

// Confirmación (después de enviar): solo muestra el código y la fecha.
$code = (string)($_GET['codigo'] ?? '');
if (preg_match('/^ARR-\d+-[A-F0-9]{4}$/', $code)) {
    $s = db()->prepare('SELECT code, created_at FROM withdrawals WHERE code = ?');
    $s->execute([$code]);
    $done = $s->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($form as $k => $_) {
        $form[$k] = trim((string)($_POST[$k] ?? ''));
    }
    if (($_POST['website'] ?? '') !== '') { // campo trampa para bots
        if ($isAjax) {
            json_out(['ok' => false, 'errors' => ['No pudimos enviar la solicitud.']]);
        }
        redirect('/tienda/arrepentimiento.php');
    }
    $ipHash = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . env('ADMIN_USER', 'oc'));
    $recent = db()->prepare("SELECT COUNT(*) FROM withdrawals WHERE ip_hash = ? AND created_at > ?");
    $recent->execute([$ipHash, date('Y-m-d H:i:s', time() - 3600)]);

    $len = mb_strlen($form['name']);
    if ($len < 2 || $len > 80) {
        $errors[] = 'Ingresá tu nombre y apellido.';
    }
    $digits = preg_replace('/\D/', '', $form['phone']);
    if ($form['phone'] !== '' && (strlen($digits) < 8 || strlen($digits) > 15)) {
        $errors[] = 'El celular no parece válido (poné el código de área).';
    }
    if ($form['email'] !== '' && (!filter_var($form['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($form['email']) > 120)) {
        $errors[] = 'El email no es válido.';
    }
    if ($form['phone'] === '' && $form['email'] === '') {
        $errors[] = 'Dejanos un email o un celular para poder contactarte.';
    }
    if (!isset(WITHDRAWAL_KINDS[$form['kind']])) {
        $errors[] = 'Elegí el tipo de solicitud.';
    }
    if ($form['motive'] !== '' && !isset(WITHDRAWAL_MOTIVES[$form['motive']])) {
        $form['motive'] = '';
    }
    if (!in_array($form['received'], ['si', 'no'], true)) {
        $errors[] = 'Indicá si recibiste el pedido.';
    }
    if (mb_strlen($form['order_text']) > 60 || mb_strlen($form['reason']) > 1000) {
        $errors[] = 'Algún campo es demasiado largo.';
    }
    if ((int)$recent->fetchColumn() >= 3) {
        $errors[] = 'Ya recibimos varias solicitudes desde tu conexión. Si necesitás algo más, escribinos por WhatsApp.';
    }

    if (!$errors) {
        // Si escribió el número de compra (#12, 12, "compra 12"), lo vinculamos con la venta.
        $orderId = null;
        if (preg_match('/\d+/', $form['order_text'], $m)) {
            $s = db()->prepare('SELECT id FROM orders WHERE id = ?');
            $s->execute([(int)$m[0]]);
            $orderId = $s->fetchColumn() ?: null;
        }
        $pdo = db();
        $pdo->prepare('
            INSERT INTO withdrawals (code, order_text, order_id, name, phone, email, kind, motive, received, reason, ip_hash, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ')->execute([
            'tmp-' . bin2hex(random_bytes(8)), $form['order_text'], $orderId, $form['name'], $form['phone'],
            $form['email'], $form['kind'], $form['motive'], $form['received'], $form['reason'], $ipHash, now(),
        ]);
        $id = (int)$pdo->lastInsertId();
        $newCode = sprintf('ARR-%d-%s', $id, strtoupper(bin2hex(random_bytes(2))));
        $pdo->prepare('UPDATE withdrawals SET code = ? WHERE id = ?')->execute([$newCode, $id]);

        $kindLabel = WITHDRAWAL_KINDS[$form['kind']];
        $lines = [
            "Código: $newCode",
            'Fecha: ' . date('d/m/Y H:i'),
            "Tipo: $kindLabel",
            'Motivo: ' . (WITHDRAWAL_MOTIVES[$form['motive']] ?? '-'),
            '¿Recibió el pedido?: ' . ($form['received'] === 'si' ? 'Sí' : 'No'),
            "Nombre: {$form['name']}",
            'Compra: ' . ($form['order_text'] !== '' ? $form['order_text'] : '(no la indicó)') . ($orderId ? " → venta #$orderId" : ''),
            'Celular: ' . ($form['phone'] !== '' ? $form['phone'] : '-'),
            'Email: ' . ($form['email'] !== '' ? $form['email'] : '-'),
            'Qué pasó: ' . ($form['reason'] !== '' ? $form['reason'] : '-'),
        ];
        send_mail(admin_email(), "Botón de arrepentimiento: $newCode ($kindLabel)", "Llegó una solicitud desde el botón de arrepentimiento.\n\n"
            . implode("\n", $lines) . "\n\nLa ves en el panel: " . SITE_URL . '/admin/arrepentimientos.php', $form['email'] ?: null);
        if ($form['email'] !== '') {
            send_mail($form['email'], "Recibimos tu solicitud ($newCode)",
                "Hola {$form['name']}:\n\nRecibimos tu solicitud: " . mb_strtolower($kindLabel) . ". Tu código de seguimiento es $newCode.\n\n"
                . "Te vamos a contactar dentro de las 24 horas hábiles para coordinar los pasos a seguir.\n\n"
                . "Only Comp · Aldo Bonzi, La Matanza\nWhatsApp: +" . WA_NUMBER);
        }
        if ($isAjax) {
            json_out(['ok' => true, 'code' => $newCode,
                      'wa' => wa_link('¡Hola Only Comp! Envié una solicitud desde el botón de arrepentimiento, código ' . $newCode)]);
        }
        redirect('/tienda/arrepentimiento.php?codigo=' . rawurlencode($newCode));
    }
    if ($isAjax) {
        json_out(['ok' => false, 'errors' => $errors]);
    }
}

function json_out(array $data): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

store_header([
    'title'       => 'Botón de arrepentimiento · Only Comp',
    'description' => 'Cancelá tu compra online dentro de los 10 días, sin registrarte y sin costo.',
    'canonical'   => SITE_URL . '/tienda/arrepentimiento.php',
]);
?>
<section class="pdp checkout legal-page">
    <div class="container">
        <?php if ($done): ?>
            <div class="pay-result pay-ok">
                <span class="pay-icon" aria-hidden="true"><i class="ri-check-line"></i></span>
                <h1>Recibimos tu solicitud</h1>
                <p class="store-lead">Tu código de seguimiento es <strong class="legal-code"><?= e($done['code']) ?></strong>. Guardalo por cualquier consulta.</p>
                <p>Te contactamos dentro de las 24 horas hábiles para coordinar los pasos a seguir.</p>
                <div class="hero-actions">
                    <a href="<?= e(wa_link('¡Hola Only Comp! Envié una solicitud desde el botón de arrepentimiento, código ' . $done['code'])) ?>" class="btn btn-wa btn-lg" target="_blank" rel="noopener"><i class="ri-whatsapp-line"></i> Escribinos por WhatsApp</a>
                    <a href="/tienda/" class="btn btn-outline btn-lg">Volver a la tienda</a>
                </div>
            </div>
        <?php else: ?>
            <div class="arr-page">
                <?php arr_form($form, $errors, false); ?>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php store_footer();
