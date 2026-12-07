<?php
/** Solicitudes del botón de arrepentimiento. */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/admin_layout.php';

require_admin();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($err = csrf_check()) {
        flash('error', $err);
    } else {
        $s = $pdo->prepare('SELECT * FROM withdrawals WHERE id = ?');
        $s->execute([(int)($_POST['id'] ?? 0)]);
        if ($w = $s->fetch()) {
            $resolved = $w['status'] === 'resuelto';
            $pdo->prepare('UPDATE withdrawals SET status = ?, resolved_at = ? WHERE id = ?')
                ->execute([$resolved ? 'nuevo' : 'resuelto', $resolved ? null : now(), $w['id']]);
            flash('success', $w['code'] . ($resolved ? ' volvió a pendientes.' : ' marcada como resuelta.'));
        }
    }
    redirect('/admin/arrepentimientos.php');
}

$rows = $pdo->query("SELECT * FROM withdrawals ORDER BY status = 'resuelto', created_at DESC LIMIT 300")->fetchAll();

admin_header('Arrepentimientos', 'arrepentimientos');
?>
<div class="page-head">
  <div>
    <p class="eyebrow">Botón de arrepentimiento</p>
    <h1>Pedidos de cancelación</h1>
  </div>
</div>

<div class="panel">
  <p><strong>Qué hacer cuando llega uno:</strong> contactá al cliente dentro de las 24 horas hábiles, coordiná la devolución
    (el envío corre por tu cuenta) y devolvé el dinero completo. Si pagó con Mercado Pago, hacé la devolución desde
    la actividad de Mercado Pago: la venta se actualiza sola y el stock se repone.</p>
  <p class="hint">El cliente tiene 10 días corridos desde que recibió el producto. La página pública es
    <a href="/tienda/arrepentimiento.php" target="_blank" rel="noopener">/tienda/arrepentimiento.php</a>.</p>
</div>

<?php if (!$rows): ?>
  <div class="empty">
    <h2>No hay pedidos de cancelación</h2>
    <p class="muted">Cuando alguien use el botón de arrepentimiento, aparece acá y te llega un email.</p>
  </div>
<?php else: ?>
  <div class="table-wrap">
    <table class="list orders">
      <thead>
        <tr>
          <th>Solicitud</th>
          <th>Cliente</th>
          <th>Estado</th>
          <th class="col-actions"><span class="sr-only">Acciones</span></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $w): ?>
        <tr class="<?= $w['status'] === 'resuelto' ? 'is-done' : '' ?>">
          <td>
            <span class="title"><?= e($w['code']) ?></span>
            <span class="meta"><?= e(date('d/m/Y H:i', strtotime($w['created_at']))) ?></span>
            <span class="meta"><strong><?= e(WITHDRAWAL_KINDS[$w['kind']] ?? $w['kind']) ?></strong><?= isset(WITHDRAWAL_MOTIVES[$w['motive']]) ? ' · ' . e(WITHDRAWAL_MOTIVES[$w['motive']]) : '' ?><?= $w['received'] !== '' ? ' · ' . ($w['received'] === 'si' ? 'Recibió el pedido' : 'No recibió el pedido') : '' ?></span>
            <span class="meta">Compra: <?= $w['order_id']
                ? '<a href="/admin/ventas.php?ver=todas">#' . (int)$w['order_id'] . '</a>'
                : e($w['order_text'] !== '' ? $w['order_text'] : 'no la indicó') ?></span>
            <?php if (trim($w['reason']) !== ''): ?><span class="meta note">“<?= e($w['reason']) ?>”</span><?php endif; ?>
          </td>
          <td>
            <span class="title"><?= e($w['name']) ?></span>
            <span class="meta">
              <?php if ($w['phone'] !== ''): ?><a href="<?= e(buyer_wa($w['phone'])) ?>" target="_blank" rel="noopener">WhatsApp <?= e($w['phone']) ?></a><br><?php endif; ?>
              <?php if ($w['email'] !== ''): ?><a href="mailto:<?= e($w['email']) ?>"><?= e($w['email']) ?></a><?php endif; ?>
            </span>
          </td>
          <td data-label="Estado">
            <?php if ($w['status'] === 'resuelto'): ?>
              <span class="meta ok">Resuelto <?= e(date('d/m', strtotime((string)$w['resolved_at']))) ?></span>
            <?php else: ?>
              <span class="badge badge-order-pendiente">Pendiente</span>
            <?php endif; ?>
          </td>
          <td class="col-actions">
            <form method="post" class="inline">
              <?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= (int)$w['id'] ?>">
              <button class="act" type="submit"><?= $w['status'] === 'resuelto' ? 'Volver a pendiente' : '✓ Marcar resuelto' ?></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
<?php admin_footer();
