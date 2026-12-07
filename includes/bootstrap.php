<?php
/**
 * ONLY COMP · Tienda
 * Núcleo compartido: configuración, base de datos, seguridad y helpers.
 */
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('DATA_DIR', APP_ROOT . '/data');
define('UPLOAD_DIR', APP_ROOT . '/uploads/productos');
define('UPLOAD_URL', '/uploads/productos');
define('SITE_URL', 'https://onlycomp.com.ar');

date_default_timezone_set('America/Argentina/Buenos_Aires');
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', DATA_DIR . '/php_errors.log');

// ---------------------------------------------------------------------------
// Variables de entorno (.env en la raíz del sitio)
// ---------------------------------------------------------------------------
function env(string $key, string $default = ''): string
{
    static $vars = null;
    if ($vars === null) {
        $vars = [];
        $path = APP_ROOT . '/.env';
        if (is_readable($path)) {
            foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
                    continue;
                }
                [$k, $v] = explode('=', $line, 2);
                $v = trim($v);
                // Quitar comillas envolventes: "valor" o 'valor'
                if (strlen($v) >= 2 && ($v[0] === '"' || $v[0] === "'") && substr($v, -1) === $v[0]) {
                    $v = substr($v, 1, -1);
                }
                $vars[trim($k)] = $v;
            }
        }
    }
    $value = $vars[$key] ?? getenv($key);
    return ($value === false || $value === null || $value === '') ? $default : (string)$value;
}

define('WA_NUMBER', preg_replace('/\D/', '', env('WA_NUMBER', '5491176334473')));

