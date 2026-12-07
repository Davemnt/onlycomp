<?php
declare(strict_types=1);

function admin_header(string $title, string $active = ''): void
{
    $flash = take_flash();
    $toDeliver = (int)db()->query("SELECT COUNT(*) FROM orders WHERE status = 'aprobado' AND delivered_at IS NULL")->fetchColumn();
    // El link a arrepentimientos aparece recién cuando llega el primero (o si estás en esa página).
    $wd = db()->query("SELECT COUNT(*) AS n, COALESCE(SUM(status = 'nuevo'), 0) AS pending FROM withdrawals")->fetch();
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title><?= e($title) ?> · Admin Only Comp</title>
  <link rel="icon" href="/assets/images/favicon.ico?v=2">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@500&family=IBM+Plex+Sans:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/admin/admin.css?v=9">
</head>
<body>
  <header class="topbar">
    <div class="topbar-in">
      <a href="/admin/resumen.php" class="brand"><span class="brand-dot"></span>Only Comp <span class="brand-sub">admin</span></a>
      <nav class="topnav" aria-label="Administración">
        <a href="/admin/resumen.php" <?= $active === 'resumen' ? 'aria-current="page"' : '' ?>>Resumen</a>
        <a href="/admin/" <?= $active === 'dashboard' ? 'aria-current="page"' : '' ?>>Publicaciones</a>
        <a href="/admin/producto.php" <?= $active === 'nuevo' ? 'aria-current="page"' : '' ?>>Nueva</a>
        <a href="/admin/ventas.php" <?= $active === 'ventas' ? 'aria-current="page"' : '' ?>>Ventas<?php if ($toDeliver): ?> <span class="nav-count" title="Por entregar"><?= $toDeliver ?></span><?php endif; ?></a>
        <?php if ($wd['n'] > 0 || $active === 'arrepentimientos'): ?>
          <a href="/admin/arrepentimientos.php" <?= $active === 'arrepentimientos' ? 'aria-current="page"' : '' ?>>Arrepentimientos<?php if ($wd['pending']): ?> <span class="nav-count" title="Pendientes"><?= (int)$wd['pending'] ?></span><?php endif; ?></a>
        <?php endif; ?>
        <a href="/tienda/" target="_blank" rel="noopener">Ver tienda ↗</a>
        <a href="/admin/cuenta.php" <?= $active === 'cuenta' ? 'aria-current="page"' : '' ?>>Mi cuenta</a>
        <form method="post" action="/admin/logout.php">
          <?= csrf_field() ?>
          <button type="submit" class="linklike">Salir</button>
        </form>
      </nav>
    </div>
  </header>
  <main class="page">
    <?php foreach ($flash as [$type, $msg]): ?>
      <div class="alert alert-<?= e($type) ?>" role="status"><?= e($msg) ?></div>
    <?php endforeach; ?>
<?php
}

function admin_footer(): void
{
    ?>
  </main>
  <script src="/admin/admin.js?v=2"></script>
</body>
</html>
<?php
}
