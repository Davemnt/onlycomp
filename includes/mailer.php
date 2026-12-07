<?php
/**
 * Avisos por email de la tienda (botón de arrepentimiento).
 * Usa mail() de PHP, igual que el formulario de contacto (enviar.php), y la misma dirección
 * de destino que config.php. Se puede usar otra con STORE_EMAIL en el .env.
 */
declare(strict_types=1);

/** Dirección donde te llegan los avisos de la tienda. */
function admin_email(): string
{
    $fromEnv = env('STORE_EMAIL');
    if ($fromEnv !== '') {
        return $fromEnv;
    }
    $config = is_readable(APP_ROOT . '/config.php') ? (require APP_ROOT . '/config.php') : [];
    return (string)($config['email']['to'] ?? '');
}

/**
 * Envía un email en texto plano. Devuelve true si salió.
 * En tu compu normalmente no hay servidor de correo: no falla, solo devuelve false.
 */
function send_mail(string $to, string $subject, string $body, ?string $replyTo = null): bool
{
    $from = admin_email();
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'From: Only Comp <' . $from . '>',
    ];
    if ($replyTo && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
        $headers[] = 'Reply-To: ' . $replyTo;
    }
    $subject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $ok = @mail($to, $subject, $body, implode("\r\n", $headers));
    if (!$ok) {
        error_log('send_mail: no se pudo enviar a ' . $to);
    }
    return $ok;
}
