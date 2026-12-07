<?php
/** Ventas cobradas con Mercado Pago. */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/mercadopago.php';
require __DIR__ . '/../includes/admin_layout.php';

require_admin();
$pdo = db();

// ---- Acciones ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($err = csrf_check()) {
        flash('error', $err);
    } elseif (($_POST['accion'] ?? '') === 'registrar') {
        // ---- Venta manual (local, WhatsApp, transferencia) ----
        $s = $pdo->prepare('SELECT * FROM products WHERE id = ?');
        $s->execute([(int)($_POST['product_id'] ?? 0)]);
        $prod = $s->fetch();
        $qty = filter_var($_POST['quantity'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 999]]);
        $price = filter_var($_POST['unit_price'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $method = (string)($_POST['payment_method'] ?? '');
        $date = (string)($_POST['date'] ?? '');
        $dt = DateTime::createFromFormat('!Y-m-d', $date);
        $problems = [];
        if (!$prod) $problems[] = 'elegí un producto';
        if ($qty === false) $problems[] = 'la cantidad no es válida';
        if ($price === false) $problems[] = 'el precio no es válido';
        if (!in_array($method, MANUAL_PAYMENT_METHODS, true)) $problems[] = 'elegí el medio de pago';
        if (!$dt || $dt > new DateTime('tomorrow')) $problems[] = 'la fecha no es válida';
        if ($problems) {
            flash('error', 'No se registró la venta: ' . implode(', ', $problems) . '.');
        } else {
            $paidAt = $dt->format('Y-m-d') === date('Y-m-d') ? now() : $dt->format('Y-m-d 12:00:00');
            $total = $price * $qty;
            $buyer = mb_substr(trim((string)($_POST['buyer_name'] ?? '')), 0, 80);
            $pdo->beginTransaction();
            $pdo->prepare("
                INSERT INTO orders (ref, product_id, product_title, unit_price, unit_cost, quantity, total, net_amount,
                    buyer_name, buyer_phone, delivery, notes, status, payment_method, manual, stock_applied,
                    paid_at, delivered_at, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'retiro', '', 'aprobado', ?, 1, 1, ?, ?, ?, ?)
            ")->execute([
                bin2hex(random_bytes(10)), $prod['id'], $prod['title'], $price, $prod['cost'], $qty, $total, $total,
                $buyer !== '' ? $buyer : 'Venta en el local', trim((string)($_POST['buyer_phone'] ?? '')),
                $method, $paidAt, isset($_POST['delivered']) ? $paidAt : null, $paidAt, now(),
            ]);
            $pdo->prepare('UPDATE products SET stock = MAX(0, stock - ?), updated_at = ? WHERE id = ?')
                ->execute([$qty, now(), $prod['id']]);
            $pdo->commit();
            flash('success', 'Venta registrada: ' . $prod['title'] . ($qty > 1 ? " × $qty" : '') . ' por ' . money($total) . '. Se descontó del stock.');
        }
    } elseif (($_POST['accion'] ?? '') === 'probar-mp') {
        $check = mp_check_account();
        flash($check['ok'] ? 'success' : 'error', $check['message']);
    } else {
        $s = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
        $s->execute([(int)($_POST['id'] ?? 0)]);
        $order = $s->fetch();
        if (!$order) {
            flash('error', 'La venta no existe.');
        } elseif (($_POST['accion'] ?? '') === 'entregado') {
            $pdo->prepare('UPDATE orders SET delivered_at = ?, updated_at = ? WHERE id = ?')
                ->execute([$order['delivered_at'] ? null : now(), now(), $order['id']]);
            flash('success', 'Venta #' . $order['id'] . ($order['delivered_at'] ? ' marcada como pendiente de entrega.' : ' marcada como entregada.'));
        } elseif (($_POST['accion'] ?? '') === 'eliminar' && $order['manual']) {
            $pdo->beginTransaction();
            if ($order['stock_applied'] && $order['product_id']) {
                $pdo->prepare('UPDATE products SET stock = stock + ?, updated_at = ? WHERE id = ?')
                    ->execute([$order['quantity'], now(), $order['product_id']]);
            }
            $pdo->prepare('DELETE FROM orders WHERE id = ?')->execute([$order['id']]);
            $pdo->commit();
            flash('success', 'Venta #' . $order['id'] . ' eliminada. El stock se repuso.');
        } elseif (($_POST['accion'] ?? '') === 'confirmar-transferencia') {
            $stockNow = $order['product_id'] ? (int)$pdo->query('SELECT stock FROM products WHERE id = ' . (int)$order['product_id'])->fetchColumn() : null;
            if (transfer_confirm($order)) {
                flash('success', 'Venta #' . $order['id'] . ' pagada: se descontó el stock.'
                    . ($stockNow !== null && $stockNow < (int)$order['quantity'] ? ' Ojo: no había stock suficiente; revisá el producto.' : ''));
            } else {
                flash('error', 'La venta #' . $order['id'] . ' no estaba esperando una transferencia.');
            }
        } elseif (($_POST['accion'] ?? '') === 'cancelar' && $order['payment_method'] === 'transferencia' && $order['status'] === 'pendiente') {
            $pdo->prepare("UPDATE orders SET status = 'cancelado', updated_at = ? WHERE id = ?")->execute([now(), $order['id']]);
            flash('success', 'Venta #' . $order['id'] . ' cancelada.');
        } elseif (($_POST['accion'] ?? '') === 'actualizar') {
            $new = mp_sync_order($order);
            flash($new ? 'success' : 'error', $new
                ? 'Venta #' . $order['id'] . ': ' . (ORDER_STATUSES[$new['status']] ?? $new['status']) . '.'
                : 'Mercado Pago todavía no registra ningún pago para la venta #' . $order['id'] . '.');
        }
    }
    redirect('/admin/ventas.php' . (isset($_GET['ver']) ? '?ver=' . rawurlencode((string)$_GET['ver']) : ''));
}