// ---------------------------------------------------------------------------
// Base de datos (SQLite en data/, carpeta bloqueada por .htaccess)
// ---------------------------------------------------------------------------
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    if (!is_dir(DATA_DIR)) {
        mkdir(DATA_DIR, 0755, true);
    }
    $pdo = new PDO('sqlite:' . DATA_DIR . '/tienda.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS products (
            id             INTEGER PRIMARY KEY AUTOINCREMENT,
            title          TEXT    NOT NULL,
            slug           TEXT    NOT NULL UNIQUE,
            description    TEXT    NOT NULL DEFAULT '',
            price          INTEGER NOT NULL DEFAULT 0,
            old_price      INTEGER,
            category       TEXT    NOT NULL DEFAULT '',
            item_condition TEXT    NOT NULL DEFAULT 'nuevo',
            stock          INTEGER NOT NULL DEFAULT 1,
            status         TEXT    NOT NULL DEFAULT 'borrador',
            featured       INTEGER NOT NULL DEFAULT 0,
            created_at     TEXT    NOT NULL,
            updated_at     TEXT    NOT NULL
        );
        CREATE TABLE IF NOT EXISTS product_images (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            product_id  INTEGER NOT NULL REFERENCES products(id) ON DELETE CASCADE,
            filename    TEXT    NOT NULL,
            thumb       TEXT    NOT NULL,
            position    INTEGER NOT NULL DEFAULT 0
        );
        CREATE TABLE IF NOT EXISTS orders (
            id               INTEGER PRIMARY KEY AUTOINCREMENT,
            ref              TEXT    NOT NULL UNIQUE,
            product_id       INTEGER REFERENCES products(id) ON DELETE SET NULL,
            product_title    TEXT    NOT NULL,
            unit_price       INTEGER NOT NULL,
            quantity         INTEGER NOT NULL,
            total            INTEGER NOT NULL,
            buyer_name       TEXT    NOT NULL,
            buyer_phone      TEXT    NOT NULL,
            buyer_email      TEXT,
            delivery         TEXT    NOT NULL DEFAULT 'retiro',
            notes            TEXT    NOT NULL DEFAULT '',
            status           TEXT    NOT NULL DEFAULT 'pendiente',
            mp_preference_id TEXT,
            mp_payment_id    TEXT,
            mp_status_detail TEXT,
            stock_applied    INTEGER NOT NULL DEFAULT 0,
            paid_at          TEXT,
            delivered_at     TEXT,
            created_at       TEXT    NOT NULL,
            updated_at       TEXT    NOT NULL
        );
        CREATE TABLE IF NOT EXISTS withdrawals (
            id           INTEGER PRIMARY KEY AUTOINCREMENT,
            code         TEXT    NOT NULL UNIQUE,
            order_text   TEXT    NOT NULL DEFAULT '',
            order_id     INTEGER REFERENCES orders(id) ON DELETE SET NULL,
            name         TEXT    NOT NULL,
            phone        TEXT    NOT NULL DEFAULT '',
            email        TEXT    NOT NULL DEFAULT '',
            reason       TEXT    NOT NULL DEFAULT '',
            ip_hash      TEXT    NOT NULL DEFAULT '',
            status       TEXT    NOT NULL DEFAULT 'nuevo',
            created_at   TEXT    NOT NULL,
            resolved_at  TEXT
        );
        CREATE INDEX IF NOT EXISTS idx_orders_status ON orders(status, created_at);
        CREATE INDEX IF NOT EXISTS idx_images_product ON product_images(product_id, position);
        CREATE INDEX IF NOT EXISTS idx_products_status ON products(status);
    ");

    // Columnas agregadas después (las bases ya creadas se actualizan solas).
    add_column_if_missing($pdo, 'products', 'cost', 'INTEGER');               // costo por unidad
    add_column_if_missing($pdo, 'orders', 'unit_cost', 'INTEGER');            // costo al momento de la venta
    add_column_if_missing($pdo, 'orders', 'net_amount', 'INTEGER');           // lo que efectivamente se recibió
    add_column_if_missing($pdo, 'orders', 'payment_method', "TEXT NOT NULL DEFAULT 'mercadopago'");
    add_column_if_missing($pdo, 'orders', 'manual', 'INTEGER NOT NULL DEFAULT 0'); // cargada a mano en el panel
    add_column_if_missing($pdo, 'products', 'specs', "TEXT NOT NULL DEFAULT ''"); // ficha técnica: una línea "Etiqueta: valor" por dato
    add_column_if_missing($pdo, 'orders', 'ship_address', "TEXT NOT NULL DEFAULT ''"); // dirección de envío
    add_column_if_missing($pdo, 'withdrawals', 'kind', "TEXT NOT NULL DEFAULT 'arrepentimiento'"); // tipo de solicitud
    add_column_if_missing($pdo, 'withdrawals', 'motive', "TEXT NOT NULL DEFAULT ''");
    add_column_if_missing($pdo, 'withdrawals', 'received', "TEXT NOT NULL DEFAULT ''"); // 'si', 'no' o ''
    add_column_if_missing($pdo, 'orders', 'ship_city', "TEXT NOT NULL DEFAULT ''");
    add_column_if_missing($pdo, 'orders', 'ship_zip', "TEXT NOT NULL DEFAULT ''");
    $pdo->exec('CREATE TABLE IF NOT EXISTS settings (key TEXT PRIMARY KEY, value TEXT NOT NULL)');
    seed_initial_products($pdo);
    return $pdo;
}

/**
 * La primera vez que se crea la base, carga los 4 equipos que el sitio mostraba en el inicio
 * (mismos títulos, fichas, precios y fotos), para que la tienda no arranque vacía.
 * Corre una sola vez: si después se borran todos los productos, no vuelve a cargarlos.
 * El stock arranca en 1: hay que ajustarlo desde el panel.
 */
