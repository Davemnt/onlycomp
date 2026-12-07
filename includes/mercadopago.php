<?php
/**
 * Integración con Mercado Pago (Checkout Pro).
 *
 * Flujo:
 *  1. tienda/comprar.php crea una orden "pendiente" y una preferencia de pago en MP.
 *  2. El comprador paga en la página de Mercado Pago.
 *  3. MP avisa por webhook (tienda/mp-webhook.php) y además vuelve a tienda/pago.php.
 *  4. En ambos casos se consulta el pago a la API de MP (la única fuente confiable)
 *     con mp_sync_payment(): se actualiza la orden y, si se aprobó, se descuenta stock.
 */
declare(strict_types=1);

require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/transferencia.php';

const MP_API = 'https://api.mercadopago.com';

const ORDER_STATUSES = [
    'pendiente'   => 'Esperando pago',
    'en_proceso'  => 'Pago en revisión',
    'aprobado'    => 'Pagado',
    'rechazado'   => 'Rechazado',
    'cancelado'   => 'Cancelado',
    'reembolsado' => 'Devuelto',
];

// La tienda online solo hace envíos. 'retiro' queda para las ventas cargadas a mano en el panel.
const DELIVERY = [
    'envio'  => 'Envío a domicilio',
    'retiro' => 'En el local',
];

/** Dirección de envío en una línea ("" si la orden no tiene). */
function ship_line(array $o): string
{
    $parts = array_filter([trim((string)($o['ship_address'] ?? '')), trim((string)($o['ship_city'] ?? '')),
        trim((string)($o['ship_zip'] ?? '')) !== '' ? 'CP ' . trim((string)$o['ship_zip']) : '']);
    return implode(', ', $parts);
}

function mp_enabled(): bool
{
    return env('MP_ACCESS_TOKEN') !== '' && extension_loaded('curl');
}

/**
 * Modo de prueba: credenciales que empiezan con TEST-, o MP_TEST=1 en el .env
 * (Mercado Pago también entrega credenciales de prueba que empiezan con APP_USR-).
 */
function mp_is_test(): bool
{
    return str_starts_with(env('MP_ACCESS_TOKEN'), 'TEST-') || env('MP_TEST') === '1';
}

/** Llamada a la API de MP. Devuelve [código HTTP, respuesta decodificada]. */
function mp_request(string $method, string $path, ?array $body = null, array $headers = []): array
{
    $ch = curl_init(MP_API . $path);
    $opts = [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_HTTPHEADER     => array_merge([
            'Authorization: Bearer ' . env('MP_ACCESS_TOKEN'),
            'Content-Type: application/json',
        ], $headers),
    ];
    if ($body !== null) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    // En Windows (pruebas locales) PHP no trae certificados: usar los del sistema.
    if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
        $opts[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        error_log("MercadoPago $method $path: $err");
        return [0, null];
    }
    $json = json_decode((string)$raw, true);
    if ($code >= 400) {
        error_log("MercadoPago $method $path -> $code: " . substr((string)$raw, 0, 500));
    }
    return [$code, is_array($json) ? $json : null];
}

/** URL base del sitio según el pedido actual (sirve igual en local y en Hostinger). */
function base_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = $_SERVER['HTTP_HOST'] ?? 'onlycomp.com.ar';
    if (!preg_match('/^[a-z0-9.\-]+(:\d+)?$/i', $host)) {
        $host = 'onlycomp.com.ar';
    }
    return ($https ? 'https' : 'http') . '://' . $host;
}

function is_public_https(): bool
{
    $base = base_url();
    return str_starts_with($base, 'https://') && !preg_match('#//(localhost|127\.)#', $base);
}