// ---- Listado ----
$views = [
    'por-entregar' => ['Por entregar', "status = 'aprobado' AND delivered_at IS NULL"],
    'pagadas'      => ['Pagadas', "status = 'aprobado'"],
    'pendientes'   => ['Sin pagar', "status IN ('pendiente', 'en_proceso')"],
    'todas'        => ['Todas', '1 = 1'],
];
$ver = (string)($_GET['ver'] ?? 'por-entregar');
if (!isset($views[$ver])) {
    $ver = 'por-entregar';
}
$orders = $pdo->query("SELECT * FROM orders WHERE {$views[$ver][1]} ORDER BY created_at DESC, id DESC LIMIT 300")->fetchAll();
$counts = [];
foreach ($views as $k => [, $where]) {
    $counts[$k] = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE $where")->fetchColumn();
}
$month = $pdo->query("
    SELECT COUNT(*) AS n, COALESCE(SUM(total), 0) AS total FROM orders
    WHERE status = 'aprobado' AND paid_at >= '" . date('Y-m-01') . "'
")->fetch();

admin_header('Ventas', 'ventas');
?>
<div class="page-head">
  <div>
    <p class="eyebrow">Mercado Pago<?= mp_enabled() && mp_is_test() ? ' · modo prueba' : '' ?></p>
    <h1>Ventas</h1>
  </div>
</div>

<?php $allProducts = $pdo->query('SELECT id, title, price, stock FROM products ORDER BY title')->fetchAll(); ?>
<details class="panel manual-sale" <?= isset($_GET['registrar']) ? 'open' : '' ?>>
  <summary><strong>+ Registrar una venta en el local</strong>
    <span class="hint">Efectivo, transferencia o WhatsApp: así tus números incluyen todo lo que vendés.</span></summary>
  <?php if (!$allProducts): ?>
    <p class="muted">Primero cargá productos en <a href="/admin/producto.php">Nueva publicación</a>.</p>
  <?php else: ?>
    <form method="post" class="manual-grid" id="manualSale">
      <?= csrf_field() ?>
      <input type="hidden" name="accion" value="registrar">
      <div class="field span-2">
        <label for="ms_product">Producto</label>
        <select id="ms_product" name="product_id" required>
          <option value="">Elegí…</option>
          <?php foreach ($allProducts as $ap): ?>
            <option value="<?= (int)$ap['id'] ?>" data-price="<?= (int)$ap['price'] ?>">
              <?= e($ap['title']) ?> · <?= money((int)$ap['price']) ?> · stock <?= (int)$ap['stock'] ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="ms_qty">Cantidad</label>
        <input id="ms_qty" name="quantity" type="number" min="1" step="1" value="1" required>
      </div>
      <div class="field">
        <label for="ms_price">Precio c/u ($)</label>
        <input id="ms_price" name="unit_price" type="number" min="0" step="1" required>
      </div>
      <div class="field">
        <label for="ms_method">Medio de pago</label>
        <select id="ms_method" name="payment_method">
          <?php foreach (MANUAL_PAYMENT_METHODS as $m): ?>
            <option value="<?= e($m) ?>"><?= e(PAYMENT_METHODS[$m]) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="ms_date">Fecha</label>
        <input id="ms_date" name="date" type="date" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required>
      </div>
      <div class="field">
        <label for="ms_buyer">Cliente <span class="opt">opcional</span></label>
        <input id="ms_buyer" name="buyer_name" maxlength="80">
      </div>
      <div class="field">
        <label for="ms_phone">Celular <span class="opt">opcional</span></label>
        <input id="ms_phone" name="buyer_phone" type="tel" maxlength="20">
      </div>
      <label class="check"><input type="checkbox" name="delivered" checked> Ya lo entregué</label>
      <div class="manual-total"><span class="hint">Total</span> <strong id="ms_total">$0</strong></div>
      <button type="submit" class="btn btn-accent">Registrar venta</button>
    </form>
  <?php endif; ?>
</details>

<?php
$mpChecks = [
    ['Access Token', mp_enabled(), mp_enabled() ? (mp_is_test() ? 'Cargado · modo de prueba (los pagos no son reales)' : 'Cargado · producción') : 'Falta MP_ACCESS_TOKEN en el .env'],
    ['Avisos de pago (webhook)', env('MP_WEBHOOK_SECRET') !== '', env('MP_WEBHOOK_SECRET') !== '' ? 'Clave secreta cargada: los avisos se verifican' : 'Opcional: falta MP_WEBHOOK_SECRET (los pagos igual se confirman con Mercado Pago)'],
    ['Transferencia bancaria', transfer_enabled(), transfer_enabled() ? 'Activa: ' . implode(' · ', array_slice(transfer_details(), 0, 2)) : 'Opcional: para ofrecerla, cargá TRANSFER_ALIAS o TRANSFER_CBU en el .env'],
    ['Sitio con HTTPS', is_public_https(), is_public_https() ? 'Mercado Pago puede avisar al sitio cuando se acredita un pago' : 'En esta dirección Mercado Pago no puede avisar al sitio: usá ↻ Actualizar en cada venta'],
];
?>
<section class="panel mp-status" aria-label="Estado de los medios de pago">
  <div class="panel-head">
    <h2>Medios de pago</h2>
    <?php if (mp_enabled()): ?>
      <form method="post" class="inline">
        <?= csrf_field() ?>
        <input type="hidden" name="accion" value="probar-mp">
        <button type="submit" class="btn btn-ghost">Probar conexión</button>
      </form>
    <?php endif; ?>
  </div>
  <ul class="mp-checks">
    <?php foreach ($mpChecks as [$label, $ok, $detail]): ?>
      <li class="<?= $ok ? 'is-ok' : 'is-off' ?>">
        <span class="mp-dot" aria-hidden="true"></span>
        <strong><?= e($label) ?></strong>
        <span class="hint"><?= e($detail) ?></span>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php if (!checkout_enabled()): ?>
    <p class="hint">Sin Mercado Pago ni transferencia, en la tienda solo aparece el botón de WhatsApp. Cómo activarlos: TIENDA-ADMIN.md, sección 3.</p>
  <?php endif; ?>
</section>

<section class="stats" aria-label="Resumen">
  <div class="stat"><span class="stat-n warn"><?= $counts['por-entregar'] ?></span><span class="stat-l">Por entregar</span></div>
  <div class="stat"><span class="stat-n ok"><?= (int)$month['n'] ?></span><span class="stat-l">Ventas este mes</span></div>
  <div class="stat"><span class="stat-n"><?= money((int)$month['total']) ?></span><span class="stat-l">Cobrado este mes</span></div>
  <div class="stat"><span class="stat-n"><?= $counts['pendientes'] ?></span><span class="stat-l">Sin pagar</span></div>
</section>

<div class="toolbar">
  <nav class="chips" aria-label="Filtrar ventas">
    <?php foreach ($views as $k => [$label]): ?>
      <a class="chip" href="?ver=<?= e($k) ?>" <?= $ver === $k ? 'aria-current="true"' : '' ?>><?= e($label) ?> <span><?= $counts[$k] ?></span></a>
    <?php endforeach; ?>
  </nav>
</div>

<?php if (!$orders): ?>
  <div class="empty">
    <h2><?= $ver === 'por-entregar' ? 'No hay nada pendiente de entrega' : 'No hay ventas acá' ?></h2>
    <p class="muted">Cuando alguien pague con Mercado Pago, la venta aparece en esta lista automáticamente.</p>
  </div>
<?php else: ?>
  <div class="table-wrap">
    <table class="list orders">
      <thead>
        <tr>
          <th>Venta</th>
          <th>Comprador</th>
          <th class="num">Total</th>
          <th>Pago</th>
          <th class="col-actions"><span class="sr-only">Acciones</span></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($orders as $o): ?>
        <tr class="<?= $o['delivered_at'] ? 'is-done' : '' ?>">
          <td>
            <span class="title">#<?= (int)$o['id'] ?> · <?= e($o['product_title']) ?><?= $o['quantity'] > 1 ? ' × ' . (int)$o['quantity'] : '' ?></span>
            <span class="meta"><?= e(date('d/m/Y H:i', strtotime($o['created_at']))) ?> · <?= e(DELIVERY[$o['delivery']] ?? $o['delivery']) ?></span>
            <?php if (ship_line($o) !== ''): ?><span class="meta"><?= e(ship_line($o)) ?></span><?php endif; ?>
            <?php if (trim($o['notes']) !== ''): ?><span class="meta note">“<?= e($o['notes']) ?>”</span><?php endif; ?>
          </td>
          <td>
            <span class="title"><?= e($o['buyer_name']) ?></span>
            <span class="meta">
              <?php if (trim($o['buyer_phone']) !== ''): ?>
                <a href="<?= e(buyer_wa($o['buyer_phone'])) ?>" target="_blank" rel="noopener">WhatsApp <?= e($o['buyer_phone']) ?></a>
              <?php elseif ($o['manual']): ?>Venta cargada a mano<?php endif; ?>
              <?php if ($o['buyer_email']): ?><br><?= e($o['buyer_email']) ?><?php endif; ?>
            </span>
          </td>
          <td class="num" data-label="Total"><?= money((int)$o['total']) ?></td>
          <td data-label="Pago">
            <span class="badge badge-order-<?= e($o['status']) ?>"><?= e(ORDER_STATUSES[$o['status']] ?? $o['status']) ?></span>
            <?php if ($o['status'] === 'aprobado' || $o['payment_method'] === 'transferencia'): ?><span class="meta"><?= e(PAYMENT_METHODS[$o['payment_method']] ?? $o['payment_method']) ?></span><?php endif; ?>
            <?php if ($o['mp_payment_id']): ?><span class="meta">MP #<?= e($o['mp_payment_id']) ?></span><?php endif; ?>
            <?php if ($o['net_amount'] !== null && (int)$o['net_amount'] !== (int)$o['total']): ?>
              <span class="meta" title="Lo que te depositó Mercado Pago después de comisiones y retenciones">Recibiste <?= money((int)$o['net_amount']) ?></span>
            <?php endif; ?>
            <?php if ($o['delivered_at']): ?><span class="meta ok">Entregado <?= e(date('d/m', strtotime($o['delivered_at']))) ?></span><?php endif; ?>
          </td>
          <td class="col-actions">
            <?php if ($o['status'] === 'aprobado'): ?>
              <form method="post" class="inline">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                <input type="hidden" name="accion" value="entregado">
                <button class="act" type="submit"><?= $o['delivered_at'] ? 'Deshacer entrega' : '✓ Marcar entregado' ?></button>
              </form>
              <?php if ($o['manual']): ?>
                <form method="post" class="inline" data-confirm="¿Eliminar la venta #<?= (int)$o['id'] ?>? El stock se repone.">
                  <?= csrf_field() ?>
                  <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                  <input type="hidden" name="accion" value="eliminar">
                  <button class="act act-danger" type="submit">Eliminar</button>
                </form>
              <?php endif; ?>
            <?php elseif ($o['status'] === 'pendiente' && $o['payment_method'] === 'transferencia'): ?>
              <form method="post" class="inline" data-confirm="¿Ya ves <?= e(money((int)$o['total'])) ?> acreditados en la cuenta? La venta #<?= (int)$o['id'] ?> pasa a Pagado y se descuenta el stock.">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                <input type="hidden" name="accion" value="confirmar-transferencia">
                <button class="act" type="submit">✓ Recibí la transferencia</button>
              </form>
              <form method="post" class="inline" data-confirm="¿Cancelar la venta #<?= (int)$o['id'] ?>?">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                <input type="hidden" name="accion" value="cancelar">
                <button class="act act-danger" type="submit">Cancelar</button>
              </form>
            <?php elseif (in_array($o['status'], ['pendiente', 'en_proceso'], true) && mp_enabled()): ?>
              <form method="post" class="inline">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
                <input type="hidden" name="accion" value="actualizar">
                <button class="act" type="submit" title="Consultar el estado en Mercado Pago">↻ Actualizar</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
<?php admin_footer();