function seed_initial_products(PDO $pdo): void
{
    if ($pdo->query("SELECT 1 FROM settings WHERE key = 'seeded_v1'")->fetchColumn()) {
        return;
    }
    $pdo->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('seeded_v1', ?)")->execute([now()]);
    if ((int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn() > 0) {
        return;
    }
    require_once __DIR__ . '/images.php';

    $warranty = "Garantía: 3 meses";
    $items = [ // en orden inverso: el último insertado aparece primero
        ['Core i5 con 8 GB', "Procesador: Intel Core i5 2.ª/3.ª gen.\nMemoria: 8 GB DDR3\nDisco: 500 GB HDD\n$warranty", 180000, null, 'pclenovo.png'],
        ['Core i5 4.ª gen. con 16 GB', "Procesador: Intel Core i5 4.ª gen.\nMemoria: 16 GB DDR3\nDisco: 500 GB HDD\n$warranty", 250000, null, 'pcdell.png'],
        ['Core i5 con 16 GB y SSD', "Procesador: Intel Core i5 2.ª/3.ª gen.\nMemoria: 16 GB DDR3\nDisco: 248 GB SSD\n$warranty", 290000, null, 'pclenovo.png'],
        ['Core i5 con 16 GB', "Procesador: Intel Core i5 2.ª/3.ª gen.\nMemoria: 16 GB DDR3\nDisco: 500 GB HDD\n$warranty", 210000, 250000, 'dellcompu.png'],
    ];
    $insert = $pdo->prepare("
        INSERT INTO products (title, slug, description, specs, price, old_price, category, item_condition, stock, status, featured, created_at, updated_at)
        VALUES (?, ?, 'Dell, HP o Lenovo, según disponibilidad. Revisada y probada en nuestro taller.', ?, ?, ?, 'Computadoras', 'reacondicionado', 1, 'publicado', 1, ?, ?)
    ");
    $addImage = $pdo->prepare('INSERT INTO product_images (product_id, filename, thumb, position) VALUES (?, ?, ?, 0)');
    foreach ($items as $i => [$title, $specs, $price, $old, $image]) {
        $at = date('Y-m-d H:i:s', time() + $i); // así el orden de "Destacados" respeta el del inicio
        $insert->execute([$title, unique_slug($title), $specs, $price, $old, $at, $at]);
        $id = (int)$pdo->lastInsertId();
        try {
            $saved = store_local_image(APP_ROOT . '/assets/images/' . $image);
            $addImage->execute([$id, $saved['filename'], $saved['thumb']]);
        } catch (Throwable $ex) {
            error_log('Carga inicial: ' . $ex->getMessage());
        }
    }
}

function add_column_if_missing(PDO $pdo, string $table, string $column, string $definition): void
{
    $cols = array_column($pdo->query("PRAGMA table_info($table)")->fetchAll(), 'name');
    if (!in_array($column, $cols, true)) {
        $pdo->exec("ALTER TABLE $table ADD COLUMN $column $definition");
    }
}

// ---------------------------------------------------------------------------
// Constantes de negocio
// ---------------------------------------------------------------------------
const CONDITIONS = [
    'nuevo'           => 'Nuevo',
    'reacondicionado' => 'Reacondicionado',
    'usado'           => 'Usado',
];
// Categorías sugeridas en el editor (se pueden escribir otras).
const DEFAULT_CATEGORIES = ['Computadoras', 'Notebooks', 'Monitores', 'Componentes', 'Periféricos', 'Accesorios'];

/** Las publicaciones cuyo título empieza con "Plantilla" son modelos para duplicar: nunca se publican. */
function is_template(string $title): bool
{
    return str_starts_with(mb_strtolower(trim($title), 'UTF-8'), 'plantilla');
}

// Medios de pago (los de Mercado Pago se detectan solos; los manuales se eligen al cargar la venta).
const PAYMENT_METHODS = [
    'tarjeta_credito' => 'Tarjeta de crédito',
    'tarjeta_debito'  => 'Tarjeta de débito',
    'dinero_cuenta'   => 'Dinero en cuenta MP',
    'efectivo_cupon'  => 'Efectivo (Rapipago/Pago Fácil)',
    'mercadopago'     => 'Mercado Pago (otro)',
    'efectivo'        => 'Efectivo en el local',
    'transferencia'   => 'Transferencia',
    'otro'            => 'Otro',
];
const MANUAL_PAYMENT_METHODS = ['efectivo', 'transferencia', 'otro'];

// Formulario del botón de arrepentimiento
const WITHDRAWAL_KINDS = [
    'arrepentimiento' => 'Cancelar la compra (arrepentimiento)',
    'cambio'          => 'Cambio de producto',
    'falla'           => 'Falla o garantía',
];
const WITHDRAWAL_MOTIVES = [
    'no_necesito' => 'Ya no lo necesito',
    'no_esperaba' => 'No es lo que esperaba',
    'equivocado'  => 'Me equivoqué al elegir',
    'falla'       => 'Llegó con una falla o dañado',
    'no_llego'    => 'No llegó o se demora',
    'otro'        => 'Otro motivo',
];

const STATUSES = [
    'publicado' => 'Publicado',
    'borrador'  => 'Borrador',
];

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------
function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function money(int $n): string
{
    return '$' . number_format($n, 0, ',', '.');
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function slugify(string $text): string
{
    $text = mb_strtolower(trim($text), 'UTF-8');
    $text = strtr($text, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    $text = trim((string)$text, '-');
    return $text !== '' ? substr($text, 0, 80) : 'producto';
}

function unique_slug(string $title, ?int $ignoreId = null): string
{
    $base = slugify($title);
    $slug = $base;
    $i = 2;
    $stmt = db()->prepare('SELECT id FROM products WHERE slug = ? AND id IS NOT ?');
    while (true) {
        $stmt->execute([$slug, $ignoreId]);
        if (!$stmt->fetch()) {
            return $slug;
        }
        $slug = $base . '-' . $i++;
    }
}

function redirect(string $to): void
{
    header('Location: ' . $to);
    exit;
}

function image_url(?string $file): string
{
    return $file ? UPLOAD_URL . '/' . rawurlencode($file) : '';
}

function product_url(array $p): string
{
    return '/tienda/producto.php?p=' . rawurlencode($p['slug']);
}

function wa_link(string $text): string
{
    return 'https://wa.me/' . WA_NUMBER . '?text=' . rawurlencode($text);
}

/** Link de WhatsApp para escribirle a un cliente (agrega 549 si falta). */
function buyer_wa(string $phone): string
{
    $d = ltrim(preg_replace('/\D/', '', $phone), '0');
    if (!str_starts_with($d, '54')) {
        $d = '549' . $d;
    }
    return 'https://wa.me/' . $d;
}

/**
 * Ficha técnica: cada línea "Etiqueta: valor" (ej. "Procesador: Intel Core i5 4.ª gen.").
 * Devuelve [[etiqueta, valor], ...]. Una línea sin ":" se muestra como dato suelto.
 */
function spec_rows(string $specs): array
{
    $rows = [];
    foreach (preg_split('/
|
|
/', $specs) as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        [$label, $value] = array_pad(array_map('trim', explode(':', $line, 2)), 2, '');
        $rows[] = $value === '' ? ['', $label] : [$label, $value];
    }
    return $rows;
}

/** Portada (primera imagen) de cada producto, indexada por product_id. */
function covers_for(array $productIds): array
{
    if (!$productIds) {
        return [];
    }
    $in = implode(',', array_fill(0, count($productIds), '?'));
    $rows = db()->prepare("
        SELECT product_id, filename, thumb FROM product_images
        WHERE product_id IN ($in)
        ORDER BY product_id, position, id
    ");
    $rows->execute(array_values($productIds));
    $covers = [];
    foreach ($rows as $r) {
        $covers[$r['product_id']] ??= $r;
    }
    return $covers;
}

// ---------------------------------------------------------------------------
// Sesión, CSRF y mensajes flash
// ---------------------------------------------------------------------------
const SESSION_NAME = 'ocadmin';
const SESSION_IDLE = 2 * 60 * 60; // 2 horas sin actividad

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
}

function is_admin(): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return false;
    }
    if (empty($_SESSION['admin'])) {
        return false;
    }
    if (time() - (int)($_SESSION['last_activity'] ?? 0) > SESSION_IDLE) {
        $_SESSION = [];
        session_regenerate_id(true);
        return false;
    }
    // Si se cambió la contraseña después de iniciar esta sesión, se cierra (p. ej. en otro dispositivo).
    if ((int)($_SESSION['login_at'] ?? 0) < (int)(setting('admin_changed_at') ?? 0)) {
        $_SESSION = [];
        session_regenerate_id(true);
        return false;
    }
    $_SESSION['last_activity'] = time();
    return true;
}

function require_admin(): void
{
    start_session();
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
    if (!is_admin()) {
        redirect('/admin/login.php');
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/**
 * Valida el token CSRF. Si el formulario superó post_max_size, PHP vacía $_POST:
 * lo detectamos para dar un mensaje útil en vez de "token inválido".
 */
function csrf_check(): ?string
{
    if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        return 'Lo que intentaste subir supera el límite del servidor (' . ini_get('post_max_size')
            . '). Probá con menos imágenes o más livianas.';
    }
    $sent = (string)($_POST['csrf'] ?? '');
    if ($sent === '' || !hash_equals(csrf_token(), $sent)) {
        return 'La sesión del formulario expiró. Volvé a intentarlo.';
    }
    return null;
}

function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = [$type, $msg];
}

function take_flash(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

// ---------------------------------------------------------------------------
// Login + límite de intentos por IP
//
// El acceso inicial sale del .env (ADMIN_USER / ADMIN_PASSWORD). Cuando el cliente cambia su usuario o
// contraseña desde el panel (Mi cuenta), se guardan en la base (la contraseña solo como hash) y desde ahí
// el .env deja de usarse. Si se olvida la contraseña: poner ADMIN_RESET=1 en el .env del servidor,
// ingresar con los datos del .env, cambiar la contraseña en Mi cuenta y borrar ADMIN_RESET.
// ---------------------------------------------------------------------------
function setting(string $key): ?string
{
    $s = db()->prepare('SELECT value FROM settings WHERE key = ?');
    $s->execute([$key]);
    $v = $s->fetchColumn();
    return $v === false ? null : (string)$v;
}

function set_setting(string $key, string $value): void
{
    db()->prepare('INSERT OR REPLACE INTO settings (key, value) VALUES (?, ?)')->execute([$key, $value]);
}

/** true si las credenciales vienen de la base (las cambió el cliente) y no del .env. */
function admin_uses_db(): bool
{
    return env('ADMIN_RESET') !== '1' && setting('admin_hash') !== null && setting('admin_user') !== null;
}

function admin_username(): string
{
    return admin_uses_db() ? (string)setting('admin_user') : env('ADMIN_USER');
}

function admin_configured(): bool
{
    return admin_uses_db() || (env('ADMIN_USER') !== '' && (env('ADMIN_PASSWORD_HASH') !== '' || env('ADMIN_PASSWORD') !== ''));
}

function admin_credentials_ok(string $user, string $pass): bool
{
    if (!admin_configured()) {
        return false;
    }
    if (admin_uses_db()) {
        $userOk = hash_equals(mb_strtolower((string)setting('admin_user')), mb_strtolower(trim($user)));
        return password_verify($pass, (string)setting('admin_hash')) && $userOk;
    }
    $userOk = hash_equals(env('ADMIN_USER'), $user);
    $hash = env('ADMIN_PASSWORD_HASH');
    $passOk = $hash !== ''
        ? password_verify($pass, $hash)
        : hash_equals(env('ADMIN_PASSWORD'), $pass);
    return $userOk && $passOk;
}

/** Guarda usuario y contraseña nuevos. Las sesiones abiertas en otros dispositivos se cierran. */
function admin_save_credentials(string $user, string $pass): void
{
    set_setting('admin_user', trim($user));
    set_setting('admin_hash', password_hash($pass, PASSWORD_DEFAULT));
    set_setting('admin_changed_at', (string)time());
}

const LOGIN_MAX_FAILS = 5;
const LOGIN_WINDOW = 15 * 60;

/** Lee/modifica el registro de intentos fallidos con bloqueo de archivo. */
function login_attempts(string $ip, ?callable $mutate = null): array
{
    if (!is_dir(DATA_DIR)) {
        mkdir(DATA_DIR, 0755, true);
    }
    $file = DATA_DIR . '/login_attempts.json';
    $fh = @fopen($file, 'c+');
    if (!$fh) {
        return [];
    }
    flock($fh, LOCK_EX);
    $all = json_decode((string)stream_get_contents($fh), true) ?: [];
    $cut = time() - LOGIN_WINDOW;
    foreach ($all as $k => $times) {
        $all[$k] = array_values(array_filter($times, fn($t) => $t > $cut));
        if (!$all[$k]) {
            unset($all[$k]);
        }
    }
    if ($mutate) {
        $all = $mutate($all);
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($all));
    }
    flock($fh, LOCK_UN);
    fclose($fh);
    return $all[$ip] ?? [];
}