/** Crea la preferencia de pago. Devuelve la URL de Mercado Pago o null si falló. */
function mp_create_preference(array $order, array $product, ?string $pictureUrl): ?string
{
    $base = base_url();
    $back = $base . '/tienda/pago.php';
    $body = [
        'items' => [[
            'id'          => (string)$product['id'],
            'title'       => mb_substr($product['title'], 0, 250),
            'quantity'    => (int)$order['quantity'],
            'unit_price'  => (float)$order['unit_price'],
            'currency_id' => 'ARS',
            'category_id' => 'computing',
            'description' => mb_substr(trim(preg_replace('/\s+/', ' ', (string)($product['specs'] ?? ''))), 0, 250),
        ]],
        // Mercado Pago recomienda enviar los datos del comprador: mejora la aprobación de los pagos.
        'payer'                => array_filter([
            'name'  => $order['buyer_name'],
            'email' => $order['buyer_email'] ?? '',
        ]),
        'external_reference'   => $order['ref'],
        'statement_descriptor' => 'ONLYCOMP',
        'back_urls'            => ['success' => $back, 'pending' => $back, 'failure' => $back],
        // Si no se paga en 48 h, la preferencia vence.
        'expires'              => true,
        'expiration_date_to'   => date('Y-m-d\TH:i:s.000P', time() + 48 * 3600),
    ];
    if ($pictureUrl && is_public_https()) {
        $body['items'][0]['picture_url'] = $base . $pictureUrl;
    }
    // Mercado Pago solo acepta auto-retorno y webhook con una URL pública https.
    if (is_public_https()) {
        $body['auto_return'] = 'approved';
        $body['notification_url'] = $base . '/tienda/mp-webhook.php?source_news=webhooks';
    }

    [$code, $res] = mp_request('POST', '/checkout/preferences', $body, ['X-Idempotency-Key: ' . $order['ref']]);
    if ($code < 200 || $code >= 300 || empty($res['id'])) {
        return null;
    }
    db()->prepare('UPDATE orders SET mp_preference_id = ?, updated_at = ? WHERE id = ?')
        ->execute([$res['id'], now(), $order['id']]);
    return $res['init_point'] ?? null;
}

function mp_map_status(string $mp): string
{
    return match ($mp) {
        'approved'                    => 'aprobado',
        'in_process', 'authorized'    => 'en_proceso',
        'pending'                     => 'pendiente',
        'rejected'                    => 'rechazado',
        'cancelled'                   => 'cancelado',
        'refunded', 'charged_back'    => 'reembolsado',
        default                       => 'pendiente',
    };
}

/**
 * Consulta un pago en MP y actualiza la orden correspondiente.
 * Es idempotente: se puede llamar muchas veces con el mismo pago.
 * Devuelve la orden actualizada o null.
 */
function mp_sync_payment(string $paymentId): ?array
{
    if (!preg_match('/^\d{1,20}$/', $paymentId)) {
        return null;
    }
    [$code, $pay] = mp_request('GET', '/v1/payments/' . $paymentId);
    if ($code !== 200 || !$pay) {
        return null;
    }
    return mp_apply_payment($pay);
}

/** Busca el último pago asociado a una orden (útil si no llegó el webhook, p. ej. en local). */
function mp_sync_order(array $order): ?array
{
    [$code, $res] = mp_request('GET', '/v1/payments/search?sort=date_created&criteria=desc&external_reference=' . rawurlencode($order['ref']));
    if ($code !== 200 || empty($res['results'])) {
        return null;
    }
    // Si alguno está aprobado, ese manda; si no, el más reciente.
    $results = $res['results'];
    usort($results, fn($a, $b) => ($b['status'] === 'approved') <=> ($a['status'] === 'approved'));
    return mp_apply_payment($results[0]);
}

