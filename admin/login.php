<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

start_session();
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

if (is_admin()) {
    redirect('/admin/resumen.php');
}

$error = null;
$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fails = login_attempts($ip);
    if (count($fails) >= LOGIN_MAX_FAILS) {
        $wait = (int)ceil((min($fails) + LOGIN_WINDOW - time()) / 60);
        $error = "Demasiados intentos fallidos. Esperá $wait minuto(s) y volvé a probar.";
    } elseif ($csrfError = csrf_check()) {
        $error = $csrfError;
    } elseif (admin_credentials_ok((string)($_POST['user'] ?? ''), (string)($_POST['pass'] ?? ''))) {
        login_attempts($ip, function (array $all) use ($ip) { unset($all[$ip]); return $all; });
        session_regenerate_id(true);
        $_SESSION['admin'] = true;
        $_SESSION['last_activity'] = time();
        $_SESSION['login_at'] = time();
        unset($_SESSION['csrf']);
        redirect('/admin/resumen.php');
    } else {
        login_attempts($ip, function (array $all) use ($ip) { $all[$ip][] = time(); return $all; });
        usleep(400000); // frena intentos automáticos
        $error = 'Usuario o contraseña incorrectos.';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Ingresar · Admin Only Comp</title>
  <link rel="icon" href="/assets/images/favicon.ico?v=2">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@500&family=IBM+Plex+Sans:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/admin/admin.css?v=7">
</head>
<body class="login-body">
  <main class="login-card">
    <a href="/" class="brand brand-dark"><span class="brand-dot"></span>Only Comp</a>
    <h1>Panel de la tienda</h1>
    <p class="muted">Ingresá para administrar tus publicaciones.</p>

    <?php if (!admin_configured()): ?>
      <div class="alert alert-error">
        Falta configurar el acceso. Agregá <code>ADMIN_USER</code> y <code>ADMIN_PASSWORD</code>
        al archivo <code>.env</code> del servidor.
      </div>
    <?php endif; ?>

    <?php if ($error): ?>
      <div class="alert alert-error" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" class="stack" autocomplete="on">
      <?= csrf_field() ?>
      <div class="field">
        <label for="user">Usuario</label>
        <input id="user" name="user" required autocomplete="username" autofocus
               value="<?= e((string)($_POST['user'] ?? '')) ?>">
      </div>
      <div class="field">
        <label for="pass">Contraseña</label>
        <input id="pass" name="pass" type="password" required autocomplete="current-password">
      </div>
      <button class="btn btn-accent btn-block" type="submit">Ingresar</button>
    </form>
  </main>
</body>
</html>
