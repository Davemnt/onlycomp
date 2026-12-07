<?php
/**
 * Notificaciones de Mercado Pago (webhook).
 * MP llama a esta URL cuando cambia el estado de un pago. Nunca confiamos en el contenido
 * del aviso: solo tomamos el ID y consultamos el pago real a la API.
 */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/mercadopago.php';

header('Content-Type: application/json');

$body = json_decode((string)file_get_contents('php://input'), true) ?: [];
$type = (string)($_GET['type'] ?? $_GET['topic'] ?? $body['type'] ?? $body['topic'] ?? '');
// PHP convierte "data.id" de la URL en "data_id".
$id = (string)($_GET['data_id'] ?? $body['data']['id'] ?? $_GET['id'] ?? '');

if ($type !== 'payment' || $id === '' || !mp_enabled()) {
    echo '{"ok":true}'; // otros avisos (merchant_order, etc.) no nos interesan
    exit;
}
if (!mp_valid_signature($id)) {
    http_response_code(401);
    echo '{"ok":false}';
    exit;
}

try {
    $order = mp_sync_payment($id);
    echo json_encode(['ok' => true, 'order' => $order['id'] ?? null]);
} catch (Throwable $ex) {
    error_log('Webhook MP: ' . $ex->getMessage());
    http_response_code(500); // MP reintenta más tarde
    echo '{"ok":false}';
}
