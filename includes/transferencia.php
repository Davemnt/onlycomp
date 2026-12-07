<?php
/**
 * Pago por transferencia bancaria.
 *
 * Flujo:
 *  1. tienda/comprar.php crea una orden "pendiente" con payment_method = 'transferencia'
 *     y lleva a tienda/pago.php, que muestra los datos de la cuenta (del .env).
 *  2. El comprador transfiere y manda el comprobante por WhatsApp.
 *  3. En el panel → Ventas, el negocio toca "Recibí la transferencia": la venta pasa a Pagado
 *     y se descuenta el stock (el stock NO se reserva mientras se espera el pago).
 */
declare(strict_types=1);

require_once __DIR__ . '/mailer.php';

/** Datos de la cuenta, en el orden en que se muestran. Vacío si no hay alias ni CBU/CVU en el .env. */
function transfer_details(): array
{
    $alias = env('TRANSFER_ALIAS');
    $cbu = preg_replace('/\D/', '', env('TRANSFER_CBU'));
    if ($alias === '' && $cbu === '') {
        return [];
    }
    return array_filter([
        'Alias'     => $alias,
        'CBU / CVU' => $cbu,
        'Titular'   => env('TRANSFER_HOLDER'),
        'CUIT'      => env('TRANSFER_CUIT'),
        'Banco'     => env('TRANSFER_BANK'),
    ], fn($v) => $v !== '');
}

function transfer_enabled(): bool
{
    return transfer_details() !== [];
}

/** Hay al menos un medio de pago online: la tienda muestra "Comprar" en vez de solo WhatsApp. */
function checkout_enabled(): bool
{
    return mp_enabled() || transfer_enabled();
}

/** Medios disponibles en el checkout: clave => [título, detalle]. */
function checkout_pay_options(): array
{
    $opts = [];
    if (mp_enabled()) {
        $opts['mercadopago'] = ['Mercado Pago', 'Tarjeta de crédito, débito, dinero en cuenta o efectivo.'];
    }
    if (transfer_enabled()) {
        $opts['transferencia'] = ['Transferencia bancaria', 'Te mostramos los datos de la cuenta. El envío es gratis.'];
    }
    return $opts;
}

function transfer_text(): string
{
    $out = '';
    foreach (transfer_details() as $k => $v) {
        $out .= "$k: $v\n";
    }
    return $out;
}

/** Emails al crear una compra por transferencia: aviso al negocio y datos de la cuenta al comprador. */
function transfer_notify_new(array $o): void
{
    $qty = (int)$o['quantity'] > 1 ? ' × ' . (int)$o['quantity'] : '';
    send_mail(admin_email(), "Compra por transferencia #{$o['id']} (esperando pago): {$o['product_title']}",
        "Alguien eligió pagar por transferencia. Todavía no está pagada y el stock no se descontó.\n\n"
        . "Venta #{$o['id']}: {$o['product_title']}$qty\n"
        . 'Total a transferir: ' . money((int)$o['total']) . "\n"
        . "Comprador: {$o['buyer_name']}\n"
        . "Celular: {$o['buyer_phone']} → " . buyer_wa((string)$o['buyer_phone']) . "\n"
        . 'Email: ' . ($o['buyer_email'] ?: '-') . "\n"
        . 'Entrega: ' . (DELIVERY[$o['delivery']] ?? $o['delivery']) . (ship_line($o) !== '' ? ': ' . ship_line($o) : '') . "\n"
        . 'Comentario: ' . (trim((string)$o['notes']) !== '' ? $o['notes'] : '-') . "\n\n"
        . "Cuando veas la plata en la cuenta, confirmala en el panel con \"Recibí la transferencia\": " . SITE_URL . '/admin/ventas.php?ver=pendientes',
        $o['buyer_email'] ?: null);

    if (!empty($o['buyer_email'])) {
        send_mail((string)$o['buyer_email'], "Datos para la transferencia (compra #{$o['id']})",
            "Hola {$o['buyer_name']}:\n\nRegistramos tu compra de {$o['product_title']}$qty.\n"
            . 'Para completarla, transferí ' . money((int)$o['total']) . " a esta cuenta:\n\n"
            . transfer_text() . "\n"
            . 'Después mandanos el comprobante por WhatsApp (+' . WA_NUMBER . ") indicando la compra #{$o['id']}.\n"
            . "Confirmamos la compra cuando se acredita la transferencia.\n\n"
            . "Only Comp · Aldo Bonzi, La Matanza");
    }
}

/**
 * El negocio confirma que recibió la transferencia: la venta pasa a Pagado y se descuenta el stock.
 * Devuelve la orden actualizada, o null si no estaba esperando pago.
 */
function transfer_confirm(array $order): ?array
{
    if ($order['payment_method'] !== 'transferencia' || !in_array($order['status'], ['pendiente', 'en_proceso'], true)) {
        return null;
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        if (!$order['stock_applied'] && $order['product_id']) {
            $pdo->prepare('UPDATE products SET stock = MAX(0, stock - ?), updated_at = ? WHERE id = ?')
                ->execute([$order['quantity'], now(), $order['product_id']]);
        }
        $pdo->prepare("
            UPDATE orders SET status = 'aprobado', stock_applied = 1, paid_at = ?, net_amount = total, updated_at = ?
            WHERE id = ?
        ")->execute([now(), now(), $order['id']]);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    $s = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
    $s->execute([$order['id']]);
    $updated = $s->fetch() ?: null;
    if ($updated) {
        mp_notify_paid($updated);
    }
    return $updated;
}
