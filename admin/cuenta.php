<?php
/** Mi cuenta: cambiar el usuario y la contraseña del panel. */
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/admin_layout.php';

require_admin();

$errors = [];
$newUser = admin_username();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = (string)($_POST['current'] ?? '');
    $newUser = trim((string)($_POST['user'] ?? ''));
    $pass = (string)($_POST['pass'] ?? '');
    $pass2 = (string)($_POST['pass2'] ?? '');

    if ($err = csrf_check()) {
        $errors[] = $err;
    } else {
        if (!admin_credentials_ok(admin_username(), $current)) {
            usleep(400000);
            $errors[] = 'La contraseña actual no es correcta.';
        }
        if (!preg_match('/^[\p{L}\p{N}._@-]{3,40}$/u', $newUser)) {
            $errors[] = 'El usuario tiene que tener entre 3 y 40 caracteres: letras, números, punto, guion o @.';
        }
        if ($pass === '') {
            $pass = $current; // solo cambia el usuario
        } else {
            if (mb_strlen($pass) < 10) {
                $errors[] = 'La contraseña nueva tiene que tener al menos 10 caracteres.';
            }
            if ($pass !== $pass2) {
                $errors[] = 'Las dos contraseñas nuevas no coinciden.';
            }
            if (mb_strtolower($pass) === mb_strtolower($newUser)) {
                $errors[] = 'La contraseña no puede ser igual al usuario.';
            }
        }
    }

    if (!$errors) {
        admin_save_credentials($newUser, $pass);
        session_regenerate_id(true);
        $_SESSION['login_at'] = time(); // esta sesión sigue abierta; las demás se cierran
        flash('success', 'Listo: guardamos tus datos de acceso. Usalos la próxima vez que ingreses.');
        redirect('/admin/cuenta.php');
    }
}

admin_header('Mi cuenta', 'cuenta');
?>
<div class="page-head">
  <div>
    <p class="eyebrow">Acceso al panel</p>
    <h1>Mi cuenta</h1>
  </div>
</div>

<?php if (env('ADMIN_RESET') === '1'): ?>
  <div class="alert alert-warn">Está activo <code>ADMIN_RESET=1</code> en el <code>.env</code>: el panel usa el usuario y la contraseña del <code>.env</code>.
    Elegí una contraseña nueva acá y después borrá esa línea del <code>.env</code>.</div>
<?php elseif (!admin_uses_db()): ?>
  <div class="alert alert-warn">Todavía usás el acceso inicial. Te recomendamos elegir tu propia contraseña.</div>
<?php endif; ?>

<?php if ($errors): ?>
  <div class="alert alert-error" role="alert"><ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<form method="post" class="panel account-form" autocomplete="off">
  <?= csrf_field() ?>
  <div class="field">
    <label for="user">Usuario</label>
    <input id="user" name="user" required maxlength="40" autocomplete="username" value="<?= e($newUser) ?>">
  </div>
  <div class="field">
    <label for="pass">Contraseña nueva <span class="opt">dejala vacía para cambiar solo el usuario</span></label>
    <input id="pass" name="pass" type="password" minlength="10" autocomplete="new-password">
    <span class="hint">Al menos 10 caracteres. Mejor una frase que no uses en otro lado.</span>
  </div>
  <div class="field">
    <label for="pass2">Repetí la contraseña nueva</label>
    <input id="pass2" name="pass2" type="password" autocomplete="new-password">
  </div>
  <div class="field">
    <label for="current">Contraseña actual</label>
    <input id="current" name="current" type="password" required autocomplete="current-password">
    <span class="hint">Para confirmar que sos vos.</span>
  </div>
  <div>
    <button type="submit" class="btn btn-accent">Guardar</button>
  </div>
  <p class="hint">Al cambiar la contraseña se cierran las sesiones abiertas en otros dispositivos.</p>
</form>
<?php admin_footer();