function mp_apply_payment(array $pay): ?array
{
    $pdo = db();
    $ref = (string)($pay['external_reference'] ?? '');
    $s = $pdo->prepare('SELECT * FROM orders WHERE ref = ?');
    $s->execute([$ref]);
    $order = $s->fetch();
    if (!$order) {
        return null;
    }

    $status = mp_map_status((string)($pay['status'] ?? ''));

    // Defensa extra: el monto y la moneda tienen que coincidir con la orden.
    if ($status === 'aprobado') {
        $paid = (float)($pay['transaction_amount'] ?? 0);
        if (($pay['currency_id'] ?? '') !== 'ARS' || $paid + 0.01 < (float)$order['total']) {
            error_log("MercadoPago: monto no coincide en orden {$order['ref']} (pagó $paid, total {$order['total']})");
            $status = 'en_proceso';
        }
    }

    // Un pago aprobado no se pisa con el estado de otro intento rechazado.
    if ($order['status'] === 'aprobado' && !in_array($status, ['aprobado', 'reembolsado'], true)) {
        return $order;
    }

    $pdo->beginTransaction();
    try {
        $stockApplied = (int)$order['stock_applied'];
        if ($status === 'aprobado' && !$stockApplied && $order['product_id']) {
            $pdo->prepare('UPDATE products SET stock = MAX(0, stock - ?), updated_at = ? WHERE id = ?')
                ->execute([$order['quantity'], now(), $order['product_id']]);
            $stockApplied = 1;
        } elseif ($status === 'reembolsado' && $stockApplied && $order['product_id']) {
            $pdo->prepare('UPDATE products SET stock = stock + ?, updated_at = ? WHERE id = ?')
                ->execute([$order['quantity'], now(), $order['product_id']]);
            $stockApplied = 0;
        }
        // Lo que Mercado Pago efectivamente te deposita (precio - comisión - retenciones).
        $net = $pay['transaction_details']['net_received_amount'] ?? null;
        $method = [
            'credit_card'   => 'tarjeta_credito',
            'debit_card'    => 'tarjeta_debito',
            'prepaid_card'  => 'tarjeta_debito',
            'account_money' => 'dinero_cuenta',
            'ticket'        => 'efectivo_cupon',
            'atm'           => 'efectivo_cupon',
        ][$pay['payment_type_id'] ?? ''] ?? 'mercadopago';

        $pdo->prepare('
            UPDATE orders SET status = ?, mp_payment_id = ?, mp_status_detail = ?, buyer_email = COALESCE(NULLIF(?, \'\'), buyer_email),
                   stock_applied = ?, paid_at = COALESCE(paid_at, ?), net_amount = COALESCE(?, net_amount),
                   payment_method = ?, updated_at = ?
            WHERE id = ?
        ')->execute([
            $status,
            (string)($pay['id'] ?? ''),
            (string)($pay['status_detail'] ?? ''),
            (string)($pay['payer']['email'] ?? ''),
            $stockApplied,
            $status === 'aprobado' ? now() : null,
            $net !== null && $status === 'aprobado' ? (int)round((float)$net) : null,
            $method,
            now(),
            $order['id'],
        ]);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }

    $s->execute([$ref]);
    $updated = $s->fetch() ?: null;

    // Primera vez que se acredita: avisar al negocio y al comprador.
    if ($updated && $status === 'aprobado' && $order['status'] !== 'aprobado') {
        mp_notify_paid($updated);
    }
    return $updated;
}

/** Emails cuando se acredita un pago (Mercado Pago, o transferencia confirmada en el panel). Si el servidor no puede enviar, la venta igual queda en el panel. */
function mp_notify_paid(array $o): void
{
    $qty = (int)$o['quantity'] > 1 ? ' × ' . (int)$o['quantity'] : '';
    $lines = [
        "Venta #{$o['id']}: {$o['product_title']}$qty",
        'Total: ' . money((int)$o['total']) . ' (' . (PAYMENT_METHODS[$o['payment_method']] ?? 'Mercado Pago') . ')',
        "Comprador: {$o['buyer_name']}",
        "Celular: {$o['buyer_phone']} → " . buyer_wa((string)$o['buyer_phone']),
        'Email: ' . ($o['buyer_email'] ?: '-'),
        'Entrega: ' . (DELIVERY[$o['delivery']] ?? $o['delivery']) . (ship_line($o) !== '' ? ': ' . ship_line($o) : ''),
        'Comentario: ' . (trim((string)$o['notes']) !== '' ? $o['notes'] : '-'),
    ];
    send_mail(admin_email(), "Nueva venta pagada #{$o['id']}: {$o['product_title']}",
        ($o['payment_method'] === 'transferencia' ? 'Confirmaste el pago por transferencia.' : 'Se acreditó un pago con Mercado Pago.')
        . "\n\n" . implode("\n", $lines)
        . "\n\nCoordiná la entrega y marcala como entregada en el panel: " . SITE_URL . '/admin/ventas.php',
        $o['buyer_email'] ?: null);

    if (!empty($o['buyer_email'])) {
        send_mail((string)$o['buyer_email'], "¡Gracias por tu compra! (compra #{$o['id']})",
            "Hola {$o['buyer_name']}:\n\nRecibimos tu pago por {$o['product_title']}$qty, total " . money((int)$o['total']) . ".\n"
            . "Tu número de compra es #{$o['id']}.\n\n"
            . 'Te vamos a escribir por WhatsApp para coordinar el envío' . (ship_line($o) !== '' ? ' a ' . ship_line($o) : '') . ".\n\n"
            . 'Si querés cancelar la compra, tenés 10 días desde que la recibís: ' . SITE_URL . "/tienda/arrepentimiento.php\n\n"
            . "Only Comp · Aldo Bonzi, La Matanza\nWhatsApp: +" . WA_NUMBER);
    }
}

/**
 * Consulta la cuenta de Mercado Pago asociada al Access Token (botón "Probar conexión" del panel).
 * Devuelve ['ok' => bool, 'message' => string].
 */
function mp_check_account(): array
{
    if (!mp_enabled()) {
        return ['ok' => false, 'message' => 'Falta MP_ACCESS_TOKEN en el .env (o la extensión curl de PHP).'];
    }
    [$code, $me] = mp_request('GET', '/users/me');
    if ($code === 0) {
        return ['ok' => false, 'message' => 'No se pudo conectar con Mercado Pago. Revisá la conexión del servidor.'];
    }
    if ($code === 401 || $code === 403) {
        return ['ok' => false, 'message' => 'Mercado Pago rechazó el Access Token. Copialo de nuevo desde Tus integraciones → Credenciales.'];
    }
    if ($code !== 200 || !$me) {
        return ['ok' => false, 'message' => "Mercado Pago respondió con un error ($code). Probá de nuevo en unos minutos."];
    }
    $isTestUser = in_array('test_user', (array)($me['tags'] ?? []), true);
    $who = trim(($me['nickname'] ?? '') . (!empty($me['email']) ? ' (' . $me['email'] . ')' : ''));
    $site = ($me['site_id'] ?? '') === 'MLA' ? 'Argentina' : (string)($me['site_id'] ?? '');
    $mode = ($isTestUser || mp_is_test()) ? 'cuenta de prueba: los pagos no son reales' : 'producción: los pagos son reales';
    return ['ok' => true, 'message' => "Conectado a la cuenta $who · $site · $mode."];
}

/**
 * Verifica la firma x-signature de un webhook (si MP_WEBHOOK_SECRET está configurado).
 * https://www.mercadopago.com.ar/developers/es/docs/your-integrations/notifications/webhooks
 */
function mp_valid_signature(string $dataId): bool
{
    $secret = env('MP_WEBHOOK_SECRET');
    if ($secret === '') {
        return true; // sin secreto configurado, igual se valida el pago contra la API
    }
    $sig = (string)($_SERVER['HTTP_X_SIGNATURE'] ?? '');
    $requestId = (string)($_SERVER['HTTP_X_REQUEST_ID'] ?? '');
    $parts = [];
    foreach (explode(',', $sig) as $kv) {
        [$k, $v] = array_pad(explode('=', trim($kv), 2), 2, '');
        $parts[$k] = $v;
    }
    if (empty($parts['ts']) || empty($parts['v1'])) {
        return false;
    }
    $id = ctype_alnum($dataId) ? strtolower($dataId) : $dataId;
    $manifest = "id:$id;request-id:$requestId;ts:{$parts['ts']};";
    return hash_equals(hash_hmac('sha256', $manifest, $secret), $parts['v1']);
}
